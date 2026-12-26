<?php
// Trips. Each trip is one document "trip:<slug>"; "trips" is a small index for the home page.
//
// Who can do what (uumit-csr style, no accounts):
//   visibility 'public'   - listed on the home page, anyone can view
//   visibility 'unlisted' - anyone with the link can view, not listed
//   visibility 'private'  - only the admin (a browser that has entered the key)
//   superadmin (?zabil + main key) - everything.
//   trip admin ('editor', ?<name> + their own key) - adds and changes things on that one trip (auth.php).
//   Everyone else only reads.
// Visitors never see phone numbers, payment status or member notes.

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/files.php';

// New trips: <year>/<name>, e.g. 2026/jalan-jalan-putrajaya. Older trips (name-8aab) are moved by migrate_slugs().
const SLUG_RE = '/^(?:\d{4}\/)?[a-z0-9][a-z0-9-]{0,79}$/';
const VISIBILITY = ['public', 'unlisted', 'private'];
// Trip type sets the colour theme (.theme-<type> in jom.css). Trips without a type look like camping.
const TRIP_TYPES = [
    'camping' => 'Perkhemahan', 'travel' => 'Melancong', 'explore' => 'Jelajah & mendaki',
    'beach' => 'Pantai & pulau', 'family' => 'Percutian & hari keluarga',
];
const MAX_ITEMS = 500;

// Field rules: type, max length, required (*).
const TRIP_FIELDS = [
    'title' => 's100*', 'tagline' => 's160', 'destination' => 's120',
    'start' => 'date', 'end' => 'date', 'meet' => 's160', 'contact' => 's160',
    'summary' => 's1500', 'notes' => 's3000', 'cover' => 'url', 'currency' => 's6',
    'visibility' => 'enum:public,unlisted,private', 'joinable' => 'bool',
    'type' => 'enum:camping,travel,explore,beach,family',
    // Sections the trip does not need, hidden for everyone.
    'hide_docs' => 'bool', 'hide_plan' => 'bool', 'hide_members' => 'bool', 'hide_gear' => 'bool', 'hide_budget' => 'bool', 'hide_cars' => 'bool', 'hide_paid' => 'bool', 'hide_notes' => 'bool',
    // One shared budget (e.g. a family in one car): show the total only, no per-person share.
    'no_split' => 'bool',
];
const COLLS = [
    // Tentative (itinerary)
    'plan' => ['day' => 'date', 'time' => 's30', 'what' => 's200*', 'where' => 's120', 'note' => 's500'],
    'members' => ['name' => 's80*', 'phone' => 's30', 'role' => 's40', 'status' => 'enum:going,maybe,out',
        'ride' => 's60', 'paid' => 'bool', 'note' => 's300',
        'dob' => 'date', 'oku' => 'bool', 'oku_note' => 's80', 'car' => 's20'],
    // Carpool: a vehicle, its driver (a member id) and seats including the driver. Members point to it with "car".
    'cars' => ['name' => 's60*', 'driver' => 's20', 'seats' => 'num', 'from' => 's120', 'time' => 's30', 'note' => 's200'],
    // What to bring: 'group' gear is assigned to someone, 'personal' is everyone's checklist
    'gear' => ['item' => 's80*', 'qty' => 's20', 'kind' => 'enum:group,personal', 'who' => 's80',
        'packed' => 'bool', 'note' => 's200'],
    // Documents: the file itself is added by the upload action (api.php); this is what can be edited after.
    'docs' => ['title' => 's120*', 'note' => 's300', 'private' => 'bool'],
    'budget' => ['item' => 's80*', 'amount' => 'num', 'per' => 'enum:total,person', 'paid_by' => 's80', 'note' => 's200', 'day' => 'date'],
];
const FIELD_LABELS = [
    'what' => 'aktiviti', 'day' => 'hari', 'time' => 'masa', 'where' => 'tempat', 'name' => 'nama', 'phone' => 'telefon',
    'item' => 'barang', 'amount' => 'jumlah', 'qty' => 'kuantiti', 'title' => 'nama trip', 'type' => 'jenis trip', 'cover' => 'pautan gambar muka depan',
    'start' => 'tarikh mula', 'end' => 'tarikh tamat', 'paid_by' => 'dibayar oleh', 'who' => 'dibawa oleh',
    'destination' => 'destinasi', 'meet' => 'tempat berkumpul', 'contact' => 'hubungi', 'role' => 'peranan', 'seats' => 'tempat duduk', 'from' => 'tempat bertolak', 'driver' => 'pemandu', 'dob' => 'tarikh lahir', 'oku_note' => 'keperluan OKU',
    'ride' => 'kenderaan', 'note' => 'catatan', 'notes' => 'catatan', 'summary' => 'tentang trip', 'tagline' => 'penerangan ringkas',
];
const VISIBILITY_LABEL = ['public' => 'Awam', 'unlisted' => 'Sesiapa dengan pautan', 'private' => 'Peribadi'];
const PRIVATE_MEMBER_FIELDS = ['phone', 'paid', 'note', 'dob', 'oku', 'oku_note'];

