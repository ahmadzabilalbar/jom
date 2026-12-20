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
<?php if ($when): ?><span class="pill <?= $past ? 'past' : 'soon' ?>"><?= $past ? 'Selesai' : 'Akan datang' ?></span><?php endif; ?>
<?php if ($showVis): ?> <span class="pill past"><?= e(VISIBILITY_LABEL[$t['visibility']] ?? $t['visibility']) ?></span><?php endif; ?>
</span>
<h3><?= e($t['title']) ?></h3>
<?php if (!empty($t['tagline'])): ?><p><?= e($t['tagline']) ?></p><?php endif; ?>
<span class="foot">
<?php if ($when): ?><span><?= e($when) ?></span><?php endif; ?>
<?php if (!empty($t['destination'])): ?><span><?= e($t['destination']) ?></span><?php endif; ?>
<span><?= (int)($t['going'] ?? 0) ?> pergi</span>
</span>
</a></li>
<?php
}

page_start($cfg['site_name'] . ' · Perancang trip');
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
<div class="head"><h2>Mula trip baharu</h2></div>
<form id="createForm" class="inline-form">
<label class="f" style="margin:0"><span>Nama trip</span><input type="text" name="title" maxlength="100" required placeholder="cth. Mendaki Gunung Jerai – Mac 2027"></label>
<button class="btn" type="submit">Cipta trip</button>
</form>
<p class="hint" style="margin:10px 0 0">Trip baharu bermula sebagai peribadi. Tambah tarikh, tentatif, ahli dan senarai barang, kemudian pilih siapa boleh melihatnya.</p>
</section>

<div class="home-h"><h2>Trip anda</h2></div>
<?php if ($mine): ?>
<ul class="trips"><?php foreach ($mine as $t) trip_card($t, $today, true); ?></ul>
<?php else: ?>
<p class="empty" style="margin-bottom:30px">Belum ada trip. Cipta satu di atas, atau minta penganjur menambah nama pengguna anda (<b><?= e($user['username']) ?></b>) ke trip mereka.</p>
<?php endif; ?>
<?php else: ?>
<section>
<div class="head"><h2>Rancang trip anda sendiri</h2></div>
<p style="margin:0 0 14px">Log masuk untuk mencipta trip, menyimpan trip peribadi untuk kumpulan anda, dan menyunting tentatif, ahli serta senarai barang bersama-sama.</p>
<a class="btn big" href="login.php">Log masuk atau daftar akaun</a>
</section>
<?php endif; ?>

<div class="home-h"><h2>Trip awam</h2></div>
<?php if ($public): ?>
<ul class="trips"><?php foreach ($public as $t) trip_card($t, $today, false); ?></ul>
<?php else: ?>
<p class="empty">Tiada trip awam buat masa ini.</p>
<?php endif; ?>
</main>
<?php page_end(['assets/home.js']); ?>
