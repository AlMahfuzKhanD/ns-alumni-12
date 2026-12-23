# Project progress

Last reviewed: 2026-12-23 (Asia/Dhaka)

## Current position

The frontend screens for Phases 1.0–1.6 exist as a navigable Vue prototype. Phases 2.1–2.7, 3.1, and 3.2 are coded and pass automated checks on local SQLite. Authentication, member and committee management, monthly chada, charity workflows, and the central accounting ledger and reports use the backend. Management screens, dashboards, homepage highlights, committee listings, contact messages, notices, and project media now use live APIs. Editorial About content and the developer UI showcase remain static. The owner has not manually accepted any phase.

The target discussed for coding the remaining phases is Friday, 2026-12-25. This is a target, not a verified delivery forecast. After coding, the owner will manually test phases one by one; issues found will be fixed before the owner declares each phase complete.

Status rule: **coded** means implementation and automated checks are ready for manual review. Only the owner marks a phase **complete** after manual testing and any fixes.

## Phase tracker

| Phase | Status | Evidence or remaining work |
| --- | --- | --- |
| 1.0 Environment and foundation | UI coded; manual test pending | Laravel, Vue, Vite, Tailwind, Pinia, and router are configured; local setup works. |
| 1.1 UI components and layouts | UI coded; manual test pending | Shared components and public/admin/auth layouts exist. |
| 1.2 Public website | Coded; manual test pending | Home, committee, projects, notices, contact, and support forms use live APIs; About content is editorial text. |
| 1.3 Authentication screens | Coded; manual test pending | Forms use real auth endpoints; phone-only accounts cannot use email password recovery. |
| 1.4 Dashboards | Coded; manual test pending | Admin, treasurer, and member dashboards use live summaries and records. |
| 1.5 Member operations UI | Coded; manual test pending | Member directory, approvals, committee, and chada screens use live APIs. |
| 1.6 Charity, accounting, notices UI | Coded; manual test pending | Project, donation, accounting, notice, and job screens use live APIs. |
| 2.1 Database migrations | Coded; manual test pending | Business tables, keys, indexes, and soft deletes migrated on SQLite; MySQL has not been verified. |
| 2.2 Authentication and permissions | Coded; manual test pending | Sanctum sessions, Spatie roles, auth endpoints, rate limits, CSRF, and route guards are in place. Initial admin credentials must be supplied locally. |
| 2.3 Member and committee APIs | Coded; manual test pending | Approval/rejection, unique codes, directory and profile updates, committee terms and assignments, access checks, audit records, and live management screens are implemented. |
| 2.4 Chada and payment APIs | Coded; manual test pending | Yearly rate settings, idempotent due generation command and scheduler, partial/full collection, linked income ledger entries, private proof, printable receipts, and live chada screen. |
| 2.5 Projects, donations, help requests | Coded; manual test pending | Project submission/approval/completion, pending donation verification, linked income and expense entries, private payment proofs, help-request review, and connected management/public screens. |
| 2.6 Accounting APIs | Coded; manual test pending | General income/expense entries, categories, posted-ledger summaries, report breakdowns and CSV, controlled adjustments/refunds, private proofs, and audit views. |
| 2.7 Notices, jobs, and media APIs | Coded; manual test pending | Draft/review/publish, schedule/expiry/archive, visibility, job/event fields, media upload and guarded access, live notice/job screens. |
| 3.1 Frontend API integration | Coded; manual test pending | Live dashboards, homepage/committee feeds, contact inbox, media controls, and a cross-module API journey. |
| 3.2 QA and permissions audit | Coded; manual test pending | 40 tests/450 assertions; cents, refunds, role matrix, fresh migration, and 320–768 px browser checks. |
| 3.3 Deployment preparation | Not started | Production configuration, workers, scheduler, backups, and release checks. |

## Latest verification

