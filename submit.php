<?php
header('Content-Type: application/json');
require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/daraja.php';
$cfg = require __DIR__ . '/config.php';

function out(array $a, int $code = 200): void { http_response_code($code); echo json_encode($a); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['ok' => false, 'message' => 'POST only'], 405);
if (!empty($_POST['website'])) out(['ok' => true, 'token' => 'x']); // honeypot for bots

$name  = trim($_POST['name'] ?? '');
$voice = $_POST['voice'] ?? '';
$phone = preg_replace('/\D/', '', $_POST['phone'] ?? '');
if (strlen($phone) === 10 && $phone[0] === '0') $phone = '254' . substr($phone, 1);
elseif (strlen($phone) === 9) $phone = '254' . $phone;

if (mb_strlen($name) < 3)                       out(['ok' => false, 'message' => 'Please enter your full name.'], 422);
if (!in_array($voice, ['Soprano','Alto','Tenor','Bass'], true)) out(['ok' => false, 'message' => 'Choose your voice part.'], 422);
if (!preg_match('/^254[17]\d{8}$/', $phone))    out(['ok' => false, 'message' => 'Enter a valid Safaricom number, e.g. 0712345678.'], 422);
if (empty($_POST['agree']))                     out(['ok' => false, 'message' => 'Please accept the commitment statement.'], 422);

$sig = $_POST['signature'] ?? '';
if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $sig, $m) || strlen($m[1]) > 300000)
    out(['ok' => false, 'message' => 'Please sign in the signature box.'], 422);
$png = base64_decode($m[1], true);
if ($png === false || substr($png, 0, 8) !== "\x89PNG\r\n\x1a\n")
    out(['ok' => false, 'message' => 'Invalid signature. Please sign again.'], 422);

$pdo = db();
$st = $pdo->prepare('SELECT * FROM applicants WHERE phone=? ORDER BY id DESC LIMIT 1');
$st->execute([$phone]);
$existing = $st->fetch(PDO::FETCH_ASSOC);

if ($existing && $existing['status'] === 'paid')
    out(['ok' => false, 'message' => 'This number has already paid. Thank you!'], 409);

if ($existing) {                       // retry for an unpaid applicant
    if (time() - (int)$existing['last_push'] < 45)
        out(['ok' => false, 'message' => 'A prompt was just sent. Please wait a moment before retrying.'], 429);
    $token = $existing['submission_id'];
    $id = $existing['id'];
    $pdo->prepare('UPDATE applicants SET name=?, voice=? WHERE id=?')->execute([$name, $voice, $id]);
} else {                               // first submission
    $token = bin2hex(random_bytes(8));
    $pdo->prepare('INSERT INTO applicants (submission_id,name,phone,voice) VALUES (?,?,?,?)')
        ->execute([$token, $name, $phone, $voice]);
    $id = $pdo->lastInsertId();
    $n = htmlspecialchars($name); $v = htmlspecialchars($voice);
    notify("New choir application: $name",
        "<h3>New choir application</h3><p><b>Name:</b> $n<br><b>Phone:</b> $phone<br><b>Voice:</b> $v<br>
         <b>Payment:</b> STK push sent (KES {$cfg['daraja']['amount']})<br><b>Time:</b> " . date('d M Y, H:i') . "</p>");
}

$isTurso = getenv('TURSO_DATABASE_URL') !== false && getenv('TURSO_DATABASE_URL') !== '';
if ($isTurso) {
    $signatureValue = 'data:image/png;base64,' . base64_encode($png);
} else {
    if (!is_dir(__DIR__ . '/data/signatures')) mkdir(__DIR__ . '/data/signatures', 0775, true);
    file_put_contents(__DIR__ . "/data/signatures/$token.png", $png);
    $signatureValue = "$token.png";
}
$pdo->prepare('UPDATE applicants SET signature=? WHERE id=?')->execute([$signatureValue, $id]);

[$checkout, $pushError] = stk_push($phone);
$status = $checkout ? 'prompt_sent' : 'push_failed';
$pdo->prepare('UPDATE applicants SET checkout_id=?, status=?, last_push=? WHERE id=?')
    ->execute([$checkout, $status, time(), $id]);

if (!$checkout) out(['ok' => false, 'message' => $pushError ?: 'Could not send the M-Pesa prompt. Please try again.'], 502);
out(['ok' => true, 'token' => $token]);
