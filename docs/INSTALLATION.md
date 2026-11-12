# Installation (local, no Docker / Redis)

Requirements: PHP ≥ 8.3 (tested with 8.4.27) with `pdo_mysql, mbstring, xml, curl, gd, zip, intl*, bcmath, fileinfo`; Composer 2; Node.js ≥ 20 + npm; MySQL 8.

```bash
git clone <repo> && cd Agent-leads
composer install
npm install
cp .env.example .env
php artisan key:generate
```

1. Create the databases:
   ```sql
   CREATE DATABASE leads_intelligence CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE leads_intelligence_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
2. Fill `DB_USERNAME` / `DB_PASSWORD` in `.env`. For tests create `.env.testing` (copy of `.env` with `APP_ENV=testing` and
   `DB_DATABASE=leads_intelligence_testing`; it is git-ignored).
3. Provider keys (each integration stays disabled-by-configuration until its key is present):
   `GOOGLE_PLACES_API_KEY`, `PAGESPEED_API_KEY`, `ANTHROPIC_API_KEY` (+ `ANTHROPIC_MODEL`), SMTP `MAIL_*` with `MAIL_MAILER=smtp`.
4. Migrate and seed reference data (templates, scoring profiles, prompt versions — **no fake companies**):
   ```bash
   php artisan migrate --seed
   php artisan users:create-admin you@company.it --name="Your Name"   # prints a generated password once
   ```
5. Build assets: `npm run build` (or `npm run dev` while developing).

\* `intl` is optional.

See `DEVELOPMENT.md` to run the server, workers and scheduler.
