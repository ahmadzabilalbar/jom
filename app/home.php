<?php
// Home: your trips (owned or shared with you) and public trips.
$user = auth_user();
[$mine, $public] = trips_for($user);
$cfg = app_config();
$today = date('Y-m-d');

function trip_card(array $t, string $today, bool $showVis): void
{
    $past = ($t['start'] ?? '') !== '' && ((($t['end'] ?? '') ?: $t['start']) < $today);
    $when = date_range_label($t['start'] ?? '', $t['end'] ?? '');
    ?>
<li><a class="trip" href="./?t=<?= e($t['slug']) ?>">
<span>
<?php if ($when): ?><span class="pill <?= $past ? 'past' : 'soon' ?>"><?= $past ? 'Done' : 'Upcoming' ?></span><?php endif; ?>
<?php if ($showVis): ?> <span class="pill past"><?= e(ucfirst($t['visibility'])) ?></span><?php endif; ?>
</span>
<h3><?= e($t['title']) ?></h3>
<?php if (!empty($t['tagline'])): ?><p><?= e($t['tagline']) ?></p><?php endif; ?>
<span class="foot">
<?php if ($when): ?><span><?= e($when) ?></span><?php endif; ?>
<?php if (!empty($t['destination'])): ?><span><?= e($t['destination']) ?></span><?php endif; ?>
<span><?= (int)($t['going'] ?? 0) ?> going</span>
</span>
</a></li>
<?php
}

page_start($cfg['site_name'] . ' · Trip planner');
?>
<header class="hero">
<div class="hero-in">
<h1><?= e($cfg['site_name']) ?></h1>
<p class="lede"><?= e($cfg['site_tagline']) ?></p>
</div>
</header>
<div class="ridge" aria-hidden="true"></div>
<main>
<?php if ($user): ?>
<section id="newTrip">
<div class="head"><h2>Start a trip</h2></div>
<form id="createForm" class="inline-form">
<label class="f" style="margin:0"><span>Trip name</span><input type="text" name="title" maxlength="100" required placeholder="e.g. Gunung Jerai hike – March 2027"></label>
<button class="btn" type="submit">Create trip</button>
</form>
<p class="hint" style="margin:10px 0 0">New trips start private. Add dates, the tentative, members and the bring list next, then choose who can see it.</p>
</section>

<div class="home-h"><h2>Your trips</h2></div>
<?php if ($mine): ?>
<ul class="trips"><?php foreach ($mine as $t) trip_card($t, $today, true); ?></ul>
<?php else: ?>
<p class="empty" style="margin-bottom:30px">No trips yet. Create one above, or ask an organiser to add your username (<b><?= e($user['username']) ?></b>) to theirs.</p>
<?php endif; ?>
<?php else: ?>
<section>
<div class="head"><h2>Plan your own trip</h2></div>
<p style="margin:0 0 14px">Sign in to create trips, keep private ones for your group, and edit the tentative, members and bring list together.</p>
<a class="btn big" href="login.php">Sign in or create an account</a>
</section>
<?php endif; ?>

<div class="home-h"><h2>Public trips</h2></div>
<?php if ($public): ?>
<ul class="trips"><?php foreach ($public as $t) trip_card($t, $today, false); ?></ul>
<?php else: ?>
<p class="empty">No public trips right now.</p>
<?php endif; ?>
</main>
<?php page_end(['assets/home.js']); ?>
