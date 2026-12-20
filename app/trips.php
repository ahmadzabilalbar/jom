<?php
// Trips. Each trip is one document "trip:<slug>"; "trips" is a small index for the home page.
//
// Who can do what:
//   visibility 'public'   - listed on the home page, anyone can view
//   visibility 'unlisted' - anyone with the link can view, not listed
//   visibility 'private'  - only signed-in people on the trip's access list (and the owner) can view
//   owner / admin  - everything, incl. visibility, access list and deleting the trip
//   editor         - edit details, tentative, members, bring list, budget
//   viewer         - view a private trip (and see phone numbers / payment status)
// Anonymous visitors never see phone numbers, payment status or member notes.

require_once __DIR__ . '/auth.php';

const SLUG_RE = '/^[a-z0-9][a-z0-9-]{2,70}$/';
const VISIBILITY = ['public', 'unlisted', 'private'];
const MAX_ITEMS = 500;

// Field rules: type, max length, required (*).
const TRIP_FIELDS = [
    'title' => 's100*', 'tagline' => 's160', 'destination' => 's120',
    'start' => 'date', 'end' => 'date', 'meet' => 's160', 'contact' => 's160',
    'summary' => 's1500', 'notes' => 's3000', 'cover' => 'url', 'currency' => 's6',
    'visibility' => 'enum:public,unlisted,private', 'joinable' => 'bool',
];
const COLLS = [
    // Tentative (itinerary)
    'plan' => ['day' => 'date', 'time' => 's30', 'what' => 's200*', 'where' => 's120', 'note' => 's500'],
    'members' => ['name' => 's80*', 'phone' => 's30', 'role' => 's40', 'status' => 'enum:going,maybe,out',
        'ride' => 's60', 'paid' => 'bool', 'note' => 's300'],
    // What to bring: 'group' gear is assigned to someone, 'personal' is everyone's checklist
    'gear' => ['item' => 's80*', 'qty' => 's20', 'kind' => 'enum:group,personal', 'who' => 's80',
        'packed' => 'bool', 'note' => 's200'],
    'budget' => ['item' => 's80*', 'amount' => 'num', 'per' => 'enum:total,person', 'paid_by' => 's80', 'note' => 's200'],
];
const FIELD_LABELS = [
    'what' => 'aktiviti', 'day' => 'hari', 'time' => 'masa', 'where' => 'tempat', 'name' => 'nama', 'phone' => 'telefon',
    'item' => 'barang', 'amount' => 'jumlah', 'qty' => 'kuantiti', 'title' => 'nama trip', 'cover' => 'pautan gambar muka depan',
    'start' => 'tarikh mula', 'end' => 'tarikh tamat', 'paid_by' => 'dibayar oleh', 'who' => 'dibawa oleh',
    'destination' => 'destinasi', 'meet' => 'tempat berkumpul', 'contact' => 'hubungi', 'role' => 'peranan',
    'ride' => 'kenderaan', 'note' => 'catatan', 'notes' => 'catatan', 'summary' => 'tentang trip', 'tagline' => 'penerangan ringkas',
];
const VISIBILITY_LABEL = ['public' => 'Awam', 'unlisted' => 'Sesiapa dengan pautan', 'private' => 'Peribadi'];
const OWNER_ONLY_FIELDS = ['visibility'];
const PRIVATE_MEMBER_FIELDS = ['phone', 'paid', 'note'];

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

/** owner | editor | viewer | null. Admins count as owner. */
function trip_role(array $trip, ?array $user): ?string
{
    if (!$user) {
        return null;
    }
    if ($user['admin'] || ($trip['owner'] ?? '') === $user['username']) {
        return 'owner';
    }
    return $trip['access'][$user['username']] ?? null;
}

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
    if ($role === null) {
        foreach ($trip['members'] ?? [] as $i => $m) {
            foreach (PRIVATE_MEMBER_FIELDS as $f) {
                unset($trip['members'][$i][$f]);
            }
        }
    }
    if ($role !== 'owner') {
        unset($trip['access']);
    } else {
        // Names next to usernames, for the access list.
        $users = users_all();
        $trip['access_names'] = [];
        foreach (array_keys($trip['access'] ?? []) as $u) {
            $trip['access_names'][$u] = $users[$u]['name'] ?? $u;
        }
    }
    $trip['owner_name'] = users_all()[$trip['owner'] ?? '']['name'] ?? ($trip['owner'] ?? '');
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

/** Keep the home-page index in step with a trip. */
function index_put(array $trip): void
{
    store_update('trips', function ($idx) use ($trip) {
        $idx[$trip['slug']] = [
            'title' => $trip['title'],
            'tagline' => $trip['tagline'] ?? '',
            'destination' => $trip['destination'] ?? '',
            'start' => $trip['start'] ?? '',
            'end' => $trip['end'] ?? '',
            'visibility' => $trip['visibility'],
            'owner' => $trip['owner'],
            'access' => array_keys($trip['access'] ?? []),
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
    $base = slugify($title);
    do {
        $slug = $base . '-' . substr(bin2hex(random_bytes(3)), 0, 4);
    } while (trip_get($slug));
    $trip = [
        'slug' => $slug,
        'title' => $title,
        'tagline' => '', 'destination' => '', 'start' => '', 'end' => '',
        'meet' => '', 'contact' => '', 'summary' => '', 'notes' => '', 'cover' => '',
        'currency' => app_config()['currency'],
        'visibility' => 'private',
        'joinable' => false,
        'owner' => $user['username'],
        'access' => [],
        'plan' => [], 'members' => [], 'gear' => [], 'budget' => [],
        'created' => date('c'),
        'updated' => date('c'),
    ];
    store_set(trip_key($slug), $trip);
    index_put($trip);
    return $trip;
}

/** Trips for the home page: [mine/shared, public]. */
function trips_for(?array $user): array
{
    $mine = $public = [];
    foreach (store_get('trips') as $slug => $t) {
        $t['slug'] = $slug;
        $isMine = $user && ($user['admin'] || $t['owner'] === $user['username'] || in_array($user['username'], $t['access'] ?? [], true));
        if ($isMine) {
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
    $hari = ['Ahd', 'Isn', 'Sel', 'Rab', 'Kha', 'Jum', 'Sab'];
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
    $e = strtotime($end);
    if (date('Y-m', $s) === date('Y-m', $e)) {
        return date('j', $s) . '–' . ms_date($e, 'my');
    }
    if (date('Y', $s) === date('Y', $e)) {
        return ms_date($s, 'm') . ' – ' . ms_date($e, 'my');
    }
    return ms_date($s, 'my') . ' – ' . ms_date($e, 'my');
}
