<?php
require __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');

$payload = json_decode(file_get_contents('php://input'), true);
$callback = $payload['Body']['stkCallback'] ?? null;
if (!is_array($callback) || empty($callback['CheckoutRequestID']) || !isset($callback['ResultCode'])) {
    http_response_code(400);
    echo json_encode(['ResultCode' => 1, 'ResultDesc' => 'Invalid callback']);
    exit;
}

$checkoutId = (string)$callback['CheckoutRequestID'];
$resultCode = (int)$callback['ResultCode'];
$resultDesc = (string)($callback['ResultDesc'] ?? '');
if ($resultCode !== 0) {
    // Render captures PHP error_log output in the service runtime logs.
    error_log('Daraja STK callback failed: code=' . $resultCode . '; description=' . substr($resultDesc, 0, 300));
}
$receipt = null;
$amount = null;
foreach (($callback['CallbackMetadata']['Item'] ?? []) as $item) {
    if (($item['Name'] ?? '') === 'MpesaReceiptNumber') $receipt = (string)($item['Value'] ?? '');
    if (($item['Name'] ?? '') === 'Amount') $amount = (float)($item['Value'] ?? 0);
}

$st = db()->prepare('SELECT id FROM applicants WHERE checkout_id=? LIMIT 1');
$st->execute([$checkoutId]);
$applicantId = $st->fetchColumn();
if ($applicantId) {
    if ($resultCode === 0 && $receipt !== null && $receipt !== '') {
        db()->prepare("UPDATE applicants SET status='paid', receipt=?, amount=COALESCE(?, amount), paid_at=? WHERE id=?")
            ->execute([$receipt, $amount, date('Y-m-d H:i:s'), $applicantId]);
    } elseif ($resultCode !== 0) {
        db()->prepare("UPDATE applicants SET status='failed' WHERE id=? AND status!='paid'")->execute([$applicantId]);
    }
}

echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
