<?php
// Pages: / (trip list) and /?t=<slug> (one trip).
require_once __DIR__ . '/trips.php';
require_once __DIR__ . '/layout.php';

$slug = (string)($_GET['t'] ?? '');
if ($slug === '') {
    require __DIR__ . '/home.php';
    exit;
}
require __DIR__ . '/trip.php';
