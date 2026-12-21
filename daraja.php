<?php
// Sends an STK push. Returns [checkoutRequestId|null, rawResponse]
function stk_push(string $phone): array {
    $cfg = require __DIR__ . '/config.php';
    $d = $cfg['daraja'];

    $ch = curl_init($d['base'] . '/oauth/v1/generate?grant_type=client_credentials');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_USERPWD => $d['consumer_key'] . ':' . $d['consumer_secret']]);
    $token = json_decode(curl_exec($ch), true)['access_token'] ?? '';
    curl_close($ch);
    if (!$token) return [null, 'no token'];

    $ts = date('YmdHis');
    $payload = [
        'BusinessShortCode' => $d['shortcode'],
        'Password'          => base64_encode($d['shortcode'] . $d['passkey'] . $ts),
        'Timestamp'         => $ts,
        'TransactionType'   => $d['type'],
        'Amount'            => $d['amount'],
        'PartyA'            => $phone,
        'PartyB'            => $d['shortcode'],
        'PhoneNumber'       => $phone,
        'CallBackURL'       => $d['callback_url'],
        'AccountReference'  => 'ChoirFee',
        'TransactionDesc'   => 'Choir application',
    ];
    $ch = curl_init($d['base'] . '/mpesa/stkpush/v1/processrequest');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ["Authorization: Bearer $token", 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload),
    ]);
    $out = curl_exec($ch);
    curl_close($ch);
    if (getenv('TURSO_DATABASE_URL') === false || getenv('TURSO_DATABASE_URL') === '') {
        file_put_contents(__DIR__ . '/data/stk_log.txt', $out . PHP_EOL, FILE_APPEND);
    }
    $res = json_decode($out, true);
    return [$res['CheckoutRequestID'] ?? null, $out];
}
