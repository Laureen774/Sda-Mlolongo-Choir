<?php
/** Send an HTML notification using the PHP mail transport configured by the host. */
function notify(string $subject, string $html): bool {
    $cfg = require __DIR__ . '/config.php';
    $to = trim($cfg['mail']['to'] ?? '');
    $from = trim($cfg['mail']['from'] ?? '');

    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        error_log('Choir notification email skipped: configure valid MAIL_TO and MAIL_FROM addresses.');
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

    $sent = mail($to, $encodedSubject, $html, implode("\r\n", $headers));
    if (!$sent) error_log('Choir notification email could not be handed to the host mail service.');
    return $sent;
}
