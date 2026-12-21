# Project progress

Last reviewed: 2026-12-22 (Asia/Dhaka)

## Current position

The frontend screens for Phases 1.0–1.6 exist as a navigable Vue prototype. Phase 2.1 migrations, Phase 2.2 session authentication, and Phase 2.3 member and committee workflows are coded and pass automated checks on local SQLite. Registration, login, logout, password reset, member review, member directory, and committee management now use the backend. Financial, project, notice, and dashboard business data remain samples. The owner has not manually accepted any phase.

The target discussed for coding the remaining phases is Friday, 2026-12-25. This is a target, not a verified delivery forecast. After coding, the owner will manually test phases one by one; issues found will be fixed before the owner declares each phase complete.

Status rule: **coded** means implementation and automated checks are ready for manual review. Only the owner marks a phase **complete** after manual testing and any fixes.

## Phase tracker

| Phase | Status | Evidence or remaining work |
| --- | --- | --- |
| 1.0 Environment and foundation | UI coded; manual test pending | Laravel, Vue, Vite, Tailwind, Pinia, and router are configured; local setup works. |
| 1.1 UI components and layouts | UI coded; manual test pending | Shared components and public/admin/auth layouts exist. |
| 1.2 Public website | UI coded; manual test pending | Public pages exist with hard-coded content. |
| 1.3 Authentication screens | Coded; manual test pending | Forms use real auth endpoints; phone-only accounts cannot use email password recovery. |
| 1.4 Dashboards | UI coded; manual test pending | Admin, treasurer, and member dashboards use sample figures. |
| 1.5 Member operations UI | Coded; manual test pending | Member directory, approvals, detail, and committee screens use live APIs; chada remains a sample flow. |
| 1.6 Charity, accounting, notices UI | UI coded; manual test pending | Management screens exist; records are sample data. |
| 2.1 Database migrations | Coded; manual test pending | Business tables, keys, indexes, and soft deletes migrated on SQLite; MySQL has not been verified. |
| 2.2 Authentication and permissions | Coded; manual test pending | Sanctum sessions, Spatie roles, auth endpoints, rate limits, CSRF, and route guards are in place. Initial admin credentials must be supplied locally. |
| 2.3 Member and committee APIs | Coded; manual test pending | Approval/rejection, unique codes, directory and profile updates, committee terms and assignments, access checks, audit records, and live management screens are implemented. |
| 2.4 Chada and payment APIs | Not started | Due generation, collections, receipts, and ledger entries. |
| 2.5 Projects and donation APIs | Not started | Campaigns, donations, and help requests. |
| 2.6 Accounting APIs | Not started | Ledger, adjustments, reports, and audit rules. |
| 2.7 Notices, jobs, and media APIs | Not started | Publishing and protected uploads. |
| 3.1 Frontend API integration | Partial | Auth, member, and committee management screens are connected; finance, projects, notices, dashboards, and public business content still use samples. |
| 3.2 QA and permissions audit | Not started | End-to-end, financial, authorization, and responsive checks. |
| 3.3 Deployment preparation | Not started | Production configuration, workers, scheduler, backups, and release checks. |

## Latest verification

- `php artisan migrate:status`: all migrations, including the Phase 2.3 review and committee detail migration, ran on the local SQLite database.
- `php artisan test`: 17 tests passed, 115 assertions. Coverage includes registration through approval, rejection, member edits and status, role permissions, assignment changes, and public data privacy.
- `npm run build`: passed.
- `vendor/bin/pint --test` on Phase 2.3 PHP files and `git diff --check`: passed.
- Local HTTP check: Sanctum CSRF cookie returned 204; login without the CSRF token returned 419; login with the token reached validation and returned 422 for invalid credentials.
- `composer audit`: no security vulnerability advisories after refreshing the Composer lockfile within existing package constraints.
- The local `.env`, SQLite database, `vendor`, and `node_modules` are ignored by Git; a fresh clone still needs the [README setup](../README.md).

## Phase 2.3 handoff for owner testing

1. Register a new account, confirm it cannot log in while pending, then approve it and log in with its new `NS12-XXXX` code.
2. Reject another application and confirm it cannot log in. Check that the reason is recorded for reviewers.
3. Filter the directory, edit a member, suspend and reactivate an approved member, and export CSV.
4. Create a committee term, assign and remove members, archive the term, and check that committee access follows current assignments. Granting Treasurer requires a Super Admin.

## Next coding milestone: Phase 2.4

Build monthly chada due generation, payment collection, receipts, and linked ledger entries. The owner will test and accept Phase 2.3 later under the workflow above.

## Continue on another PC

1. Clone this repository and check out the branch containing this progress file. Read this file and [PHASE_EXECUTION_PLAN.md](PHASE_EXECUTION_PLAN.md) before starting work.
2. Follow the [README local setup](../README.md): install Composer and npm packages, create a local `.env` from `.env.example`, generate an app key, create the database, migrate, and seed roles. Supply your own initial Super Admin credentials in `.env` before seeding.
3. Run `php artisan test` and `npm run build` to verify the new machine. Start with Phase 2.4; keep the owner’s manual acceptance status separate from coding status.

Git carries source code, migrations, tests, and these docs. The ignored `.env`, local SQLite database, `vendor`, and `node_modules` do not move with a clone. If existing local records are needed on the new PC, transfer a database backup separately and securely; migrations create an empty schema, not those records.

The UI still displays sample receipts, financial totals, projects, notices, and dashboard figures. Treat those as demonstration content until their backend phases are coded. Password recovery is email-only; members registering without email need an administrator-assisted reset until an SMS or verified-email update flow exists. Phase 2.3 does not send approval or rejection messages automatically.
