# Database setup

## Local development

The app uses SQLite locally. You do not need to create a database manually:

1. Make sure PHP has the `pdo_sqlite` extension enabled (`php -m` should list `pdo_sqlite`).
2. Start the app from this folder with `php -S localhost:8000`.
3. Open `http://localhost:8000/apply.html` or `http://localhost:8000/admin.php`.

The first PHP request creates `data/choir.db` and the `applicants` and `choir_rules` tables. The `data/` folder is ignored by Git so applicant records and signatures are not uploaded.

## Vercel

Do not use the local SQLite file for a live Vercel deployment. Function filesystems are temporary, so records can disappear and concurrent function instances will not share the same file. A hosted PostgreSQL database such as Supabase can provide durable storage, but this project currently uses SQLite-specific PDO statements. The database layer must be migrated to PostgreSQL before using Supabase; creating a Supabase project alone will not make this app connect to it.

After a public deployment URL exists, set `MPESA_CALLBACK_URL` to `https://YOUR-DOMAIN/callback.php` in the host's environment variables. Keep all M-Pesa keys and the admin password hash in the host settings, never in Git.
