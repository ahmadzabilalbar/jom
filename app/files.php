<?php
// Trip documents (itinerary PDF, tickets, permits, maps).
//   Locally (XAMPP): data/files/<name>
//   On Vercel: Vercel Blob, private store. Connecting the store to the project sets BLOB_STORE_ID; each request
//   then carries a short-lived Vercel OIDC token (x-vercel-oidc-token). An older BLOB_READ_WRITE_TOKEN also works. Files are always served through
//   data.php?doc=, which checks that the visitor may see the trip, so a private trip keeps its files private.

require_once __DIR__ . '/store.php';

// Vercel accepts request bodies up to 4.5 MB.
const DOC_MAX = 4 * 1024 * 1024;
const DOC_TYPES = [
    'pdf' => 'application/pdf',
    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif',
    'txt' => 'text/plain; charset=utf-8', 'csv' => 'text/csv; charset=utf-8',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'ppt' => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
];
// Opened in the browser tab; the rest are downloaded.
const DOC_INLINE = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'txt'];

/** [bearer token, store id] for Vercel Blob, or null when no store is connected. */
function blob_auth(): ?array
{
    $rw = (string)(getenv('BLOB_READ_WRITE_TOKEN') ?: '');
    if ($rw !== '') {
        return [$rw, explode('_', $rw)[3] ?? ''];
    }
    $store = trim((string)(getenv('BLOB_STORE_ID') ?: ''));
    $oidc = trim((string)($_SERVER['HTTP_X_VERCEL_OIDC_TOKEN'] ?? getenv('VERCEL_OIDC_TOKEN') ?: ''));
    if ($store === '' || $oidc === '') {
        return null;
    }
    return [$oidc, str_starts_with($store, 'store_') ? substr($store, 6) : $store];
}

/** One call to the Vercel Blob API. Returns [http code, body]. */
function blob_call(string $method, string $url, ?string $body, array $headers): array
{
    [$token, $store] = blob_auth();
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => array_merge([
            'Authorization: Bearer ' . $token,
            'x-api-version: 13',
            'x-vercel-blob-store-id: ' . $store,
        ], $headers),
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, is_string($res) ? $res : ''];
}

function blob_api(): string
{
    return rtrim(getenv('VERCEL_BLOB_API_URL') ?: 'https://vercel.com/api/blob', '/');
}

/** Save the bytes; returns a reference for file_read/file_delete ("local:<name>" or the blob URL). */
function file_save(string $name, string $bytes, string $mime): string
{
    if (blob_auth()) {
        $url = blob_api() . '/?' . http_build_query(['pathname' => 'jom/' . $name]);
        // A store is either private or public; try private first.
        foreach (['private', 'public'] as $access) {
            [$code, $res] = blob_call('PUT', $url, $bytes, [
                'x-vercel-blob-access: ' . $access,
                'x-content-type: ' . $mime,
                'x-add-random-suffix: 1',
                'Content-Type: application/octet-stream',
            ]);
            $j = json_decode($res, true);
            if ($code >= 200 && $code < 300 && !empty($j['url'])) {
                return $j['url'];
            }
            error_log('jom blob put (' . $access . '): HTTP ' . $code . ' ' . substr($res, 0, 300));
            if ($code !== 400 && $code !== 403) {
                break;
            }
        }
        throw new RuntimeException('Gagal memuat naik ke storan fail.');
    }
    if (getenv('VERCEL')) {
        error_log('jom: no Blob credentials (BLOB_STORE_ID ' . (getenv('BLOB_STORE_ID') ? 'set' : 'missing') . ', OIDC header ' . (isset($_SERVER['HTTP_X_VERCEL_OIDC_TOKEN']) ? 'present' : 'missing') . ')');
        throw new RuntimeException('Storan fail belum disediakan (Vercel Blob).');
    }
    $dir = DATA_DIR . '/files';
    ensure_data_dir();
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    if (file_put_contents($dir . '/' . $name, $bytes) === false) {
        throw new RuntimeException('Gagal menyimpan fail.');
    }
    return 'local:' . $name;
}

/** The file's bytes, or null if it is gone. */
function file_read(string $ref): ?string
{
    if (str_starts_with($ref, 'local:')) {
        $f = DATA_DIR . '/files/' . basename(substr($ref, 6));
        $v = is_file($f) ? file_get_contents($f) : false;
        return $v === false ? null : $v;
    }
    if (!preg_match('#^https://[a-z0-9.-]+\.blob\.vercel-storage\.com/#i', $ref) || !blob_auth()) {
        return null;
    }
    [$code, $res] = blob_call('GET', $ref, null, []);
    return $code === 200 ? $res : null;
}

function file_delete(string $ref): void
{
    try {
        if (str_starts_with($ref, 'local:')) {
            @unlink(DATA_DIR . '/files/' . basename(substr($ref, 6)));
        } elseif (blob_auth()) {
            blob_call('POST', blob_api() . '/delete', json_encode(['urls' => [$ref]]), ['Content-Type: application/json']);
        }
    } catch (Throwable $e) {
        error_log('jom: file delete failed: ' . $e->getMessage());
    }
}
