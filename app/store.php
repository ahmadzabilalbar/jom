<?php
// Storage. No database: each record is one JSON document under a key.
//   Locally (XAMPP): data/<key>.json
//   On Vercel: Upstash Redis (KV_REST_API_URL + KV_REST_API_TOKEN, or UPSTASH_REDIS_REST_URL + _TOKEN),
//   because the Vercel filesystem is read-only.
// Keys used: users, trips (index), trip:<slug>, secret, rl:<ip>, log, backup:<date>:<key>

date_default_timezone_set(getenv('JOM_TZ') ?: 'Asia/Kuala_Lumpur');

const ROOT_DIR = __DIR__ . '/..';
const DATA_DIR = ROOT_DIR . '/data';
const KV_PREFIX = 'jom:';

function kv_config(): ?array
{
    static $cfg = false;
    if ($cfg === false) {
        $url = getenv('KV_REST_API_URL') ?: getenv('UPSTASH_REDIS_REST_URL');
        $token = getenv('KV_REST_API_TOKEN') ?: getenv('UPSTASH_REDIS_REST_TOKEN');
        $cfg = ($url && $token) ? [rtrim($url, '/'), $token] : null;
    }
    return $cfg;
}

/** One Redis command over the Upstash REST API. */
function kv(array $cmd)
{
    [$url, $token] = kv_config();
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(array_map('strval', $cmd)),
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $res = is_string($raw) ? json_decode($raw, true) : null;
    if ($code !== 200 || !is_array($res) || isset($res['error'])) {
        throw new RuntimeException('Redis: ' . ($res['error'] ?? "HTTP $code"));
    }
    return $res['result'] ?? null;
}

function data_file(string $key): string
{
    return DATA_DIR . '/' . preg_replace('/[^a-z0-9_.-]/i', '_', $key) . '.json';
}

function ensure_data_dir(): void
{
    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0775, true);
        // Apache: never serve the data folder.
        file_put_contents(DATA_DIR . '/.htaccess', "Require all denied\n");
    }
}

function raw_get(string $key): ?string
{
    if (kv_config()) {
        $v = kv(['GET', KV_PREFIX . $key]);
        return $v === null ? null : (string)$v;
    }
    $f = data_file($key);
    $v = is_file($f) ? @file_get_contents($f) : false;
    return $v === false ? null : $v;
}

/** Write atomically (temp file + rename) so a reader never sees half a file. */
function raw_set(string $key, string $value, int $ttl = 0): void
{
    if (kv_config()) {
        kv($ttl > 0 ? ['SET', KV_PREFIX . $key, $value, 'EX', $ttl] : ['SET', KV_PREFIX . $key, $value]);
        return;
    }
    ensure_data_dir();
    $f = data_file($key);
    $tmp = $f . '.tmp' . getmypid();
    if (file_put_contents($tmp, $value) === false || !rename($tmp, $f)) {
        @unlink($tmp);
        throw new RuntimeException('Gagal menyimpan data.');
    }
}

function raw_del(string $key): void
{
    if (kv_config()) {
        kv(['DEL', KV_PREFIX . $key]);
        return;
    }
    @unlink(data_file($key));
}

function store_get(string $key): array
{
    $data = json_decode(raw_get($key) ?? '{}', true);
    return is_array($data) ? $data : [];
}

function store_set(string $key, array $data): void
{
    $json = json_encode((object)$data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException('Could not encode data.');
    }
    raw_set($key, $json);
}

