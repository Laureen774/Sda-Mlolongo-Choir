<?php
session_start();
if (empty($_SESSION['ok'])) { http_response_code(403); exit; }
require __DIR__ . '/db.php';
$st = db()->prepare('SELECT signature FROM applicants WHERE id=?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$f = basename((string)$st->fetchColumn());
$path = __DIR__ . '/data/signatures/' . $f;
if (!$f || !is_file($path)) { http_response_code(404); exit; }
header('Content-Type: image/png');
readfile($path);