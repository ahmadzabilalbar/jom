<?php
// Shared page head and top bar.

function asset(string $path): string
{
    // Version by file time so browsers pick up changes.
    $f = ROOT_DIR . '/' . $path;
    return $path . (is_file($f) ? '?v=' . filemtime($f) : '');
}

function page_start(string $title, string $bodyClass = '', array $nav = []): void
{
    if (extension_loaded('zlib') && !ini_get('zlib.output_compression')) {
        ob_start('ob_gzhandler');
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    $user = auth_user();
    $site = app_config()['site_name'];
    ?><!doctype html>
<html lang="ms">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<meta name="theme-color" content="#173a31">
<title><?= e($title) ?></title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%23173a31'/%3E%3Cpath d='M4 25l9-14 5 7 3-4 7 11z' fill='%23b9d8c2'/%3E%3Ccircle cx='23' cy='9' r='3' fill='%23c9541f'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@100..125,500..800&family=Atkinson+Hyperlegible:ital,wght@0,400;0,700;1,400&display=swap">
<link rel="stylesheet" href="<?= e(asset('assets/jom.css')) ?>">
</head>
<body class="<?= e($bodyClass) ?>">
<nav class="topnav" aria-label="Menu utama">
<div class="in">
<a class="brand" href="./"><?= e($site) ?></a>
<?php foreach ($nav as [$label, $href]): ?>
<a href="<?= e($href) ?>"><?= e($label) ?></a>
<?php endforeach; ?>
<span class="sp"></span>
<?php if ($user): ?>
<a class="who" href="login.php" title="Akaun"><?= e($user['name']) ?></a>
<button type="button" class="lnk" id="logoutBtn">Log keluar</button>
<?php else: ?>
<a href="login.php?next=<?= e(rawurlencode($_SERVER['REQUEST_URI'] ?? '')) ?>">Log masuk</a>
<?php endif; ?>
</div>
</nav>
<?php
}

function page_end(array $scripts = []): void
{
    ?>
<div id="toast" role="status" aria-live="polite" hidden></div>
<script src="<?= e(asset('assets/common.js')) ?>"></script>
<?php foreach ($scripts as $s): ?>
<script src="<?= e(asset($s)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}

/** JSON for inline <script>, safe against </script> in data. */
function js($v): string
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
}
