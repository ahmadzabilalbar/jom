<?php
// JSON API (data.php). GET ?t=<slug> returns the trip; POST JSON {action, ...} changes something.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/trips.php';

function reply(int $code, array $body): void
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail(int $code, string $msg): void
{
    reply($code, ['ok' => false, 'error' => $msg]);
}

$user = auth_user();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $trip = trip_get((string)($_GET['t'] ?? ''));
    $role = $trip ? trip_role($trip, $user) : null;
    if (!$trip || !can_view($trip, $role)) {
        fail(404, 'Trip tidak dijumpai.');
    }
    reply(200, ['ok' => true, 'role' => $role, 'trip' => trip_view($trip, $role)]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail(405, 'Kaedah tidak dibenarkan.');
}

// Only JSON from this site's own pages (blocks forms posted from other sites).
if (stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0) {
    fail(415, 'Jenis permintaan tidak sah.');
}
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) {
    fail(403, 'Asal permintaan tidak sah.');
}
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) {
    $in = [];
}
$action = (string)($in['action'] ?? '');

try {
    // ---- Accounts -------------------------------------------------------
    if ($action === 'login' || $action === 'register') {
        if (($wait = rate_blocked()) > 0) {
            fail(429, 'Terlalu banyak cubaan. Cuba lagi dalam ' . ceil($wait / 60) . ' minit.');
        }
        $username = strtolower(trim((string)($in['username'] ?? '')));
        $password = (string)($in['password'] ?? '');
        if ($action === 'register') {
            // Only one account: the admin. Sign-up closes once it exists.
            if (users_all()) {
                fail(403, 'Pendaftaran ditutup. Hanya admin boleh log masuk.');
            }
            if ($err = auth_register($username, (string)($in['name'] ?? ''), $password)) {
                fail(400, $err);
            }
            audit_log('register', ['username' => $username]);
        } elseif (!auth_check($username, $password)) {
            rate_fail();
            audit_log('login_fail', ['username' => $username]);
            fail(403, 'Nama pengguna atau kata laluan salah.');
        }
        rate_reset();
        auth_login($username);
        reply(200, ['ok' => true]);
    }
    if ($action === 'logout') {
        auth_logout();
        reply(200, ['ok' => true]);
    }

    if (!$user && $action !== 'join') {
        fail(401, 'Sila log masuk.');
    }

    if ($action === 'password') {
        if (!auth_check($user['username'], (string)($in['current'] ?? ''))) {
            rate_fail();
            fail(403, 'Kata laluan semasa salah.');
        }
        $new = (string)($in['password'] ?? '');
        if (strlen($new) < 8) {
            fail(400, 'Kata laluan mestilah sekurang-kurangnya 8 aksara.');
        }
        auth_change_password($user['username'], $new);
        auth_login($user['username']);
        audit_log('password');
        reply(200, ['ok' => true]);
    }

    if ($action === 'create') {
        if (!$user['admin']) {
            fail(403, 'Hanya admin boleh mencipta trip.');
        }
        try {
            $trip = trip_create((string)($in['title'] ?? ''), $user);
        } catch (InvalidArgumentException $e) {
            fail(400, $e->getMessage());
        }
        audit_log('create', ['trip' => $trip['slug']]);
        reply(200, ['ok' => true, 'slug' => $trip['slug']]);
    }

    // ---- Actions on one trip -------------------------------------------
    $slug = (string)($in['t'] ?? '');
    $trip = trip_get($slug);
    $role = $trip ? trip_role($trip, $user) : null;
    if (!$trip || !can_view($trip, $role)) {
        fail(404, 'Trip tidak dijumpai.');
    }

    // Visitors add themselves to a trip whose owner allowed it.
    if ($action === 'join') {
        if (empty($trip['joinable'])) {
            fail(403, 'Trip ini tidak menerima pendaftaran.');
        }
        $status = (string)($in['status'] ?? 'going');
        [$m, $err] = clean_record(COLLS['members'], ['status' => 'going'], [
            'name' => $in['name'] ?? '', 'phone' => $in['phone'] ?? '',
            'status' => in_array($status, ['going', 'maybe'], true) ? $status : 'going',
        ]);
        if ($err) {
            fail(400, $err);
        }
        $dupe = false;
        $trip = store_update(trip_key($slug), function ($t) use ($m, &$dupe) {
            foreach ($t['members'] ?? [] as $x) {
                if (mb_strtolower($x['name']) === mb_strtolower($m['name'])) {
                    $dupe = true;
                    return $t;
                }
            }
            if (count($t['members'] ?? []) >= MAX_ITEMS) {
                return $t;
            }
            $t['members'][] = ['id' => new_id(), 'self' => true, 'added' => date('c')] + $m;
            $t['updated'] = date('c');
            return $t;
        });
        if ($dupe) {
            fail(400, $m['name'] . ' sudah ada dalam senarai.');
        }
        index_put($trip);
        audit_log('join', ['trip' => $slug, 'name' => $m['name']]);
        reply(200, ['ok' => true, 'role' => $role, 'trip' => trip_view($trip, $role)]);
    }

    if (!can_edit($role)) {
        fail(403, 'Anda boleh melihat trip ini tetapi tidak boleh mengubahnya.');
    }

    if ($action === 'update') {
        $fields = is_array($in['fields'] ?? null) ? $in['fields'] : [];
        if ($role !== 'owner') {
            $fields = array_diff_key($fields, array_flip(OWNER_ONLY_FIELDS));
        }
        $err = null;
        $trip = store_update(trip_key($slug), function ($t) use ($fields, &$err) {
            [$new, $err] = clean_record(TRIP_FIELDS, $t, $fields);
            if ($err) {
                return $t;
            }
            if ($new['end'] !== '' && $new['start'] !== '' && $new['end'] < $new['start']) {
                $err = 'Tarikh tamat lebih awal daripada tarikh mula.';
                return $t;
            }
            $new['updated'] = date('c');
            return $new;
        });
        if ($err) {
            fail(400, $err);
        }
        index_put($trip);
        audit_log('update', ['trip' => $slug, 'fields' => array_keys($fields)]);
    } elseif ($action === 'save' || $action === 'remove') {
        $coll = (string)($in['coll'] ?? '');
        if (!isset(COLLS[$coll])) {
            fail(400, 'Senarai tidak dikenali.');
        }
        $id = (string)($in['id'] ?? '');
        $data = is_array($in['data'] ?? null) ? $in['data'] : [];
        $err = null;
        $trip = store_update(trip_key($slug), function ($t) use ($action, $coll, $id, $data, &$err) {
            $list = $t[$coll] ?? [];
            $pos = null;
            foreach ($list as $i => $row) {
                if ($row['id'] === $id) {
                    $pos = $i;
                }
            }
            if ($action === 'remove') {
                if ($pos === null) {
                    $err = 'Sudah dipadam.';
                    return $t;
                }
                array_splice($list, $pos, 1);
            } else {
                if ($id !== '' && $pos === null) {
                    $err = 'Item ini telah dipadam oleh orang lain.';
                    return $t;
                }
                if ($pos === null && count($list) >= MAX_ITEMS) {
                    $err = 'Senarai ini sudah penuh.';
                    return $t;
                }
                [$row, $err] = clean_record(COLLS[$coll], $pos === null ? [] : $list[$pos], $data);
                if ($err) {
                    return $t;
                }
                if ($pos === null) {
                    $list[] = ['id' => new_id()] + $row;
                } else {
                    $list[$pos] = $row;
                }
            }
            $t[$coll] = $list;
            $t['updated'] = date('c');
            return $t;
        });
        if ($err) {
            fail(400, $err);
        }
        if ($coll === 'members') {
            index_put($trip);
        }
        audit_log($action, ['trip' => $slug, 'coll' => $coll, 'id' => $id]);
    } elseif ($action === 'access' || $action === 'delete') {
        if ($role !== 'owner') {
            fail(403, 'Hanya pemilik trip boleh berbuat demikian.');
        }
        if ($action === 'delete') {
            if (trim((string)($in['confirm'] ?? '')) !== $trip['title']) {
                fail(400, 'Taip nama trip dengan tepat untuk memadamnya.');
            }
            with_lock(trip_key($slug), fn() => raw_del(trip_key($slug)));
            index_remove($slug);
            audit_log('delete', ['trip' => $slug, 'title' => $trip['title']]);
            reply(200, ['ok' => true, 'deleted' => true]);
        }
        $who = strtolower(trim((string)($in['username'] ?? '')));
        $newRole = (string)($in['role'] ?? '');
        if (!user_get($who)) {
            fail(400, 'Tiada akaun dengan nama pengguna "' . $who . '". Minta mereka mendaftar dahulu.');
        }
        if ($who === $trip['owner']) {
            fail(400, 'Itu pemilik trip.');
        }
        if (!in_array($newRole, ['', 'editor', 'viewer'], true)) {
            fail(400, 'Peranan tidak sah.');
        }
        $trip = store_update(trip_key($slug), function ($t) use ($who, $newRole) {
            if ($newRole === '') {
                unset($t['access'][$who]);
            } else {
                $t['access'][$who] = $newRole;
            }
            return $t;
        });
        index_put($trip);
        audit_log('access', ['trip' => $slug, 'username' => $who, 'role' => $newRole]);
    } else {
        fail(400, 'Tindakan tidak dikenali.');
    }
    reply(200, ['ok' => true, 'role' => $role, 'trip' => trip_view($trip, $role)]);
} catch (Throwable $e) {
    error_log('jom: ' . $e->getMessage());
    fail(500, 'Gagal menyimpan. Cuba lagi.');
}
