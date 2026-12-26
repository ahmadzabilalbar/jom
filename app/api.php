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

/** GET data.php?t=<slug>&doc=<id>[&dl=1]: the file, if this visitor may see the trip (and the document). */
function serve_doc(): void
{
    $trip = trip_get((string)($_GET['t'] ?? ''));
    $role = $trip ? trip_role($trip, auth_user()) : null;
    $doc = null;
    foreach ($trip && can_view($trip, $role) ? $trip['docs'] ?? [] : [] as $d) {
        if ($d['id'] === (string)$_GET['doc'] && ($role === 'owner' || empty($d['private'])) && ($role !== null || empty($trip['hide_docs']))) {
            $doc = $d;
        }
    }
    $bytes = $doc ? file_read($doc['ref'] ?? '') : null;
    if ($bytes === null) {
        fail(404, 'Dokumen tidak dijumpai.');
    }
    $ext = $doc['ext'] ?? '';
    $inline = in_array($ext, DOC_INLINE, true) && empty($_GET['dl']);
    $name = $doc['name'] ?? ('dokumen.' . $ext);
    $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);
    header('Content-Type: ' . (DOC_TYPES[$ext] ?? 'application/octet-stream'));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    header('Content-Length: ' . strlen($bytes));
    header('X-Content-Type-Options: nosniff');
    if ($ext !== 'pdf') {
        // Chrome will not show a PDF under a sandbox policy; everything else gets one.
        header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
    }
    header('Cache-Control: private, max-age=3600');
    echo $bytes;
    exit;
}

/**
 * POST data.php?upload=1&t=<slug> with the raw file as the body (admin only).
 * Headers: X-File-Name (URL-encoded), X-Doc-Title, X-Doc-Note, X-Doc-Private: 1.
 * The custom headers mean another site cannot send this without a CORS preflight, which we never allow.
 */
function upload_doc(?array $user): void
{
    if (empty($_SERVER['HTTP_X_FILE_NAME'])) {
        fail(415, 'Jenis permintaan tidak sah.');
    }
    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) {
        fail(403, 'Asal permintaan tidak sah.');
    }
    $slug = (string)($_GET['t'] ?? '');
    $trip = trip_get($slug);
    $role = $trip ? trip_role($trip, $user) : null;
    if (!$trip) {
        fail(404, 'Trip tidak dijumpai.');
    }
    if (!can_edit($role)) {
        reply(401, ['ok' => false, 'error' => 'Perlukan kunci.', 'need_key' => true]);
    }
    $name = trim(preg_replace('/[\x00-\x1f\/\\\\]+/', ' ', rawurldecode((string)$_SERVER['HTTP_X_FILE_NAME'])));
    $name = mb_substr($name, -120);
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!isset(DOC_TYPES[$ext])) {
        fail(400, 'Jenis fail tidak disokong. Guna PDF, gambar (JPG, PNG, WEBP), Word, Excel, PowerPoint atau teks.');
    }
    $bytes = file_get_contents('php://input', false, null, 0, DOC_MAX + 1);
    if ($bytes === false || $bytes === '') {
        fail(400, 'Fail kosong.');
    }
    if (strlen($bytes) > DOC_MAX) {
        fail(413, 'Fail terlalu besar (had 4 MB).');
    }
    $title = trim((string)rawurldecode((string)($_SERVER['HTTP_X_DOC_TITLE'] ?? '')));
    [$meta, $err] = clean_record(COLLS['docs'], [], [
        'title' => $title !== '' ? $title : pathinfo($name, PATHINFO_FILENAME),
        'note' => rawurldecode((string)($_SERVER['HTTP_X_DOC_NOTE'] ?? '')),
        'private' => $role === 'owner' && ($_SERVER['HTTP_X_DOC_PRIVATE'] ?? '') === '1',
    ]);
    if ($err) {
        fail(400, $err);
    }
    if (count($trip['docs'] ?? []) >= 50) {
        fail(400, 'Had 50 dokumen setiap trip.');
    }
    try {
        $id = new_id();
        $ref = file_save($id . '.' . $ext, $bytes, DOC_TYPES[$ext]);
        $doc = ['id' => $id] + $meta + ['name' => $name, 'ext' => $ext, 'size' => strlen($bytes), 'ref' => $ref, 'added' => date('c')];
        $trip = store_update(trip_key($slug), function ($t) use ($doc) {
            $t['docs'][] = $doc;
            $t['updated'] = date('c');
            return $t;
        });
    } catch (Throwable $e) {
        error_log('jom upload: ' . $e->getMessage());
        fail(500, $e instanceof RuntimeException ? $e->getMessage() : 'Gagal memuat naik. Cuba lagi.');
    }
    audit_log('upload', ['trip' => $slug, 'doc' => $id, 'name' => $name, 'size' => strlen($bytes)]);
    reply(200, ['ok' => true, 'role' => $role, 'trip' => trip_view($trip, $role)]);
}