- Phase 3.2: `php artisan test` passed 40 tests and 450 assertions. Added role-matrix, small-payment reconciliation, and refund propagation checks. `npm run build`, Pint, and `git diff --check` passed. Fresh SQLite migration and role seeding passed. A mobile notice-filter overflow was fixed; browser checks at 320, 390, and 768 px found no remaining page-level overflow. Details: [PHASE_3_2_QA.md](PHASE_3_2_QA.md).

- Phase 3.1: `php artisan test` passed 37 tests and 371 assertions, including registration → approval → Treasurer chada collection → member receipt → approved project → donation verification → updated dashboards. `npm run build`, Pint, and `git diff --check` passed. The contact-message migration ran on local SQLite. Removed stray output from the users migration.

- Phase 2.7: the notice/media migration ran on local SQLite; `php artisan test` passed 35 tests and 334 assertions; `npm run build`, Pint, and `git diff --check` passed. Tests cover draft permissions, scheduled and expired visibility, member and committee audiences, banners, attachments, medical documents, member documents, profile images, and upload MIME limits.

- `php artisan migrate:status`: all migrations, including Phase 2.6 accounting review fields, ran on local SQLite. `php artisan db:seed` refreshed local role permissions.
- `php artisan test`: 28 tests passed, 279 assertions. Coverage includes manual income and expense, report sums, private proofs, pending/approved/rejected corrections, chada refunds, project corrections, and prior phase workflows.
- `npm run build`: passed.
- `php artisan schedule:list`: monthly chada command is scheduled for day 1 at 00:05. `vendor/bin/pint --test` and `git diff --check`: passed.
- Local HTTP check: Sanctum CSRF cookie returned 204; login without the CSRF token returned 419; login with the token reached validation and returned 422 for invalid credentials.
- `composer audit`: no security vulnerability advisories after refreshing the Composer lockfile within existing package constraints.
- The local `.env`, SQLite database, `vendor`, and `node_modules` are ignored by Git; a fresh clone still needs the [README setup](../README.md).

## Phase 2.3 handoff for owner testing

1. Register a new account, confirm it cannot log in while pending, then approve it and log in with its new `NS12-XXXX` code.
2. Reject another application and confirm it cannot log in. Check that the reason is recorded for reviewers.
3. Filter the directory, edit a member, suspend and reactivate an approved member, and export CSV.
4. Create a committee term, assign and remove members, archive the term, and check that committee access follows current assignments. Granting Treasurer requires a Super Admin.

## Phase 2.4 handoff for owner testing

1. Sign in as a Treasurer or Super Admin, set the yearly monthly rate, generate dues for a month, and generate again to confirm there are no duplicates.
2. Collect part of a due, then the remainder using different methods. Confirm the remaining balance, status, totals, and separate receipt numbers update correctly.
3. Print or save each receipt as PDF; upload a proof and verify that only the member and authorized staff can download it.
4. Confirm a regular member sees only their own dues and payments; an Admin can view all but cannot collect. Check a payment appears as an income entry in `financial_transactions`.

## Phase 2.5 handoff for owner testing

1. Create a campaign draft, submit it, approve it, and confirm it only appears publicly after approval. Edit, complete, and archive campaigns as appropriate.
2. Submit a donation from the public project page. Confirm it stays pending and does not change totals until staff verify it. Reject a second donation and confirm it never enters the ledger.
3. Verify a donation, check the project total and matching income entry, then record an expense within available verified funds and check the matching expense entry. Try an over-budget expense.
4. Submit a help request, review and approve it, and confirm that approval alone does not disburse money. Check that private donation and expense proofs require staff or donor access.

## Phase 2.6 handoff for owner testing

1. Create income and expense categories, enter general transactions, attach a private proof, and check the ledger and report totals.
2. Submit an adjustment or refund as Treasurer. Confirm it is pending and excluded from totals; approve or reject it as Admin and check the resulting balance and audit history.
3. Refund part of a chada payment and verify the due reopens. Correct a project donation or expense and compare the project summary with the project ledger report.
4. Filter reports by date, category, project, and method; export CSV and print/save the statement as PDF. Confirm ordinary members cannot open accounting or proofs.

