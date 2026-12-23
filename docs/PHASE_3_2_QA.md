# Phase 3.2 QA record

Date: 2026-12-23 (Asia/Dhaka)

Status: Coded and checked; owner manual acceptance pending.

## Automated checks

- `php artisan test`: 40 tests, 450 assertions, all passing on in-memory SQLite.
- `npm run build`: passed.
- `vendor/bin/pint --test` and `git diff --check`: passed.
- Fresh SQLite migration and role seeding passed in a disposable QA database.

## Financial and access audit

- Repeated ৳0.01 partial payments reconcile a ৳0.03 due exactly, create three posted ledger entries, and reject a fourth payment.
- Pending refunds stay out of balances. Approved chada and donation refunds update the posted report, Treasurer balance, Admin monthly collection, member paid/due/donation totals, and public donation summary consistently.
- Member, Committee Member, Advisor, Treasurer, Admin, and Super Admin were checked against dashboard, ledger, contact inbox, notice, chada collection, and notice creation routes. Committee roles were derived from live active assignments, matching the application middleware.
- Existing feature tests cover private payment and medical proofs, member document ownership, notice visibility, publishing permissions, project approval, donation verification, and expense budget limits.
- The Phase 3.1 cross-module test still covers registration → approval → chada collection → member receipt → approved project → donation verification.

## Responsive browser review

Used the local application in a disposable SQLite environment. Browser viewport checks covered 320 px and 768 px on public pages, registration, and the protected Admin dashboard, members, chada, projects, accounting, jobs, and notices screens. The public homepage and login screen were also visually inspected at mobile widths. Page-level document width stayed within the viewport after fixing the notice manager's filter row. At 390 px, the public pages also showed no page-level overflow. Wide data tables use their own scroll containers.

## Manual acceptance still needed

The owner will test phases one by one and report issues. Browser checks did not replace interaction review on every device or database verification on MySQL. The application records chada payments through authorized staff; it does not process online chada transactions.
