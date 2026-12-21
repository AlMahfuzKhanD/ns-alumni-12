# Project progress

Last reviewed: 2026-12-22 (Asia/Dhaka)

## Current position

The frontend screens for Phases 1.0–1.6 exist as a navigable Vue prototype. Business data and actions are still simulated. Phase 2.1 database migrations and Phase 2.2 session authentication are implemented and run on local SQLite. Registration, login, logout, password reset, and profile retrieval now use the backend. Phase 2.3 member approval and committee APIs are next.

The target discussed for the remaining work is Friday, 2026-12-25. This is a target, not a verified delivery forecast; the remaining phases include financial workflows, integration, security, and release testing.

## Phase tracker

| Phase | Status | Evidence or remaining work |
| --- | --- | --- |
| 1.0 Environment and foundation | Prototype built | Laravel, Vue, Vite, Tailwind, Pinia, and router are configured; local setup works. |
| 1.1 UI components and layouts | Prototype built | Shared components and public/admin/auth layouts exist. |
| 1.2 Public website | Prototype built | Public pages exist with hard-coded content. |
| 1.3 Authentication screens | Connected | Forms use real auth endpoints; phone-only accounts cannot use email password recovery. |
| 1.4 Dashboards | Prototype built | Admin, treasurer, and member dashboards use sample figures. |
| 1.5 Member operations UI | Prototype built | Member, committee, and chada screens exist; changes are local to the browser. |
| 1.6 Charity, accounting, notices UI | Prototype built | Management screens exist; records are sample data. |
| 2.1 Database migrations | Complete on SQLite | Business tables, keys, indexes, and soft deletes migrated; MySQL has not been verified. |
| 2.2 Authentication and permissions | Complete on SQLite | Sanctum sessions, Spatie roles, auth endpoints, rate limits, CSRF, and route guards are in place. Initial admin credentials must be supplied locally. |
| 2.3 Member and committee APIs | Partial | Self-registration creates a pending member; approvals, full profiles, and committee assignments remain. |
| 2.4 Chada and payment APIs | Not started | Due generation, collections, receipts, and ledger entries. |
| 2.5 Projects and donation APIs | Not started | Campaigns, donations, and help requests. |
| 2.6 Accounting APIs | Not started | Ledger, adjustments, reports, and audit rules. |
| 2.7 Notices, jobs, and media APIs | Not started | Publishing and protected uploads. |
| 3.1 Frontend API integration | Partial | Auth screens are connected; business data and actions still use samples. |
| 3.2 QA and permissions audit | Not started | End-to-end, financial, authorization, and responsive checks. |
| 3.3 Deployment preparation | Not started | Production configuration, workers, scheduler, backups, and release checks. |

## Latest verification

- `php artisan migrate:status`: all committed migrations ran on the local SQLite database.
- `php artisan test`: 9 tests passed, 54 assertions, including registration, login, status checks, permissions, logout, and password reset.
- `npm run build`: passed.
- Local HTTP check: Sanctum CSRF cookie returned 204; login without the CSRF token returned 419; login with the token reached validation and returned 422 for invalid credentials.
- `composer audit`: no security vulnerability advisories after refreshing the Composer lockfile within existing package constraints.
- The local `.env`, SQLite database, `vendor`, and `node_modules` are ignored by Git; a fresh clone still needs the [README setup](../README.md).

## Next milestone: Phase 2.3

1. Add member approval and rejection endpoints with a unique member code on approval.
2. Add member list, detail, and profile update endpoints with permissions and validation.
3. Add committee term and designation endpoints with access policies.
4. Replace member management sample actions with live API calls and test full pending-to-active login.

The UI still displays sample receipts, financial totals, and management actions. Treat them as demonstration content until the corresponding backend flows and tests are complete. Password recovery is email-only in this phase; members registering without email need an administrator-assisted reset until an SMS or verified-email update flow exists.
