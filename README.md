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

The frontend is a UI prototype with sample finance, project, notice, and dashboard data. Phases 2.1–2.3 provide the schema, session authentication, and live member and committee workflows. Remaining business APIs and frontend integration are tracked in [project progress](docs/PROGRESS.md) and [the execution plan](docs/PHASE_EXECUTION_PLAN.md). The owner will manually test and accept each phase after the coding phases are finished.
