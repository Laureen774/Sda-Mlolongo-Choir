<?php
// Sends an STK push. Returns [checkoutRequestId|null, errorMessage]
function stk_push(string $phone): array {
    $cfg = require __DIR__ . '/config.php';
    $d = $cfg['daraja'];

    $required = [
        'consumer_key' => 'MPESA_CONSUMER_KEY',
        'consumer_secret' => 'MPESA_CONSUMER_SECRET',
        'shortcode' => 'MPESA_SHORTCODE',
        'passkey' => 'MPESA_PASSKEY',
        'callback_url' => 'MPESA_CALLBACK_URL',
    ];
    $missing = [];
    foreach ($required as $key => $variable) {
        if ($d[$key] === '') $missing[] = $variable;
    }
    if ($missing) return [null, 'M-Pesa is not configured. Set: ' . implode(', ', $missing) . '.'];

    $ch = curl_init($d['base'] . '/oauth/v1/generate?grant_type=client_credentials');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_USERPWD => $d['consumer_key'] . ':' . $d['consumer_secret']]);
    $oauthBody = curl_exec($ch);
    $oauthCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $oauthError = curl_error($ch);
    curl_close($ch);
    $oauthResponse = is_string($oauthBody) ? json_decode($oauthBody, true) : null;
    $token = is_array($oauthResponse) ? ($oauthResponse['access_token'] ?? '') : '';
    if (!$token) {
        return [null, daraja_failure_message($oauthBody, $oauthCode, $oauthError, 'Could not get an M-Pesa access token.')];
    }

    $ts = date('YmdHis');
    $payload = [
        'BusinessShortCode' => $d['shortcode'],
        'Password'          => base64_encode($d['shortcode'] . $d['passkey'] . $ts),
        'Timestamp'         => $ts,
        'TransactionType'   => $d['type'],
        'Amount'            => $d['amount'],
        'PartyA'            => $phone,
        'PartyB'            => $d['party_b'] !== '' ? $d['party_b'] : $d['shortcode'],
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
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    if (getenv('TURSO_DATABASE_URL') === false || getenv('TURSO_DATABASE_URL') === '') {
        file_put_contents(__DIR__ . '/data/stk_log.txt', (is_string($out) ? $out : $curlError) . PHP_EOL, FILE_APPEND);
    }
    $res = is_string($out) ? json_decode($out, true) : null;
    $checkoutId = is_array($res) ? ($res['CheckoutRequestID'] ?? null) : null;
    if (!$checkoutId) {
        return [null, daraja_failure_message($out, $httpCode, $curlError, 'Safaricom did not accept the M-Pesa payment request.')];
    }
    return [$checkoutId, ''];
}

function daraja_failure_message(string|false $body, int $httpCode, string $curlError, string $fallback): string {
    if ($curlError !== '') return 'Could not connect to M-Pesa: ' . $curlError;
    $response = is_string($body) ? json_decode($body, true) : null;
    if (is_array($response)) {
        foreach (['errorMessage', 'error_description', 'ResponseDescription'] as $key) {
            if (!empty($response[$key])) return (string)$response[$key];
        }
    }
    if ($httpCode >= 400) return "M-Pesa service returned HTTP $httpCode.";
    return $fallback;
}
