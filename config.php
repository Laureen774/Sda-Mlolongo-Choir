<?php
// Runtime settings come from environment variables. Keep credentials out of source control.
$env = static function (string $name, ?string $default = null): ?string {
    $value = getenv($name);
    return $value === false || $value === '' ? $default : $value;
};

$config = [
    'admin_password_hash' => $env('ADMIN_PASSWORD_HASH', ''),
    'mail' => [
        'to' => $env('MAIL_TO', 'mlolongocentralchurchchoir@gmail.com,thesonofnyachula@gmail.com'),
        'from' => $env('MAIL_FROM', ''),
        'api_key' => $env('RESEND_API_KEY', ''),
    ],
    'turso' => [
        'database_url' => $env('TURSO_DATABASE_URL', ''),
        'auth_token' => $env('TURSO_AUTH_TOKEN', ''),
    ],
    'mysql' => [
        'host' => $env('MYSQL_HOST', ''),
        'database' => $env('MYSQL_DATABASE', ''),
        'username' => $env('MYSQL_USERNAME', ''),
        'password' => $env('MYSQL_PASSWORD', ''),
        'port' => $env('MYSQL_PORT', '3306'),
    ],
    'daraja' => [
        'base' => $env('MPESA_BASE_URL', 'https://api.safaricom.co.ke'),
        'consumer_key' => $env('MPESA_CONSUMER_KEY', ''),
        'consumer_secret' => $env('MPESA_CONSUMER_SECRET', ''),
        'shortcode' => $env('MPESA_SHORTCODE', ''),
        'passkey' => $env('MPESA_PASSKEY', ''),
        'callback_url' => $env('MPESA_CALLBACK_URL', ''),
        'party_b' => $env('MPESA_PARTY_B', ''),
        'amount' => (int)$env('MPESA_AMOUNT', '400'),
        'type' => $env('MPESA_TRANSACTION_TYPE', 'CustomerPayBillOnline'),
    ],
];

// Optional private overrides for shared hosts without environment variable settings.
$localConfig = __DIR__ . '/config.local.php';
if (is_file($localConfig)) {
    $overrides = require $localConfig;
    if (is_array($overrides)) $config = array_replace_recursive($config, $overrides);
}
return $config;
