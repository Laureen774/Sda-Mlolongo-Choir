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
