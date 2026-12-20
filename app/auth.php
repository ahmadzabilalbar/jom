<?php
// Accounts and sign-in. Users live in the "users" document; passwords are stored with password_hash().
// The session is a signed cookie (works on Vercel, where PHP file sessions do not survive between requests).
// Only one account: the first one created is the admin and edits everything.
// After that, sign-up is closed; everyone else only reads public / link-shared trips.

require_once __DIR__ . '/store.php';

const AUTH_COOKIE = 'jom_auth';
const AUTH_DAYS = 30;
const USERNAME_RE = '/^[a-z0-9][a-z0-9._-]{2,31}$/';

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

function users_all(): array
{
    return store_get('users');
}

function user_get(string $username): ?array
{
    $u = users_all()[$username] ?? null;
    return $u ? ['username' => $username] + $u : null;
}

function auth_sign(string $username, int $exp, int $ver): string
{
    return hash_hmac('sha256', $username . '|' . $exp . '|' . $ver, auth_secret());
}

/** Signed-in user (username, name, admin) or null. */
function auth_user(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $cache = null;
    $parts = explode('|', (string)($_COOKIE[AUTH_COOKIE] ?? ''));
    if (count($parts) !== 3) {
        return null;
    }
    [$u, $exp, $sig] = $parts;
    if ((int)$exp < time() || !preg_match(USERNAME_RE, $u)) {
        return null;
    }
    $user = user_get($u);
    if (!$user || !hash_equals(auth_sign($u, (int)$exp, (int)($user['ver'] ?? 0)), $sig)) {
        return null;
    }
    return $cache = ['username' => $u, 'name' => $user['name'] ?? $u, 'admin' => !empty($user['admin'])];
}

function auth_set_cookie(string $value, int $exp): void
{
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    setcookie(AUTH_COOKIE, $value, ['expires' => $exp, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}

function auth_login(string $username): void
{
    $user = user_get($username);
    $exp = time() + AUTH_DAYS * 86400;
    auth_set_cookie($username . '|' . $exp . '|' . auth_sign($username, $exp, (int)($user['ver'] ?? 0)), $exp);
}

function auth_logout(): void
{
    auth_set_cookie('', time() - 3600);
}

/** Check a password. Returns the username on success. */
function auth_check(string $username, string $password): ?string
{
    $username = strtolower(trim($username));
    $user = user_get($username);
    // Verify against a dummy hash when the user does not exist, so timing does not reveal valid usernames.
    $hash = $user['hash'] ?? password_hash(random_bytes(8), PASSWORD_DEFAULT);
    $ok = password_verify($password, $hash);
    return ($ok && $user) ? $username : null;
}

/** Create an account. Returns an error message, or null on success. */
function auth_register(string $username, string $name, string $password): ?string
{
    $username = strtolower(trim($username));
    $name = preg_replace('/\s+/u', ' ', trim($name));
    if (!preg_match(USERNAME_RE, $username)) {
        return 'Nama pengguna: 3–32 aksara, huruf kecil, nombor, titik, sengkang atau garis bawah.';
    }
    if ($name === '' || mb_strlen($name) > 60) {
        return 'Masukkan nama anda (sehingga 60 aksara).';
    }
    if (strlen($password) < 8) {
        return 'Kata laluan mestilah sekurang-kurangnya 8 aksara.';
    }
    $err = null;
    store_update('users', function ($users) use ($username, $name, $password, &$err) {
        if ($users) {
            $err = 'Pendaftaran ditutup. Hanya admin boleh log masuk.';
            return $users;
        }
        $users[$username] = [
            'name' => $name,
            'hash' => password_hash($password, PASSWORD_DEFAULT),
            'admin' => !$users,          // first account = admin
            'ver' => 0,
            'created' => date('c'),
        ];
        return $users;
    });
    return $err;
}

/** Change password; bumping 'ver' signs out every other browser. */
function auth_change_password(string $username, string $password): void
{
    store_update('users', function ($users) use ($username, $password) {
        if (isset($users[$username])) {
            $users[$username]['hash'] = password_hash($password, PASSWORD_DEFAULT);
            $users[$username]['ver'] = (int)($users[$username]['ver'] ?? 0) + 1;
        }
        return $users;
    });
}
