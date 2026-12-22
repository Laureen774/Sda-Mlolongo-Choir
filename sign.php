<?php
require __DIR__ . '/session.php';
if (empty($_SESSION['ok'])) { http_response_code(403); exit; }
require_once __DIR__ . '/db.php';
$st = db()->prepare('SELECT signature FROM applicants WHERE id=?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$stored = (string)$st->fetchColumn();
if (preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $stored, $m)) {
    $png = base64_decode($m[1], true);
    if ($png === false) { http_response_code(404); exit; }
    header('Content-Type: image/png');
    echo $png;
    exit;
}
$f = basename($stored);
$path = __DIR__ . '/data/signatures/' . $f;
if (!$f || !is_file($path)) { http_response_code(404); exit; }
header('Content-Type: image/png');
readfile($path);
