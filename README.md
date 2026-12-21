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

## Current status

The frontend is a UI prototype with sample business data. Phases 2.1 and 2.2 provide the schema and real session authentication. Member approvals, business APIs, and most frontend data integration remain to be built. See [project progress](docs/PROGRESS.md) for the verified status and [the execution plan](docs/PHASE_EXECUTION_PLAN.md) for the phase sequence.
