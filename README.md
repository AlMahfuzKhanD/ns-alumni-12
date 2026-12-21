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
npm run build
php artisan serve
```

The default `.env.example` uses SQLite. For MySQL, set `DB_CONNECTION=mysql` and the `DB_*` connection variables before migrating. Run `npm run dev` in another terminal for frontend hot reload.

## Checks

```bash
php artisan test
npm run build
vendor/bin/pint --test
```

Tests use an in-memory SQLite database. `.env`, `vendor`, `node_modules`, the local SQLite database, and compiled assets are intentionally ignored by Git.

## Current status

The frontend is a UI prototype with sample data. Phase 2.1 database migrations are implemented. Authentication, APIs, and frontend integration remain to be built. See [the execution plan](docs/PHASE_EXECUTION_PLAN.md) for the phase sequence.
