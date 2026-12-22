# NS-12 Alumni Association

Laravel 12 backend and Vue 3 single-page application for the NS-12 Alumni Association.

## Local setup

Requires PHP 8.2+, Composer, Node.js, npm, and SQLite (or MySQL 8+).

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan db:seed
npm run build
php artisan serve
```

The default `.env.example` uses SQLite. For MySQL, set `DB_CONNECTION=mysql` and the `DB_*` connection variables before migrating. Run `npm run dev` in another terminal for frontend hot reload.

`db:seed` creates roles and permissions. To create the initial Super Admin, set `NS12_SUPERADMIN_EMAIL` and `NS12_SUPERADMIN_PASSWORD` in your local `.env` before seeding. No default admin password is stored in the repository. Set `APP_URL` to the URL you actually use and configure a mail service before relying on password reset emails; local development logs mail to `storage/logs/laravel.log`.

## Checks

```bash
php artisan test
npm run build
vendor/bin/pint --test
```

Tests use an in-memory SQLite database. `.env`, `vendor`, `node_modules`, the local SQLite database, and compiled assets are intentionally ignored by Git.

When moving to another PC, clone the branch with your latest work, run the local setup above, and read [project progress](docs/PROGRESS.md) for the exact phase handoff. Local `.env` values and database records need separate secure transfer if you want to retain them.

## Current status

The frontend has live management screens, dashboards, homepage highlights, committee listings, and contact handling. Phases 2.1–2.7, 3.1, and 3.2 provide the schema, session authentication, member and committee workflows, monthly chada collection, charity workflows, accounting ledger and reports, notices, and guarded media APIs. Remaining deployment preparation and manual acceptance are tracked in [project progress](docs/PROGRESS.md) and [the execution plan](docs/PHASE_EXECUTION_PLAN.md). The owner will manually test and accept each phase after the coding phases are finished.

After pulling Phase 2.5 code, run `php artisan migrate` and `php artisan db:seed` to add the charity workflow fields and new permissions. Public donation submissions remain pending until staff verify payment; only verification creates income and increases a project total. Help-request approval records a decision, not a disbursement. Any actual payout must be recorded through the project expense flow.

After pulling Phase 2.6 code, run `php artisan migrate` and `php artisan db:seed` again. General income and expenses are entered from the ledger screen; project expenses remain in project management. A Treasurer requests a correction or refund, and an Admin or Super Admin approves or rejects it. Pending and rejected requests do not affect balances. Original entries are retained, reports sum posted entries, and CSV exports reflect the selected report filters.

For monthly chada, a Treasurer or Super Admin sets the yearly rate and generates dues from the Chada screen. The `chada:generate` command is scheduled for the first day of each month at 00:05 in `APP_TIMEZONE` (default `Asia/Dhaka`). A production cron must run `php artisan schedule:run` every minute for that schedule to execute. Re-running the command or pressing Generate dues safely skips existing rows. The optional `late_fee` setting is stored but is not applied automatically until a late-fee policy is defined.
