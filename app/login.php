<?php
// Sign in / create account. When signed in: change password.
require_once __DIR__ . '/trips.php';
require_once __DIR__ . '/layout.php';

$user = auth_user();
$cfg = app_config();
$firstRun = !users_all();   // no admin yet: show the one-time sign-up
// Only go back to a page on this site.
$next = (string)($_GET['next'] ?? '');
if (!preg_match('#^/[^/\\\\]#', $next)) {
    $next = './';
}

page_start(($user ? 'Akaun' : 'Log masuk') . ' · ' . $cfg['site_name']);
?>
<header class="hero"><div class="hero-in"><h1><?= $user ? 'Akaun anda' : 'Log masuk' ?></h1>
<?php if (!$user): ?><p class="lede"><?= $firstRun ? 'Belum ada admin. Akaun pertama yang didaftarkan menjadi admin laman ini.' : 'Untuk admin sahaja. Orang lain boleh melihat trip tanpa log masuk.' ?></p><?php endif; ?>
</div></header>
<div class="ridge" aria-hidden="true"></div>
<main>
<div class="auth">
<?php if ($user): ?>
<section>
<p style="margin:0 0 4px">Log masuk sebagai <b><?= e($user['name']) ?></b></p>
<p class="hint">Nama pengguna: <b><?= e($user['username']) ?></b><?= $user['admin'] ? ' · admin (boleh melihat dan menyunting semua trip)' : '' ?>. </p>
</section>
<section>
<div class="head"><h2>Tukar kata laluan</h2></div>
<form id="pwForm">
<div class="err-msg" hidden></div>
<label class="f"><span>Kata laluan semasa</span><input type="password" name="current" autocomplete="current-password" required></label>
<label class="f"><span>Kata laluan baharu</span><input type="password" name="password" autocomplete="new-password" minlength="8" required><small>Sekurang-kurangnya 8 aksara. Peranti lain akan dilog keluar.</small></label>
<button class="btn" type="submit">Tukar kata laluan</button>
</form>
</section>
<?php else: ?>
<section>
<?php if ($firstRun): ?>
<div class="tabs" role="tablist">
<button type="button" role="tab" aria-selected="true" data-mode="login">Log masuk</button>
<button type="button" role="tab" aria-selected="false" data-mode="register">Daftar admin</button>
</div>
<?php endif; ?>
<form id="authForm" data-next="<?= e($next) ?>">
<div class="err-msg" hidden></div>
<label class="f reg" hidden><span>Nama anda</span><input type="text" name="name" maxlength="60" autocomplete="name"></label>
<label class="f"><span>Nama pengguna</span><input type="text" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" required><small class="reg" hidden>Huruf kecil, nombor, titik, sengkang atau garis bawah.</small></label>
<label class="f"><span>Kata laluan</span><input type="password" name="password" autocomplete="current-password" required></label>
<button class="btn big" type="submit" style="width:100%">Log masuk</button>
</form>
</section>
<?php endif; ?>
</div>
</main>
<?php page_end(['assets/login.js']); ?>
