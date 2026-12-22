# Database setup

## Local development

The app uses SQLite locally. You do not need to create a database manually:

1. Make sure PHP has the `pdo_sqlite` extension enabled (`php -m` should list `pdo_sqlite`).
2. Start the app from this folder with `php -S localhost:8000`.
3. Open `http://localhost:8000/apply.html` or `http://localhost:8000/admin.php`.

The first PHP request creates `data/choir.db` and the `applicants` and `choir_rules` tables. The `data/` folder is ignored by Git so applicant records and signatures are not uploaded.

## Turso Cloud and Vercel

The app can use Turso through its SQL-over-HTTP API when both `TURSO_DATABASE_URL` and `TURSO_AUTH_TOKEN` are set. It creates the `applicants` and `choir_rules` tables on first connection. Signatures are stored with applicant rows when Turso is enabled.

In the Turso dashboard, open the database and copy its URL. Create a read/write database token. Add the URL as `TURSO_DATABASE_URL` and the token as `TURSO_AUTH_TOKEN` in the host's environment settings. Keep the token private and out of Git.

The root `Dockerfile.vercel` packages the PHP application with FrankenPHP for Vercel's container runtime. It serves `apply.html` and executes the PHP endpoints. Admin sessions are stored in Turso so they work across function instances. On Vercel, leave the project root directory set to the repository root and redeploy after environment variables are added.

Set `MPESA_CONSUMER_KEY`, `MPESA_CONSUMER_SECRET`, `MPESA_SHORTCODE`, and `MPESA_PASSKEY` in the host environment. `MPESA_CALLBACK_URL` must be a publicly reachable HTTPS URL such as `https://YOUR-DOMAIN/callback.php`; Safaricom uses it to report payment results. The integration uses production by default. To use Daraja sandbox credentials, set `MPESA_BASE_URL` to `https://sandbox.safaricom.co.ke`; production uses `https://api.safaricom.co.ke`. Keep all M-Pesa keys and the admin password hash in the host settings, never in Git.

## InfinityFree

InfinityFree uses MySQL. Create a MySQL database in its control panel and note the exact database name, username, password, and host. Upload the site into `htdocs`, preserving the `admin` folder and the existing file layout. The Vercel Dockerfile and Caddyfile are not used.

Create `config.local.php` beside `config.php` on the hosting account:

```php
<?php
return [
    'admin_password_hash' => 'PASTE_PASSWORD_HASH_HERE',
    'mysql' => [
        'host' => 'MYSQL_HOST_FROM_PANEL',
        'database' => 'MYSQL_DATABASE_NAME',
        'username' => 'MYSQL_USERNAME',
        'password' => 'MYSQL_PASSWORD',
        'port' => '3306',
    ],
    'daraja' => [
        'base' => 'https://sandbox.safaricom.co.ke',
        'consumer_key' => 'YOUR_DARAJA_KEY',
        'consumer_secret' => 'YOUR_DARAJA_SECRET',
        'shortcode' => 'YOUR_SHORTCODE',
        'passkey' => 'YOUR_PASSKEY',
        'callback_url' => 'https://YOUR-DOMAIN/callback.php',
    ],
];
```

Generate a password hash locally with `php -r "echo password_hash('YOUR_ADMIN_PASSWORD', PASSWORD_DEFAULT), PHP_EOL;"`. Keep `config.local.php` private; Git ignores it. Tables are created automatically on first database connection. Verify Daraja sandbox credentials and callback reachability before switching to production. PHP `mail()` may be restricted by the host, so verify email notifications after upload.

## Render

Render deploys this app from the included Dockerfile. Connect the GitHub repository as a Docker web service. Configure `TURSO_DATABASE_URL` and `TURSO_AUTH_TOKEN` in Render environment settings so records persist across deploys and restarts; Render's local container disk is temporary. Also set `ADMIN_PASSWORD_HASH`, the `MPESA_*` settings, and mail settings in Render. After the first deploy, set `MPESA_CALLBACK_URL` to `https://YOUR-RENDER-SERVICE.onrender.com/callback.php` and redeploy. Use Turso rather than InfinityFree MySQL for Render because InfinityFree databases accept connections only from InfinityFree hosting.