function trip_key(string $slug): string
{
    return 'trip:' . $slug;
}

function trip_get(string $slug): ?array
{
    if (!preg_match(SLUG_RE, $slug)) {
        return null;
    }
    $t = store_get(trip_key($slug));
    return $t ? $t : null;
}

function trip_type(array $t): string
{
    return isset(TRIP_TYPES[$t['type'] ?? '']) ? $t['type'] : 'camping';
}

/** 'owner' for the superadmin, 'editor' for this trip's own admin, otherwise null (read only). */
function trip_role(array $trip, ?array $user): ?string
{
    return $user ? 'owner' : (trip_admin_of($trip) ? 'editor' : null);
}

// Trip fields only the superadmin may change.
const OWNER_FIELDS = ['visibility', 'joinable', 'hide_docs', 'hide_plan', 'hide_members', 'hide_cars', 'hide_gear', 'hide_budget', 'hide_paid', 'hide_notes', 'no_split'];

function can_view(array $trip, ?string $role): bool
{
    return ($trip['visibility'] ?? 'private') !== 'private' || $role !== null;
}

function can_edit(?string $role): bool
{
    return $role === 'owner' || $role === 'editor';
}

/** The trip as this visitor may see it. */
function trip_view(array $trip, ?string $role): array
{
    if ($role !== 'owner') {
        foreach ($trip['members'] ?? [] as $i => $m) {
            foreach (PRIVATE_MEMBER_FIELDS as $f) {
                unset($trip['members'][$i][$f]);
            }
        }
    }
    // A hidden section is not sent to visitors at all, not just left off the page.
    if ($role === null) {
        $trip = trip_strip_hidden($trip);
    }
    // Documents marked private are for the admin only; nobody needs the storage reference.
    $docs = [];
    foreach ($trip['docs'] ?? [] as $d) {
        if ($role !== 'owner' && !empty($d['private'])) {
            continue;
        }
        unset($d['ref']);
        $docs[] = $d;
    }
    $trip['docs'] = $docs;
    // The superadmin sees who the trip admins are; nobody sees their key hashes.
    if ($role === 'owner') {
        $trip['admins'] = array_map(fn($a) => ['name' => $a['name'], 'added' => $a['added'] ?? ''], $trip['admins'] ?? []);
    } else {
        unset($trip['admins']);
    }
    unset($trip['access'], $trip['owner']);
    return $trip;
}

