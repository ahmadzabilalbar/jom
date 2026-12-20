<?php
// Shared page head and top bar.

function asset(string $path): string
{
    // Version so browsers pick up changes: the deployed commit on Vercel (file times there are all the same), else file time.
    $sha = (string)getenv('VERCEL_GIT_COMMIT_SHA');
    $f = ROOT_DIR . '/' . $path;
    $v = $sha !== '' ? substr($sha, 0, 10) : (is_file($f) ? (string)filemtime($f) : '');
    return base_url() . $path . ($v === '' ? '' : '?v=' . $v);
}

// Top-bar colour per trip type (same as --pine in jom.css), for the phone's address bar.
const THEME_COLOR = ['camping' => '#173a31', 'travel' => '#1c2b4a', 'explore' => '#3a2a1c', 'beach' => '#0c4550', 'family' => '#3a2146'];

/** The site name as shown on the page: "Jom" with a superscript 3 (jomjomjom). */
function brand_html(): string
{
    return e(app_config()['site_name']) . '<sup>3</sup>';
}

/** The site name in browser tab titles and copied text: "Jom³". */
function brand_text(): string
{
    return app_config()['site_name'] . '³';
}

/** https://host of this request, for links in previews (WhatsApp needs full URLs). */
function site_origin(): string
{
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

/**
 * Link preview (WhatsApp, Telegram, Facebook): $meta = [title, description, image (full URL or path from the
 * site root), url]. Missing parts fall back to the site's own.
 */
function preview_tags(string $title, array $meta): string
{
    $img = $meta['image'] ?? 'assets/og/camping.png';
    if (!preg_match('#^https?://#', $img)) {
        $img = site_origin() . base_url() . $img;
    }
    $tags = [
        'og:type' => 'website',
        'og:site_name' => brand_text(),
        'og:title' => $meta['title'] ?? $title,
        'og:description' => $meta['description'] ?? (string)app_config()['site_tagline'],
        'og:image' => $img,
        'og:url' => $meta['url'] ?? site_origin() . strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?'),
        'og:locale' => 'ms_MY',
    ];
    $out = '<meta name="description" content="' . e($tags['og:description']) . '">' . "\n";
    foreach ($tags as $k => $v) {
        $out .= '<meta property="' . $k . '" content="' . e($v) . '">' . "\n";
    }
    if (!isset($meta['image']) || !preg_match('#^https?://#', (string)$meta['image'])) {
        $out .= '<meta property="og:image:width" content="1200">' . "\n" . '<meta property="og:image:height" content="630">' . "\n";
    }
    return $out . '<meta name="twitter:card" content="summary_large_image">' . "\n";
}

function page_start(string $title, string $bodyClass = '', array $nav = [], array $meta = []): void
{
    $themeColor = preg_match('/\btheme-(\w+)/', $bodyClass, $m) ? (THEME_COLOR[$m[1]] ?? '#173a31') : '#173a31';
    if (extension_loaded('zlib') && !ini_get('zlib.output_compression')) {
        ob_start('ob_gzhandler');
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    $user = auth_user();
    ?><!doctype html>
<html lang="ms">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<meta name="theme-color" content="<?= e($themeColor) ?>">
<title><?= e($title) ?></title>
<?= preview_tags($title, $meta) ?><link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%23173a31'/%3E%3Cpath d='M4 25l9-14 5 7 3-4 7 11z' fill='%23b9d8c2'/%3E%3Ccircle cx='23' cy='9' r='3' fill='%23c9541f'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@100..125,500..800&family=Atkinson+Hyperlegible:ital,wght@0,400;0,700;1,400&display=swap">
<link rel="stylesheet" href="<?= e(asset('assets/jom.css')) ?>">
</head>
<body class="<?= e($bodyClass) ?>">
<nav class="topnav" aria-label="Menu utama">
<div class="in">
<a class="brand" href="<?= e(base_url()) ?>" aria-label="<?= e(brand_text()) ?>"><?= brand_html() ?></a>
<?php foreach ($nav as [$label, $href]): ?>
<a href="<?= e($href) ?>"><?= e($label) ?></a>
<?php endforeach; ?>
<span class="sp"></span>
<?php if ($user || preg_grep('/^jom_ta_/', array_keys($_COOKIE))): ?>
<span class="who"><?= $user ? 'Superadmin' : 'Admin trip' ?></span>
<button type="button" class="lnk" id="logoutBtn" title="Lupakan kunci pada pelayar ini">Log keluar</button>
<?php endif; ?>
</div>
</nav>
<?php
}

function page_end(array $scripts = []): void
{
    ?>
<div id="toast" role="status" aria-live="polite" hidden></div>
<script>var BASE = <?= js(base_url()) ?>;</script>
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