/** Run $fn while holding a lock on $key, so two writers never overwrite each other. */
function with_lock(string $key, callable $fn)
{
    if (kv_config()) {
        $lk = KV_PREFIX . 'lock:' . $key;
        $token = bin2hex(random_bytes(8));
        $until = microtime(true) + 8;
        while (kv(['SET', $lk, $token, 'NX', 'PX', 10000]) !== 'OK') {
            if (microtime(true) > $until) {
                throw new RuntimeException('Data is busy, try again.');
            }
            usleep(100000);
        }
        try {
            return $fn();
        } finally {
            kv(['EVAL', "if redis.call('get',KEYS[1])==ARGV[1] then return redis.call('del',KEYS[1]) else return 0 end", 1, $lk, $token]);
        }
    }
    ensure_data_dir();
    $h = fopen(data_file('lock_' . $key) . '.lock', 'c');
    if (!$h) {
        throw new RuntimeException('Could not lock data.');
    }
    flock($h, LOCK_EX);
    try {
        return $fn();
    } finally {
        flock($h, LOCK_UN);
        fclose($h);
    }
}

/** Read, change and write one document under its lock. $fn returns the new document. */
function store_update(string $key, callable $fn): array
{
    return with_lock($key, function () use ($key, $fn) {
        $old = store_get($key);
        $new = $fn($old);
        daily_backup($key, $old);
        store_set($key, $new);
        return $new;
    });
}

/** First change of the day keeps a copy of the previous version for 30 days. */
function daily_backup(string $key, array $old): void
{
    if (!$old || str_starts_with($key, 'rl:')) {
        return;
    }
    $day = date('Y-m-d');
    $json = json_encode((object)$old, JSON_UNESCAPED_UNICODE);
    if (kv_config()) {
        kv(['SET', KV_PREFIX . 'backup:' . $day . ':' . $key, $json, 'NX', 'EX', 30 * 86400]);
        return;
    }
    $dir = DATA_DIR . '/backup/' . $day;
    $f = $dir . '/' . basename(data_file($key));
    if (is_file($f)) {
        return;
    }
    @mkdir($dir, 0775, true);
    @file_put_contents($f, $json);
    $cutoff = date('Y-m-d', strtotime('-30 days'));
    foreach (glob(DATA_DIR . '/backup/*', GLOB_ONLYDIR) ?: [] as $d) {
        if (basename($d) < $cutoff) {
            array_map('unlink', glob($d . '/*') ?: []);
            @rmdir($d);
        }
    }
}

function client_ip(): string
{
    // On Vercel the real IP comes from Vercel's proxy headers (set by Vercel, not by the browser).
    if (getenv('VERCEL')) {
        $fwd = (string)($_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($fwd !== '') {
            return trim(explode(',', $fwd)[0]);
        }
    }
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

/** Record every change: time, IP, user, action, details. */
function audit_log(string $action, array $detail = []): void
{
    $row = ['at' => date('Y-m-d H:i:s'), 'ip' => client_ip(), 'user' => auth_user()['username'] ?? '', 'action' => $action] + $detail;
    $line = json_encode($row, JSON_UNESCAPED_UNICODE);
    try {
        if (kv_config()) {
            kv(['RPUSH', KV_PREFIX . 'log', $line]);
            return;
        }
        ensure_data_dir();
        @file_put_contents(DATA_DIR . '/log.jsonl', $line . "\n", FILE_APPEND | LOCK_EX);
    } catch (Throwable $e) {
    }
}

// Too many wrong passwords from one IP: blocked for RATE_LOCK seconds.
const RATE_MAX = 6;
const RATE_LOCK = 600;

function rate_blocked(): int
{
    $r = store_get('rl:' . client_ip());
    $left = (int)($r['until'] ?? 0) - time();
    return $left > 0 ? $left : 0;
}

function rate_fail(): void
{
    $key = 'rl:' . client_ip();
    with_lock($key, function () use ($key) {
        $r = store_get($key);
        if (($r['last'] ?? 0) < time() - RATE_LOCK) {
            $r = ['fails' => 0];
        }
        $r['fails'] = ($r['fails'] ?? 0) + 1;
        $r['last'] = time();
        if ($r['fails'] >= RATE_MAX) {
            $r = ['fails' => 0, 'last' => time(), 'until' => time() + RATE_LOCK];
        }
        raw_set($key, json_encode($r), RATE_LOCK * 2);
    });
}

function rate_reset(): void
{
    raw_del('rl:' . client_ip());
}

function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
