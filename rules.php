<?php
require __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$rules = db()->query('SELECT content FROM choir_rules WHERE id=1')->fetchColumn();
echo json_encode(['rules' => $rules], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
