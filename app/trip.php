<?php
// One trip. The server checks access and sends the trip as JSON; assets/trip.js draws the sections.
$user = auth_user();
$trip = trip_get($slug);
$role = $trip ? trip_role($trip, $user) : null;

if (!$trip || !can_view($trip, $role)) {
    if ($trip && !$user) {
        // Private trip: sign in first, then come back.
        header('Location: login.php?next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? ''));
        exit;
    }
    http_response_code(404);
    page_start('Trip tidak dijumpai');
    ?>
<header class="hero"><div class="hero-in"><h1>Trip tidak dijumpai</h1>
<p class="lede"><?= $user ? 'Trip ini mungkin telah dipadam, atau ia peribadi dan anda tiada dalam senarainya. Minta penganjur menambah nama pengguna anda: ' . e($user['username']) . '.' : 'Semak pautan.' ?></p></div></header>
<div class="ridge" aria-hidden="true"></div>
<main><a class="btn" href="./">Semua trip</a></main>
<?php
    page_end();
    exit;
}

$view = trip_view($trip, $role);
$nav = [['Maklumat', '#overview'], ['Tentatif', '#plan'], ['Ahli', '#members'], ['Barang', '#gear'], ['Bajet', '#budget']];
$classes = trim((can_edit($role) ? 'can-edit ' : '') . ($role === 'owner' ? 'is-owner' : ''));
page_start($trip['title'] . ' · ' . app_config()['site_name'], $classes, $nav);
?>
<header class="hero" id="hero">
<div class="hero-in">
<div class="kicker" id="kicker"></div>
<h1 id="tTitle"><?= e($trip['title']) ?></h1>
<p class="lede" id="tTagline" hidden></p>
<div class="meta" id="tMeta"></div>
</div>
</header>
<div class="ridge" aria-hidden="true"></div>
<main>
<noscript><p class="err-msg">Halaman ini memerlukan JavaScript.</p></noscript>

<section id="overview">
<div class="head"><h2>Maklumat</h2>
<span class="tools">
<button type="button" class="btn ghost ed" data-do="editTrip">Sunting maklumat</button>
<button type="button" class="btn ghost ed owner-only" data-do="access">Perkongsian</button>
<button type="button" class="btn copy" data-copy="overview" title="Salin ringkasan trip untuk WhatsApp" aria-label="Salin ringkasan trip untuk WhatsApp"></button>
</span></div>
<div id="ovBody"></div>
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
<button type="button" class="btn copy" data-copy="members" title="Salin senarai ahli untuk WhatsApp" aria-label="Salin senarai ahli untuk WhatsApp"></button>
</span></div>
<div id="memStats" class="stats"></div>
<div id="joinBox"></div>
<div id="memBody"></div>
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
var ME = <?= js($user ? ['username' => $user['username'], 'name' => $user['name']] : null) ?>;
</script>
<?php page_end(['assets/trip.js']); ?>
