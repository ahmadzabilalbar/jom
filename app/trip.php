<?php
// One trip. The server checks access and sends the trip as JSON; assets/trip.js draws the sections.
$user = auth_user();
$trip = trip_get($slug);
$role = $trip ? trip_role($trip, $user) : null;
// Opened with ?<name> of one of this trip's admins (e.g. ?zafri): edit buttons, saving asks for that admin's key.
$as = '';
foreach ($trip['admins'] ?? [] as $a) {
    if (isset($_GET[$a['name']])) {
        $as = $a['name'];
    }
}
if (!$user && $as === '' && $role === 'editor') {
    $as = (string)trip_admin_of($trip);
}
$owner = $user || admin_link();

if (!$trip && preg_match(SLUG_RE, $slug) && ($to = raw_get('alias:' . $slug))) {
    // The trip's link was renamed: go to the new one.
    header('Location: ' . trip_url($to, array_diff_key($_GET, ['t' => 1, 'pretty' => 1])), true, 301);
    exit;
}
if (!$trip) {
    http_response_code(404);
    page_start('Trip tidak dijumpai');
    ?>
<header class="hero"><div class="hero-in"><h1>Trip tidak dijumpai</h1>
<p class="lede">Semak pautan. Trip ini mungkin telah dipadam.</p></div></header>
<div class="ridge" aria-hidden="true"></div>
<main><a class="btn" href="<?= e(base_url()) ?>">Semua trip</a></main>
<?php
    page_end();
    exit;
}
if (!can_view($trip, $role)) {
    // Private trip: one box for the key.
    page_start('Trip peribadi', '', [], ['title' => 'Trip peribadi · ' . brand_text(), 'description' => 'Perlukan kunci untuk melihat trip ini.']);
    ?>
<header class="hero"><div class="hero-in"><h1>Trip peribadi</h1>
<p class="lede">Masukkan kunci untuk melihat trip ini.</p></div></header>
<div class="ridge" aria-hidden="true"></div>
<main><section style="max-width:440px;margin:0 auto">
<form id="keyForm" class="inline-form">
<label class="f" style="margin:0"><span>Kunci</span><input type="password" name="key" autocomplete="current-password" required autofocus></label>
<button class="btn" type="submit">Buka</button>
</form>
</section></main>
<script>var KEY_FOR = <?= js(['t' => $trip['slug'], 'as' => $as]) ?>;</script>
<?php
    page_end(['assets/home.js']);
    exit;
}

$view = trip_view($trip, $role);
$nav = [['Maklumat', '#overview'], ['Dokumen', '#docs'], ['Tentatif', '#plan'], ['Ahli', '#members'], ['Kenderaan', '#cars'], ['Barang', '#gear'], ['Bajet', '#budget']];
// ?zabil (superadmin) or ?<trip admin> shows the edit buttons; the first save asks for the key (like uumit-csr).
$classes = ($owner ? 'can-edit is-owner ' : ($as !== '' ? 'can-edit ' : '')) . 'theme-' . trip_type($trip);
// Link preview (WhatsApp): the trip's short description; else the start of "Tentang trip ini"; else its type.
$desc = trim((string)($trip['tagline'] ?? '')) ?: mb_substr(trim((string)($trip['summary'] ?? '')), 0, 200) ?: TRIP_TYPES[trip_type($trip)];
page_start($trip['title'] . ' · ' . brand_text(), $classes, $nav, [
    'title' => $trip['title'],
    'description' => mb_strimwidth($desc, 0, 300, '…'),
    'image' => preg_match('#^https://#', (string)($trip['cover'] ?? '')) ? $trip['cover'] : 'assets/og/' . trip_type($trip) . '.png',
    'url' => site_origin() . trip_url($trip['slug']),
]);
?>
<header class="hero" id="hero">
<div class="hero-in">
<div class="kicker" id="kicker"></div>
<h1 id="tTitle"><?= e($trip['title']) ?></h1>
<p class="lede" id="tTagline" hidden></p>
<div class="meta" id="tMeta"></div>
<a class="btn wa" id="waShare" href="#" target="_blank" rel="noopener" title="Kongsi di WhatsApp" aria-label="Kongsi di WhatsApp"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 21 1.7-4.9A8.5 8.5 0 1 1 8 19.4z"/><path fill="currentColor" stroke="none" d="M9.2 7.6c.3-.1.7 0 .8.3l.8 1.900c.1.2 0 .4-.1.6l-.5.6c.7 1.3 1.700 2.3 3.1 3l.6-.7c.2-.2.4-.2.6-.1l1.800.9c.3.1.3.4.2.8-.2.8-1.200 1.500-2 1.500-1 0-2.800-.6-4.400-2.100-1.400-1.400-2.3-3-2.3-4.100 0-1.200.7-2.300 1.400-2.600z"/></svg></a>
</div>
</header>
<div class="ridge" aria-hidden="true"></div>
<main>
<noscript><p class="err-msg">Halaman ini memerlukan JavaScript.</p></noscript>

