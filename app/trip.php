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
    page_start('Trip not found');
    ?>
<header class="hero"><div class="hero-in"><h1>Trip not found</h1>
<p class="lede"><?= $user ? 'It may have been deleted, or it is private and you are not on its list. Ask the organiser to add your username: ' . e($user['username']) . '.' : 'Check the link.' ?></p></div></header>
<div class="ridge" aria-hidden="true"></div>
<main><a class="btn" href="./">All trips</a></main>
<?php
    page_end();
    exit;
}

$view = trip_view($trip, $role);
$nav = [['Overview', '#overview'], ['Tentative', '#plan'], ['Members', '#members'], ['Bring', '#gear'], ['Budget', '#budget']];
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
<noscript><p class="err-msg">This page needs JavaScript.</p></noscript>

<section id="overview">
<div class="head"><h2>Overview</h2>
<span class="tools">
<button type="button" class="btn ghost ed" data-do="editTrip">Edit details</button>
<button type="button" class="btn ghost ed owner-only" data-do="access">Sharing</button>
<button type="button" class="btn copy" data-copy="overview" title="Copy trip summary for WhatsApp" aria-label="Copy trip summary for WhatsApp"></button>
</span></div>
<div id="ovBody"></div>
</section>

<section id="plan">
<div class="head"><h2>Tentative <span class="count" id="planCount"></span></h2>
<span class="tools">
<button type="button" class="btn ed" data-add="plan">+ Activity</button>
<button type="button" class="btn copy" data-copy="plan" title="Copy tentative for WhatsApp" aria-label="Copy tentative for WhatsApp"></button>
</span></div>
<div id="planBody"></div>
</section>

<section id="members">
<div class="head"><h2>Members <span class="count" id="memCount"></span></h2>
<span class="tools">
<button type="button" class="btn ed" data-add="members">+ Member</button>
<button type="button" class="btn copy" data-copy="members" title="Copy member list for WhatsApp" aria-label="Copy member list for WhatsApp"></button>
</span></div>
<div id="memStats" class="stats"></div>
<div id="joinBox"></div>
<div id="memBody"></div>
</section>

<section id="gear">
<div class="head"><h2>What to bring <span class="count" id="gearCount"></span></h2>
<span class="tools">
<button type="button" class="btn ed" data-add="gear">+ Item</button>
<button type="button" class="btn copy" data-copy="gear" title="Copy bring list for WhatsApp" aria-label="Copy bring list for WhatsApp"></button>
</span></div>
<div id="gearBody"></div>
</section>

<section id="budget">
<div class="head"><h2>Budget <span class="count" id="budCount"></span></h2>
<span class="tools">
<button type="button" class="btn ed" data-add="budget">+ Cost</button>
<button type="button" class="btn copy" data-copy="budget" title="Copy budget for WhatsApp" aria-label="Copy budget for WhatsApp"></button>
</span></div>
<div id="budStats" class="stats"></div>
<div id="budBody"></div>
</section>
</main>

<dialog id="dlg"><form method="dialog" novalidate>
<div class="dh"><h2 id="dlgTitle"></h2><button type="button" class="ico" data-close aria-label="Close"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg></button></div>
<div class="db"><div class="err-msg" id="dlgErr" hidden></div><div id="dlgFields"></div></div>
<div class="df" id="dlgFoot"></div>
</form></dialog>

<script>
var TRIP = <?= js($view) ?>;
var ROLE = <?= js($role) ?>;
var ME = <?= js($user ? ['username' => $user['username'], 'name' => $user['name']] : null) ?>;
</script>
<?php page_end(['assets/trip.js']); ?>
