<?php
// Sign in / create account. When signed in: change password.
require_once __DIR__ . '/trips.php';
require_once __DIR__ . '/layout.php';

$user = auth_user();
$cfg = app_config();
// Only go back to a page on this site.
$next = (string)($_GET['next'] ?? '');
if (!preg_match('#^/[^/\\\\]#', $next)) {
    $next = './';
}

page_start(($user ? 'Account' : 'Sign in') . ' · ' . $cfg['site_name']);
?>
<header class="hero"><div class="hero-in"><h1><?= $user ? 'Your account' : 'Sign in' ?></h1>
<?php if (!$user): ?><p class="lede">You need an account to create trips, edit them, or open a private trip you were added to.</p><?php endif; ?>
</div></header>
<div class="ridge" aria-hidden="true"></div>
<main>
<div class="auth">
<?php if ($user): ?>
<section>
<p style="margin:0 0 4px">Signed in as <b><?= e($user['name']) ?></b></p>
<p class="hint">Username: <b><?= e($user['username']) ?></b><?= $user['admin'] ? ' · admin (can see and edit every trip)' : '' ?>. Organisers add you to private trips with this username.</p>
</section>
<section>
<div class="head"><h2>Change password</h2></div>
<form id="pwForm">
<div class="err-msg" hidden></div>
<label class="f"><span>Current password</span><input type="password" name="current" autocomplete="current-password" required></label>
<label class="f"><span>New password</span><input type="password" name="password" autocomplete="new-password" minlength="8" required><small>At least 8 characters. Other devices will be signed out.</small></label>
<button class="btn" type="submit">Change password</button>
</form>
</section>
<?php else: ?>
<section>
<div class="tabs" role="tablist">
<button type="button" role="tab" aria-selected="true" data-mode="login">Sign in</button>
<button type="button" role="tab" aria-selected="false" data-mode="register">Create account</button>
</div>
<form id="authForm" data-next="<?= e($next) ?>">
<div class="err-msg" hidden></div>
<label class="f reg" hidden><span>Your name</span><input type="text" name="name" maxlength="60" autocomplete="name"></label>
<label class="f"><span>Username</span><input type="text" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" required><small class="reg" hidden>Lowercase letters, numbers, dot, dash or underscore. Organisers use it to add you to trips.</small></label>
<label class="f"><span>Password</span><input type="password" name="password" autocomplete="current-password" required></label>
<?php if ($cfg['signup_code'] !== ''): ?>
<label class="f reg" hidden><span>Sign-up code</span><input type="text" name="code" autocomplete="off"><small>Ask the site owner for the code.</small></label>
<?php endif; ?>
<button class="btn big" type="submit" style="width:100%">Sign in</button>
</form>
</section>
<?php endif; ?>
</div>
</main>
<?php page_end(['assets/login.js']); ?>