$user = auth_user();

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['doc'])) {
    serve_doc();
}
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

if (isset($_GET['upload'])) {
    upload_doc($user);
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
    // ---- Key (uumit-csr style) ----------------------------------------
    // Any request may carry "key". A correct key marks this browser as superadmin (signed cookie);
    // with "as" (a trip admin's name) and "t", as that trip's admin instead.
    $as = (string)($in['as'] ?? '');
    if (!$user && isset($in['key']) && $as !== '') {
        if (($wait = rate_blocked()) > 0) {
            fail(429, 'Terlalu banyak cubaan. Cuba lagi dalam ' . ceil($wait / 60) . ' minit.');
        }
        $kt = trip_get((string)($in['t'] ?? ''));
        $ka = $kt ? trip_admin_find($kt, $as) : null;
        if (!$ka || !trip_admin_key_ok($ka, (string)$in['key'])) {
            rate_fail();
            audit_log('key_fail', ['as' => $as]);
            fail(403, 'Kunci salah');
        }
        rate_reset();
        trip_admin_login($kt, $ka);
        audit_log('key_ok', ['trip' => $kt['slug'], 'as' => $as]);
    } elseif (!$user && isset($in['key'])) {
        if (($wait = rate_blocked()) > 0) {
            fail(429, 'Terlalu banyak cubaan. Cuba lagi dalam ' . ceil($wait / 60) . ' minit.');
        }
        if (!key_ok((string)$in['key'])) {
            rate_fail();
            audit_log('key_fail');
            fail(403, 'Kunci salah');
        }
        rate_reset();
        auth_login();
        $user = ['username' => 'admin', 'name' => 'Admin', 'admin' => true];
        audit_log('key_ok');
    }
    if ($action === 'unlock') {
        $ut = $user ? null : trip_get((string)($in['t'] ?? ''));
        $ok = $user || ($ut && trip_admin_of($ut));
        reply($ok ? 200 : 401, $ok ? ['ok' => true] : ['ok' => false, 'error' => 'Perlukan kunci.', 'need_key' => true]);
    }
    if ($action === 'logout') {
        auth_logout();
        reply(200, ['ok' => true]);
    }
    if ($action === 'create') {
        if (!$user) {
            reply(401, ['ok' => false, 'error' => 'Perlukan kunci.', 'need_key' => true]);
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
    if ($role === null && $action !== 'join') {
        reply(401, ['ok' => false, 'error' => 'Perlukan kunci.', 'need_key' => true]);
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
    // Trip admins add and change; deleting, settings and private member details are for the superadmin.
    if ($role !== 'owner') {
        if (in_array($action, ['remove', 'delete', 'admin_add', 'admin_remove', 'rename'], true)) {
            fail(403, 'Hanya superadmin boleh memadam atau mengubah tetapan ini.');
        }
        if (is_array($in['fields'] ?? null)) {
            $in['fields'] = array_diff_key($in['fields'], array_flip(OWNER_FIELDS));
        }
        if (is_array($in['data'] ?? null)) {
            $hidden = ($in['coll'] ?? '') === 'members' ? PRIVATE_MEMBER_FIELDS : (($in['coll'] ?? '') === 'docs' ? ['private'] : []);
            $in['data'] = array_diff_key($in['data'], array_flip($hidden));
        }
    }

    if ($action === 'rename') {
        try {
            $new = trip_rename($slug, (string)($in['name'] ?? ''));
        } catch (InvalidArgumentException $e) {
            fail(400, $e->getMessage());
        }
        audit_log('rename', ['trip' => $slug, 'to' => $new]);
        reply(200, ['ok' => true, 'slug' => $new]);
    }

    if ($action === 'admin_add' || $action === 'admin_remove') {
        $name = strtolower(trim((string)($in['name'] ?? '')));
        $err = null;
        if ($action === 'admin_add') {
            $key = trim((string)($in['admin_key'] ?? ''));
            if (!trip_admin_name_ok($name)) {
                fail(400, 'Nama admin: huruf kecil dan nombor sahaja, 2–20 aksara, bermula dengan huruf (cth. zafri).');
            }
            if (mb_strlen($key) < 2) {
                fail(400, 'Kunci admin sekurang-kurangnya 2 aksara.');
            }
            if (key_ok($key)) {
                fail(400, 'Guna kunci yang berbeza daripada kunci superadmin.');
            }
        }
        $trip = store_update(trip_key($slug), function ($t) use ($action, $name, &$key) {
            $list = array_values(array_filter($t['admins'] ?? [], fn($a) => $a['name'] !== $name));
            if ($action === 'admin_add') {
                // Adding a name that exists gives that admin a new key (and signs them out).
                $list[] = ['name' => $name, 'key_hash' => password_hash(mb_strtolower($key), PASSWORD_DEFAULT), 'added' => date('c')];
            }
            $t['admins'] = $list;
            return $t;
        });
        audit_log($action, ['trip' => $slug, 'name' => $name]);
        reply(200, ['ok' => true, 'role' => $role, 'trip' => trip_view($trip, $role)]);
    }

    if ($action === 'update') {
        $fields = is_array($in['fields'] ?? null) ? $in['fields'] : [];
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
        // A start date in another year moves the link there (the old link redirects).
        $moved = trip_fix_year($trip);
        if ($moved !== $slug) {
            $trip = trip_get($moved);
            audit_log('rename', ['trip' => $slug, 'to' => $moved]);
        }
    } elseif ($action === 'save' || $action === 'remove') {
        $coll = (string)($in['coll'] ?? '');
        if (!isset(COLLS[$coll])) {
            fail(400, 'Senarai tidak dikenali.');
        }
        $id = (string)($in['id'] ?? '');
        $data = is_array($in['data'] ?? null) ? $in['data'] : [];
        if ($coll === 'docs' && $action === 'save' && $id === '') {
            fail(400, 'Muat naik fail melalui “+ Dokumen”.');
        }
        $err = null;
        $removed = null;
        $trip = store_update(trip_key($slug), function ($t) use ($action, $coll, $id, $data, &$err, &$removed) {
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
                $removed = $list[$pos];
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
                if ($coll === 'cars' && ($row['seats'] < 0 || $row['seats'] > 60)) {
                    $err = 'Tempat duduk antara 1 dan 60.';
                    return $t;
                }
                if (($row['dob'] ?? '') > date('Y-m-d')) {
                    $err = 'Tarikh lahir tidak boleh pada masa depan.';
                    return $t;
                }
                if ($pos === null) {
                    $list[] = ['id' => new_id()] + $row;
                } else {
                    $list[$pos] = $row;
                }
            }
            $t[$coll] = $list;
            if ($coll === 'cars') {
                // The driver rides in their own car; a deleted car leaves its passengers without one.
                $saved = $action === 'remove' ? null : ($pos === null ? end($list) : $list[$pos]);
                $carId = $saved ? $saved['id'] : $id;
                $driver = (string)($saved['driver'] ?? '');
                foreach ($t['members'] ?? [] as $i => $m) {
                    if ($action === 'remove' && ($m['car'] ?? '') === $carId) {
                        $t['members'][$i]['car'] = '';
                    } elseif ($driver !== '' && $m['id'] === $driver) {
                        $t['members'][$i]['car'] = $carId;
                    }
                }
            }
            $t['updated'] = date('c');
            return $t;
        });
        if ($err) {
            fail(400, $err);
        }
        if ($coll === 'members') {
            index_put($trip);
        }
        if ($removed && !empty($removed['ref'])) {
            file_delete($removed['ref']);
        }
        audit_log($action, ['trip' => $slug, 'coll' => $coll, 'id' => $id]);
    } elseif ($action === 'delete') {
        if (trim((string)($in['confirm'] ?? '')) !== $trip['title']) {
            fail(400, 'Taip nama trip dengan tepat untuk memadamnya.');
        }
        with_lock(trip_key($slug), fn() => raw_del(trip_key($slug)));
        foreach ($trip['docs'] ?? [] as $d) {
            file_delete($d['ref'] ?? '');
        }
        index_remove($slug);
        audit_log('delete', ['trip' => $slug, 'title' => $trip['title']]);
        reply(200, ['ok' => true, 'deleted' => true]);
    } else {
        fail(400, 'Tindakan tidak dikenali.');
    }
    reply(200, ['ok' => true, 'role' => $role, 'trip' => trip_view($trip, $role)]);
} catch (Throwable $e) {
    error_log('jom: ' . $e->getMessage());
    fail(500, 'Gagal menyimpan. Cuba lagi.');
}