function trip_strip_hidden(array $trip): array
{
    foreach (['docs', 'plan', 'cars', 'gear', 'budget'] as $coll) {
        if (!empty($trip['hide_' . $coll])) {
            $trip[$coll] = [];
        }
    }
    if (!empty($trip['hide_notes'])) {
        $trip['notes'] = '';
    }
    // Members keep only id and status: the budget still needs the number going.
    $drop = !empty($trip['hide_members']) ? null : (!empty($trip['hide_cars']) ? ['car', 'ride'] : []);
    foreach ($trip['members'] ?? [] as $i => $m) {
        $trip['members'][$i] = $drop === null
            ? array_intersect_key($m, ['id' => 1, 'status' => 1])
            : array_diff_key($m, array_flip($drop));
    }
    return $trip;
}

/** Clean one value by its rule. Returns [ok, value]. */
function clean_value(string $rule, $v): array
{
    if ($rule === 'bool') {
        return [true, (bool)$v];
    }
    if ($rule === 'num') {
        if ($v === '' || $v === null) {
            return [true, 0];
        }
        return is_numeric($v) && abs((float)$v) < 1e9 ? [true, round((float)$v, 2)] : [false, null];
    }
    $v = is_scalar($v) ? trim((string)$v) : '';
    if ($rule === 'date') {
        return ($v === '' || (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v))) ? [true, $v] : [false, null];
    }
    if ($rule === 'url') {
        if ($v === '') {
            return [true, ''];
        }
        return (mb_strlen($v) <= 500 && preg_match('#^https?://[^\s"\'<>]+$#i', $v)) ? [true, $v] : [false, null];
    }
    if (str_starts_with($rule, 'enum:')) {
        $opts = explode(',', substr($rule, 5));
        return in_array($v, $opts, true) ? [true, $v] : [false, null];
    }
    // sNNN: text up to NNN characters; one line unless it is long text.
    $max = (int)substr($rule, 1);
    if ($max < 500) {
        $v = preg_replace('/\s+/u', ' ', $v);
    } else {
        $v = preg_replace("/\r\n?/", "\n", $v);
    }
    return mb_strlen($v) <= $max ? [true, $v] : [false, null];
}

/**
 * Merge $input into $base using $rules. Only fields present in $input change.
 * Returns [record, error].
 */
function clean_record(array $rules, array $base, array $input, array $labels = FIELD_LABELS): array
{
    foreach ($rules as $f => $rule) {
        $required = str_ends_with($rule, '*');
        $rule = rtrim($rule, '*');
        if (array_key_exists($f, $input)) {
            [$ok, $v] = clean_value($rule, $input[$f]);
            if (!$ok) {
                return [null, 'Nilai tidak sah untuk ' . ($labels[$f] ?? $f) . '.'];
            }
            $base[$f] = $v;
        }
        if ($required && trim((string)($base[$f] ?? '')) === '') {
            return [null, 'Sila isi ' . ($labels[$f] ?? $f) . '.'];
        }
    }
    return [$base, null];
}

function new_id(): string
{
    return bin2hex(random_bytes(5));
}

function slugify(string $title): string
{
    $s = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) ?: $title);
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    $s = substr($s, 0, 50);
    return trim($s, '-') ?: 'trip';
}

/** "<year>/<name>", with -2, -3... when the name is taken that year. */
function new_slug(string $title, string $year): string
{
    $base = $year . '/' . slugify($title);
    $slug = $base;
    for ($n = 2; raw_get(trip_key($slug)) !== null; $n++) {
        $slug = $base . '-' . $n;
    }
    return $slug;
}

/**
 * Give a trip a new link name, keeping its year: 2026/old-name -> 2026/new-name. The old link keeps working
 * (alias:<old> -> new). Returns the new slug.
 */
