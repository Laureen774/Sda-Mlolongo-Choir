<?php
/** Send an HTML notification using Resend's HTTPS API, with host mail as fallback. */
function notify(string $subject, string $html): bool {
    $cfg = require __DIR__ . '/config.php';
    $recipients = array_values(array_filter(array_map('trim', explode(',', $cfg['mail']['to'] ?? ''))));
    $from = trim($cfg['mail']['from'] ?? '');

    $validRecipients = count($recipients) > 0;
    foreach ($recipients as $recipient) {
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) { $validRecipients = false; break; }
    }
    $apiKey = trim($cfg['mail']['api_key'] ?? '');
    if (!$validRecipients || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        error_log('Choir notification email skipped: configure valid MAIL_TO recipients and MAIL_FROM address.');
        return false;
    }

    $subject = trim(str_replace(["\r", "\n"], ' ', $subject));
    $encodedSubject = function_exists('mb_encode_mimeheader')
        ? mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n")
        : $subject;
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: ' . $from,
    ];

    if ($apiKey !== '') {
        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['from' => $from, 'to' => $recipients, 'subject' => $subject, 'html' => $html], JSON_THROW_ON_ERROR),
        ]);
        $body = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($body === false || $httpCode < 200 || $httpCode >= 300) {
            error_log('Choir notification email rejected by Resend: ' . ($curlError ?: 'HTTP ' . $httpCode . ' ' . substr((string)$body, 0, 300)));
            return false;
        }
        return true;
    }

    $sent = mail(implode(', ', $recipients), $encodedSubject, $html, implode("\r\n", $headers));
    if (!$sent) error_log('Choir notification email could not be handed to the host mail service.');
    return $sent;
}
