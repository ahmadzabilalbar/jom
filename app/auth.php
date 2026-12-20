<?php
// Admin access, uumit-csr style: no accounts. Anyone can view; open a page with ?admin to see the
// edit buttons, and the first save asks for the key (config.php 'update_key', default "~~", not case-sensitive).
// A correct key sets a signed cookie, so this browser is not asked again for AUTH_DAYS.
// Changing the key signs every browser out.

require_once __DIR__ . '/store.php';

const AUTH_COOKIE = 'jom_admin';
const AUTH_DAYS = 30;

function app_config(): array
{
    static $cfg = null;
    return $cfg ??= require __DIR__ . '/config.php';
}

/** Signing secret: JOM_SECRET if set, otherwise generated once and kept in storage. */
function auth_secret(): string
{
    static $s = null;
    if ($s !== null) {
        return $s;
    }
    if ($env = getenv('JOM_SECRET')) {
        return $s = $env;
    }
    $s = raw_get('secret');
    if (!$s) {
        $new = bin2hex(random_bytes(32));
        if (kv_config()) {
            kv(['SET', KV_PREFIX . 'secret', $new, 'NX']);
            $s = (string)kv(['GET', KV_PREFIX . 'secret']);
        } else {
            raw_set('secret', $new);
            $s = $new;
        }
    }
    return $s;
}

function key_ok(string $key): bool
{
    return hash_equals(mb_strtolower((string)app_config()['update_key']), mb_strtolower(trim($key)));
}

function auth_sign(int $exp): string
{
    $keyHash = hash('sha256', mb_strtolower((string)app_config()['update_key']));
    return hash_hmac('sha256', 'admin|' . $exp . '|' . $keyHash, auth_secret());
}

/** The admin (when this browser has entered the key), or null. */
function auth_user(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $cache = null;
    $parts = explode('|', (string)($_COOKIE[AUTH_COOKIE] ?? ''));
    if (count($parts) === 2 && (int)$parts[0] > time() && hash_equals(auth_sign((int)$parts[0]), $parts[1])) {
        $cache = ['username' => 'admin', 'name' => 'Admin', 'admin' => true];
    }
    return $cache;
}

function auth_set_cookie(string $value, int $exp): void
{
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    setcookie(AUTH_COOKIE, $value, ['expires' => $exp, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}

function auth_login(): void
{
    $exp = time() + AUTH_DAYS * 86400;
    auth_set_cookie($exp . '|' . auth_sign($exp), $exp);
}

function auth_logout(): void
{
    auth_set_cookie('', time() - 3600);
}