function trip_rename(string $old, string $name, ?string $year = null): string
{
    if (trim($name) === '') {
        throw new InvalidArgumentException('Beri nama pautan.');
    }
    $auto = $year !== null;   // moved to another year by its date: take -2, -3… if the name is taken there
    $year ??= str_contains($old, '/') ? explode('/', $old)[0] : date('Y');
    $new = $year . '/' . slugify($name);
    if ($new === $old) {
        return $old;
    }
    if ($auto) {
        for ($n = 2, $base = $new; raw_get(trip_key($new)) !== null; $n++) {
            $new = $base . '-' . $n;
        }
    } elseif (!preg_match(SLUG_RE, $new) || raw_get(trip_key($new)) !== null) {
        throw new InvalidArgumentException('Pautan ' . $new . ' sudah digunakan oleh trip lain.');
    }
    $trip = with_lock(trip_key($old), function () use ($old, $new) {
        $t = store_get(trip_key($old));
        if (!$t) {
            return null;
        }
        $t['slug'] = $new;
        $t['updated'] = date('c');
        store_set(trip_key($new), $t);
        raw_set('alias:' . $old, $new);
        raw_del(trip_key($old));
        return $t;
    });
    if (!$trip) {
        throw new InvalidArgumentException('Trip tidak dijumpai.');
    }
    index_remove($old);
    index_put($trip);
    return $new;
}

/** The year a trip's link should start with: its start date's year, else the year in its link now. */
function trip_year(array $t): string
{
    return preg_match('/^(\d{4})-/', (string)($t['start'] ?? ''), $m) ? $m[1] : explode('/', $t['slug'])[0];
}

/** Move the trip's link to its start date's year (2026/name -> 2027/name). Returns the slug it has now. */
function trip_fix_year(array $t): string
{
    $slug = $t['slug'];
    [$year, $name] = array_pad(explode('/', $slug, 2), 2, '');
    $want = trip_year($t);
    if ($name === '' || $want === $year) {
        return $slug;
    }
    return trip_rename($slug, $name, $want);
}

/** Folder the site is served from: "/" on Vercel, "/jom/" on XAMPP. */
function base_url(): string
{
    if (getenv('VERCEL')) {
        return '/';
    }
    return rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
}

/** Link to a trip page: /2026/name (old slugs: /?t=name). */
function trip_url(string $slug, array $query = []): string
{
    if (!str_contains($slug, '/')) {
        $query = ['t' => $slug] + $query;
        $slug = '';
    }
    $qs = http_build_query($query);
    return base_url() . $slug . ($qs === '' ? '' : '?' . $qs);
}

/** Move trips with old slugs (name-8aab) to <year>/<name>. The old link keeps working through alias:<old>. */
function migrate_slugs(): void
{
    foreach (store_get('trips') as $old => $entry) {
        if (str_contains((string)$old, '/')) {
            // Link year follows the trip's start date.
            if (preg_match('/^(\d{4})-/', (string)($entry['start'] ?? ''), $m) && explode('/', $old)[0] !== $m[1]) {
                trip_fix_year(['slug' => $old, 'start' => $entry['start']]);
            }
            continue;
        }
        $trip = with_lock(trip_key($old), function () use ($old) {
            $t = store_get(trip_key($old));
            if (!$t) {
                return null;
            }
            $t['slug'] = new_slug($t['title'], substr((string)($t['start'] ?? ''), 0, 4) ?: substr($t['created'] ?? '', 0, 4) ?: date('Y'));
            store_set(trip_key($t['slug']), $t);
            raw_set('alias:' . $old, $t['slug']);
            raw_del(trip_key($old));
            return $t;
        });
        index_remove($old);
        if ($trip) {
            index_put($trip);
            audit_log('rename', ['trip' => $old, 'to' => $trip['slug']]);
        }
    }
}

/** Keep the home-page index in step with a trip. */
function index_put(array $trip): void
{
    store_update('trips', function ($idx) use ($trip) {
        $idx[$trip['slug']] = [
            'title' => $trip['title'],
            'type' => $trip['type'] ?? 'camping',
            'tagline' => $trip['tagline'] ?? '',
            'destination' => $trip['destination'] ?? '',
            'start' => $trip['start'] ?? '',
            'end' => $trip['end'] ?? '',
            'visibility' => $trip['visibility'],
            'going' => count(array_filter($trip['members'] ?? [], fn($m) => ($m['status'] ?? '') === 'going')),
            'updated' => $trip['updated'] ?? '',
        ];
        return $idx;
    });
}

