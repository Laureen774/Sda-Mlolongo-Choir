<?php
// Runtime settings come from environment variables. Keep credentials out of source control.
$env = static function (string $name, ?string $default = null): ?string {
    $value = getenv($name);
    return $value === false || $value === '' ? $default : $value;
};

return [
    'admin_password_hash' => $env('ADMIN_PASSWORD_HASH', ''),
    'mail' => [
        'to' => $env('MAIL_TO', 'mlolongocentralchurch@gmail.com,thesonofnyachula@gmail.com'),
        'from' => $env('MAIL_FROM', ''),
    ],
    'turso' => [
        'database_url' => $env('TURSO_DATABASE_URL', ''),
        'auth_token' => $env('TURSO_AUTH_TOKEN', ''),
    ],
    'daraja' => [
        'base' => $env('MPESA_BASE_URL', 'https://api.safaricom.co.ke'),
        'consumer_key' => $env('MPESA_CONSUMER_KEY', ''),
        'consumer_secret' => $env('MPESA_CONSUMER_SECRET', ''),
        'shortcode' => $env('MPESA_SHORTCODE', ''),
        'passkey' => $env('MPESA_PASSKEY', ''),
        'callback_url' => $env('MPESA_CALLBACK_URL', ''),
        'amount' => (int)$env('MPESA_AMOUNT', '400'),
        'type' => 'CustomerPayBillOnline',
    ],
];
