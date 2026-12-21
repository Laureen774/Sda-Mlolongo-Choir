<?php
header('Content-Type: application/json');
require __DIR__ . '/db.php';
$st = db()->prepare('SELECT status, receipt FROM applicants WHERE submission_id=?');
$st->execute([$_GET['t'] ?? '']);
$r = $st->fetch(PDO::FETCH_ASSOC);
echo json_encode($r ?: ['status' => 'unknown']);