function index_remove(string $slug): void
{
    store_update('trips', function ($idx) use ($slug) {
        unset($idx[$slug]);
        return $idx;
    });
}

function trip_create(string $title, array $user): array
{
    $title = preg_replace('/\s+/u', ' ', trim($title));
    if ($title === '' || mb_strlen($title) > 100) {
        throw new InvalidArgumentException('Beri nama trip (sehingga 100 aksara).');
    }
    $slug = new_slug($title, date('Y'));
    $trip = [
        'slug' => $slug,
        'title' => $title,
        'tagline' => '', 'destination' => '', 'start' => '', 'end' => '',
        'meet' => '', 'contact' => '', 'summary' => '', 'notes' => '', 'cover' => '',
        'type' => 'camping',
        'currency' => app_config()['currency'],
        'visibility' => 'private',
        'joinable' => false,
        'plan' => [], 'members' => [], 'gear' => [], 'budget' => [], 'docs' => [], 'cars' => [],
        'created' => date('c'),
        'updated' => date('c'),
    ];
    store_set(trip_key($slug), $trip);
    index_put($trip);
    return $trip;
}

/** Trips for the home page: [all (admin), public]. */
function trips_for(?array $user): array
{
    $mine = $public = [];
    foreach (store_get('trips') as $slug => $t) {
        $t['slug'] = $slug;
        if ($user) {
            $mine[] = $t;
        } elseif ($t['visibility'] === 'public') {
            $public[] = $t;
        }
    }
    // Upcoming first (soonest), then past (most recent), undated last.
    $today = date('Y-m-d');
    $sort = function ($a, $b) use ($today) {
        $ka = trip_sort_key($a, $today);
        $kb = trip_sort_key($b, $today);
        return $ka <=> $kb;
    };
    usort($mine, $sort);
    usort($public, $sort);
    return [$mine, $public];
}

function trip_sort_key(array $t, string $today): array
{
    $start = $t['start'] ?? '';
    $end = ($t['end'] ?? '') ?: $start;
    if ($start === '') {
        return [2, ''];
    }
    if ($end >= $today) {
        return [0, $start];
    }
    return [1, strtr($end, '0123456789', '9876543210')];   // past: newest first
}

/** Date in Malay, e.g. "Sab, 6 Mac 2027". Parts: d = weekday, m = month, y = year. */
function ms_date(int $ts, string $parts = 'my'): string
{
    $bulan = ['Jan', 'Feb', 'Mac', 'Apr', 'Mei', 'Jun', 'Jul', 'Ogo', 'Sep', 'Okt', 'Nov', 'Dis'];
    $hari = ['Ahad', 'Isnin', 'Selasa', 'Rabu', 'Khamis', 'Jumaat', 'Sabtu'];
    $out = date('j', $ts);
    if (str_contains($parts, 'm')) {
        $out .= ' ' . $bulan[(int)date('n', $ts) - 1];
    }
    if (str_contains($parts, 'y')) {
        $out .= ' ' . date('Y', $ts);
    }
    return (str_contains($parts, 'd') ? $hari[(int)date('w', $ts)] . ', ' : '') . $out;
}

function date_range_label(string $start, string $end): string
{
    if ($start === '') {
        return '';
    }
    $s = strtotime($start);
    if ($end === '' || $end === $start) {
        return ms_date($s, 'dmy');
    }
    // With day names: "Khamis, 7 Jan – Jumaat, 8 Jan 2027".
    $e = strtotime($end);
    return ms_date($s, date('Y', $s) === date('Y', $e) ? 'dm' : 'dmy') . ' – ' . ms_date($e, 'dmy');
}
