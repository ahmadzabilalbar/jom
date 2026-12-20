<?php
// Admin access, uumit-csr style: no accounts. Anyone can view; open a page with ?zabil (ADMIN_PARAM) to see the
// edit buttons, and the first save asks for the key (config.php 'update_key', default "~~", not case-sensitive).
// A correct key sets a signed cookie, so this browser is not asked again for AUTH_DAYS.
// Changing the key signs every browser out.

require_once __DIR__ . '/store.php';

// Add ?zabil to a link to show the edit buttons.
const ADMIN_PARAM = 'zabil';

/** The page was opened with ?zabil (edit buttons shown; saving still needs the key). */
function admin_link(): bool
{
    return isset($_GET[ADMIN_PARAM]);
}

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
    foreach (array_keys($_COOKIE) as $c) {
        if (str_starts_with($c, 'jom_ta_')) {
            setcookie($c, '', ['expires' => time() - 3600, 'path' => '/']);
        }
    }
}

// ---- Trip admins ----------------------------------------------------------
// The superadmin (?zabil + main key) can give a trip its own admins, e.g. "zafri". A trip admin opens the trip
// with ?zafri, enters their own key, and can then add and change things on that trip only: no deleting, no
// visibility or admin settings, and no private member details. Keys are stored hashed in the trip.

// Query names a trip admin cannot take (they mean something else in links).
const TRIP_ADMIN_RESERVED = [ADMIN_PARAM, 'admin', 't', 'pretty', 'new', 'doc', 'dl', 'upload'];

function trip_admin_name_ok(string $name): bool
{
    return (bool)preg_match('/^[a-z][a-z0-9]{1,19}$/', $name) && !in_array($name, TRIP_ADMIN_RESERVED, true);
}

function trip_admin_find(array $trip, string $name): ?array
{
    foreach ($trip['admins'] ?? [] as $a) {
        if ($a['name'] === $name) {
            return $a;
        }
    }
    return null;
}

function trip_admin_cookie(string $slug): string
{
    return 'jom_ta_' . substr(hash('sha256', $slug), 0, 12);
}

function trip_admin_sign(string $slug, string $name, int $exp, string $keyHash): string
{
    return hash_hmac('sha256', 'ta|' . $slug . '|' . $name . '|' . $exp . '|' . $keyHash, auth_secret());
}

function trip_admin_key_ok(array $admin, string $key): bool
{
    return password_verify(mb_strtolower(trim($key)), (string)($admin['key_hash'] ?? ''));
}

function trip_admin_login(array $trip, array $admin): void
{
    $exp = time() + AUTH_DAYS * 86400;
    $value = $admin['name'] . '|' . $exp . '|' . trip_admin_sign($trip['slug'], $admin['name'], $exp, $admin['key_hash']);
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    setcookie(trip_admin_cookie($trip['slug']), $value, ['expires' => $exp, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    $_COOKIE[trip_admin_cookie($trip['slug'])] = $value;   // counts for the rest of this request too
}

/** The name of this browser's admin for this trip, or null. A changed key or a removed admin no longer counts. */
function trip_admin_of(array $trip): ?string
{
    $parts = explode('|', (string)($_COOKIE[trip_admin_cookie($trip['slug'])] ?? ''));
    if (count($parts) !== 3 || (int)$parts[1] < time()) {
        return null;
    }
    $a = trip_admin_find($trip, $parts[0]);
    return $a && hash_equals(trip_admin_sign($trip['slug'], $a['name'], (int)$parts[1], $a['key_hash']), $parts[2]) ? $a['name'] : null;
}