<section id="overview">
<div class="head"><h2>Maklumat</h2>
<span class="tools">
<button type="button" class="btn ghost ed" data-do="editTrip">Sunting maklumat</button>
<button type="button" class="btn ghost ed owner-only" data-do="access">Pautan</button>
<button type="button" class="btn copy" data-copy="overview" title="Salin ringkasan trip untuk WhatsApp" aria-label="Salin ringkasan trip untuk WhatsApp"></button>
</span></div>
<div id="ovBody"></div>
</section>

<section id="docs">
<div class="head"><h2>Dokumen <span class="count" id="docCount"></span></h2>
<span class="tools">
<button type="button" class="btn ed" data-do="upload">+ Dokumen</button>
</span></div>
<div id="docBody"></div>
</section>

<section id="plan">
<div class="head"><h2>Tentatif <span class="count" id="planCount"></span></h2>
<span class="tools">
<button type="button" class="btn ed" data-add="plan">+ Aktiviti</button>
<button type="button" class="btn copy" data-copy="plan" title="Salin tentatif untuk WhatsApp" aria-label="Salin tentatif untuk WhatsApp"></button>
</span></div>
<div id="planBody"></div>
</section>

<section id="members">
<div class="head"><h2>Ahli <span class="count" id="memCount"></span></h2>
<span class="tools">
<button type="button" class="btn ed" data-add="members">+ Ahli</button>
<button type="button" class="btn ghost" data-do="copyFull" id="copyFullBtn" hidden title="Salin senarai ahli dengan umur, tarikh lahir dan status OKU (admin sahaja)">Salin senarai penuh</button>
<button type="button" class="btn copy" data-copy="members" title="Salin senarai ahli untuk WhatsApp" aria-label="Salin senarai ahli untuk WhatsApp"></button>
</span></div>
<div id="memStats" class="stats"></div>
<div id="joinBox"></div>
<div id="memBody"></div>
</section>

<section id="cars">
<div class="head"><h2>Kenderaan <span class="count" id="carCount"></span></h2>
<span class="tools">
<button type="button" class="btn ed" data-add="cars">+ Kenderaan</button>
<button type="button" class="btn copy" data-copy="cars" title="Salin senarai kenderaan untuk WhatsApp" aria-label="Salin senarai kenderaan untuk WhatsApp"></button>
</span></div>
<div id="carStats" class="stats"></div>
<div id="carBody"></div>
</section>

<section id="gear">
<div class="head"><h2>Barang dibawa <span class="count" id="gearCount"></span></h2>
<span class="tools">
<button type="button" class="btn ed" data-add="gear">+ Barang</button>
<button type="button" class="btn copy" data-copy="gear" title="Salin senarai barang untuk WhatsApp" aria-label="Salin senarai barang untuk WhatsApp"></button>
</span></div>
<div id="gearBody"></div>
</section>

<section id="budget">
<div class="head"><h2>Bajet <span class="count" id="budCount"></span></h2>
<span class="tools">
<button type="button" class="btn ed" data-add="budget">+ Kos</button>
<button type="button" class="btn copy" data-copy="budget" title="Salin bajet untuk WhatsApp" aria-label="Salin bajet untuk WhatsApp"></button>
</span></div>
<div id="budStats" class="stats"></div>
<div id="budBody"></div>
</section>
</main>

<dialog id="dlg"><form method="dialog" novalidate>
<div class="dh"><h2 id="dlgTitle"></h2><button type="button" class="ico" data-close aria-label="Tutup"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg></button></div>
<div class="db"><div class="err-msg" id="dlgErr" hidden></div><div id="dlgFields"></div></div>
<div class="df" id="dlgFoot"></div>
</form></dialog>

<script>
var TRIP = <?= js($view) ?>;
var ROLE = <?= js($role) ?>;
var TYPES = <?= js(TRIP_TYPES) ?>;
var ADMIN_MODE = <?= js($owner || $as !== '') ?>;
var OWNER_MODE = <?= js($owner) ?>;
var ADMIN_AS = <?= js($owner ? '' : $as) ?>;
</script>
<?php page_end(['assets/trip.js']); ?>