## Phase 2.7 handoff for owner testing

1. Create a notice as a Committee Member. Confirm it remains a draft, then have an Admin publish it now or schedule a future time. Confirm public, member, and committee visibility separately.
2. Create a job circular with company, deadline, location, and external apply link; create an event with its date. Check both appear only for their intended audience.
3. Upload a banner and an attachment to a draft. Confirm neither opens publicly before publication, both open after public publication, and both stop opening after expiry or archive.
4. Upload a member document and project medical document. Confirm the owner or authorized staff can open the member document, only authorized staff can open the medical document, and no direct public URL exposes either. Check wrong file types and oversize uploads are rejected.

## Phase 3.1 handoff for owner testing

1. Register, have an Admin approve the account, then sign in as the member. Confirm the member dashboard shows their actual member code, dues, receipts, donations, and current project spotlight.
2. As Treasurer, set a chada rate and generate dues, record a payment, then open and print the member receipt. The member dashboard should update after refresh. Payment collection is staff recorded; the site does not process online chada payments.
3. Submit a donation to an approved public project. Verify it as authorized staff and confirm project totals, homepage highlights, and the donor dashboard update.
4. Publish a notice and assign committee members; check the public homepage, notice page, and committee page. Upload project gallery, beneficiary, profile, and protected member/project documents; check public and protected access.
5. Send a contact message and verify it appears in the Admin dashboard inbox. Test the support request form separately.

## Phase 3.2 handoff for owner testing

1. Follow the [QA record](PHASE_3_2_QA.md) while testing sign-in, permissions, chada and donation corrections, protected files, and public visibility.
2. Check the notice filters and forms on a narrow phone, then scroll long tables and modal forms on your own devices.
3. Report issues by phase; coding status does not mean the owner has accepted a phase.

## Next coding milestone: Phase 3.3

Prepare production configuration, queue worker, scheduler, backup process, and release checks. Phase 3.2 remains awaiting the owner’s later manual test and acceptance.

## Continue on another PC

The coding milestones are committed locally on branch `home_pc` through Phase 3.2. This branch has **not been pushed to GitHub**: the attempted push was blocked by automatic approval review, which required explicit authorization to export the repository to the configured remote. A fresh GitHub clone cannot retrieve these milestones until that push is approved and succeeds.

1. After the branch is available on GitHub, clone this repository and check out `home_pc`. Read this file and [PHASE_EXECUTION_PLAN.md](PHASE_EXECUTION_PLAN.md) before starting work.
2. Follow the [README local setup](../README.md): install Composer and npm packages, create a local `.env` from `.env.example`, generate an app key, create the database, migrate, and seed roles. Supply your own initial Super Admin credentials in `.env` before seeding.
3. Run `php artisan test` and `npm run build` to verify the new machine. Start with Phase 3.3; keep the owner’s manual acceptance status separate from coding status.

Git carries source code, migrations, tests, and these docs. The ignored `.env`, local SQLite database, `vendor`, and `node_modules` do not move with a clone. If existing local records are needed on the new PC, transfer a database backup separately and securely; migrations create an empty schema, not those records.

Dashboards and homepage highlights use live data. About remains editorial content, and the developer UI showcase intentionally uses sample data. Chada and donation receipts and accounting statements use browser print/save as PDF. Help-request approval is a review decision, not a payout; any disbursement must be recorded as an expense. Approved accounting corrections retain original receipts and entries and add a separate signed ledger record. The optional chada late-fee setting is stored but not applied automatically until a policy is defined. Password recovery is email-only; members registering without email need an administrator-assisted reset until an SMS or verified-email update flow exists. Phase 2.3 does not send approval or rejection messages automatically.
