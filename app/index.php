<?php
// Pages: / (trip list) and /<year>/<name> (one trip; rewritten to ?t=<year>/<name>&pretty=1).
require_once __DIR__ . '/trips.php';
require_once __DIR__ . '/layout.php';

$slug = (string)($_GET['t'] ?? '');
if ($slug === '') {
    migrate_slugs();
    require __DIR__ . '/home.php';
    exit;
}
if (preg_match(SLUG_RE, $slug) && empty($_GET['pretty'])) {
    // Old links (?t=name-8aab or ?t=2026/name) go to /2026/name.
    $to = $slug;
    if (!str_contains($slug, '/')) {
        migrate_slugs();
        $to = raw_get('alias:' . $slug);
    }
    if ($to) {
        $query = array_diff_key($_GET, ['t' => 1, 'pretty' => 1]);
        header('Location: ' . trip_url($to, $query), true, 301);
        exit;
    }
}
require __DIR__ . '/trip.php';
