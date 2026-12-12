# Implementation Progress (Checkpoint)

Updated: 2026-12-06 (this session)

## Current state (verified)
- Scope respected: Laravel backend + React frontend only. No Flutter/mobile changes.
- PostgreSQL (spiceroute_test, Docker infra 127.0.0.1:5433 postgres:17-alpine) verified this session: migrations PASS; full suite PASS **97 tests, 654 assertions**.
- SQLite full suite PASS: **97 tests, 654 assertions**.
- Frontend lint: PASS (2 pre-existing warnings in `apps/frontend/src/pages/FinancePage.tsx`).
- Frontend build: PASS.
- Playwright smoke: **30/30 PASS** (rerun; first warmup attempt 21/30).

## Completed this session
1. **Sales Invoice cancel/void API integration (priority task)**
   - Added `POST /api/v1/sales-invoices/{sales_invoice}/cancel` (`SalesInvoiceController::cancel`, auth `sales.create`, reason required, audited).
   - Draft cancel: marks cancelled (no stock/accounting reversal).
   - Confirmed cancel: blocks if confirmed sales returns exist; blocks if confirmed payments exist (must reverse payments first); reverses stock via `sale_cancel_in` movement; reverses sale accounting via `AccountingPostingService::reverseSaleConfirmed()` (idempotent, reverses original posted lines including COGS/inventory); marks invoice cancelled (`balance=0, paid_amount=0, payment_status=unpaid, delivery_status=cancelled`); syncs commission (`CommissionService::syncForInvoice`) so cancelled invoice commission is reversed/zero.
   - Idempotent: duplicate cancel returns current cancelled invoice; no duplicate stock movement/accounting reversal/commission row.
   - Files changed: `apps/backend/app/Http/Controllers/Api/V1/SalesInvoiceController.php`, `apps/backend/app/Support/AccountingPostingService.php`, `apps/backend/routes/api.php`, `apps/backend/tests/Feature/SalesInvoiceCancelTest.php`.
   - Tests: `php artisan test --filter=SalesInvoiceCancelTest` PASS (3 tests, 30 assertions). Full SQLite PASS (97/654). Full PG PASS (97/654).

2. **PG verification blocker fix (previous step in same session)**
   - Fixed PG-only failure in `SupplierRefundController` (aggregate `sum()` + `lockForUpdate()` not supported on PG) by removing FOR UPDATE from aggregate; purchase return row lock preserves over-refund race protection.
   - File: `apps/backend/app/Http/Controllers/Api/V1/SupplierRefundController.php`.

## Remaining genuinely unfinished / blocked (approved scope)
- **BLOCKED (business decision):** BD-004 commission basis/formula not owner-approved. PRD does not specify basis. Current implementation uses documented narrow sub-decision (invoice net total after discount minus confirmed returns; fixed prorated by collected/net-sale ratio). Do not invent/change formula.
- No other approved in-scope Laravel/React PRD requirement identified as unfinished in this pass; matrix shows tracked in-scope rows DONE (3 mobile/tax/repackaging excluded by scope/decision).

## Unresolved business decision / blocker
- BD-004 exact commission basis/formula requires owner approval. Recorded in docs; implementation unchanged.

## Next task
- If owner provides BD-004 basis decision: adjust implementation/tests/docs minimally to match approved basis. Otherwise no unblocked approved in-scope tasks remain; only release hardening/verification on request.

## Resume instruction
- Read this file + `docs/FINAL-RELEASE-REPORT.md` + `docs/OWNER-DECISIONS.md`. Do not repeat completed work. If changing code, rerun relevant SQLite/PG tests and update this checkpoint.
## 2026-12-07 custom product request checkpoint

### Completed in this session
- Implemented PRD §12.11 / §24.5 desktop/web custom product request workflow (mobile creation out of scope; admin/API workflow implemented).
- Backend: migration pps/backend/database/migrations/2026_12_07_100500_create_custom_product_requests_table.php (creates custom_product_requests + custom_product_request_items; second same-timestamp items migration is intentional no-op). Models CustomProductRequest.php, CustomProductRequestItem.php. Controller CustomProductRequestController.php (list/show/store/update/review/convert-to-order). Routes in pps/backend/routes/api.php.
- Frontend: pps/frontend/src/pages/CustomProductRequestsPage.tsx, router/nav updated.
- Tests: pps/backend/tests/Feature/CustomProductRequestTest.php => 2 passed, 13 assertions.

### Verification
- Frontend lint PASS (2 pre-existing FinancePage warnings). Frontend build PASS. Full suite/PG/Playwright not rerun this session.

### Remaining unblocked (mission)
1. Employee advance module (PRD §14.11). 2. Real-time notifications (§17). 3. Configurable reorder levels. 4. Complete PRD reporting. 5. Automatic trip reconciliation. 6. Urdu/localization readiness (§21.7). 7. Production NFR hardening evidence. 8. Harden public registration/demo endpoints.

### Blocker
- BD-004 commission basis/formula still NOT owner-approved.

### Exact next task
- Start Employee advance module (PRD §14.11): inspect PRD + existing employee/finance models/controllers/pages; implement PRD-compliant advance issuance/balance/repayment-or-adjustment workflow only where PRD specifies; add migration/model/API/UI/tests; document any ambiguous accounting mapping as BLOCKED.


## 2026-12-07 employee advance checkpoint

### Completed this session
- Implemented PRD §14.11 employee advances desktop/web workflow (issue, recover, cancel, outstanding visibility, traceable recovery, report + CSV export).
- Backend:
  - Migration: `apps/backend/database/migrations/2026_12_07_101256_create_employee_advances_tables.php` (`employee_advances`, `employee_advance_deductions`).
  - Models: `apps/backend/app/Models/EmployeeAdvance.php`, `apps/backend/app/Models/EmployeeAdvanceDeduction.php`; `Employee` now has `advances()`.
  - Controller: `apps/backend/app/Http/Controllers/Api/V1/EmployeeAdvanceController.php` (index/show/store/recoveries/cancel/summary).
  - Routes: `/api/v1/employee-advances*`, `GET /api/v1/reports/employee-advances`; export type `employee-advances`.
  - Authorization `employees.manage`; validation (amount > 0, no over-recovery, cash/bank exclusivity); audit logs create/recovery/cancel; row locking for recovery/cancel.
  - Accounting: journal posting intentionally NOT automated — no approved employee-advance receivable account mapping exists in the chart of accounts. Tracked as an independent subledger per PRD §20.3. This mapping remains BLOCKED for owner decision; no accounting rule invented.
- Frontend:
  - `apps/frontend/src/pages/EmployeeAdvancesPage.tsx` (issue form, employee/date/status filters, outstanding summary, recovery entry with type, cancellation with reason, recovery history).
  - Router/nav: `apps/frontend/src/app/router.tsx`, `apps/frontend/src/components/layout/AppShell.tsx`.
  - Reports: `apps/frontend/src/pages/ReportsPage.tsx` adds "Employee advances" report with CSV export.
- Tests: `apps/backend/tests/Feature/EmployeeAdvanceTest.php` => 3 passed, 34 assertions (targeted run).
  - Covers receivable creation, partial/full recovery, over-recovery rejection, cancel guard, authorization, summary totals, report filters + export type wiring.

### Verification
- Targeted backend test PASS: 3 tests / 34 assertions.
- Frontend lint PASS (only 2 pre-existing FinancePage warnings); frontend build PASS (10.68s).
- Full SQLite/PG suites and Playwright not rerun yet for this module (will run before release).

### Remaining unblocked (mission)
1. Real-time notifications (PRD §17). 2. Configurable reorder levels. 3. Complete PRD reporting audit (beyond employee advances). 4. Automatic trip reconciliation. 5. Urdu/localization readiness (§21.7). 6. Production NFR hardening evidence. 7. Harden public registration/demo endpoints.

### Exact next task
- Real-time notifications (PRD §17): inspect original notification requirements + existing NotificationController/NotificationsPage polling; implement required real-time behavior using existing infrastructure (no paid external services), recipient authorization, read/unread, reconnection, dedupe, React UI, tests.


## 2026-12-07 notifications + reorder-level checkpoint

### Completed this session
- Implemented PRD §17 notifications/alerts inbox over live data, permission-filtered per recipient, with stable keys, per-user read/unread state, auto-refresh and manual refresh.
- Backend:
  - Migration: `apps/backend/database/migrations/2026_12_07_173207_create_notification_states_table.php` (`notification_states`, unique user+key).
  - Model: `apps/backend/app/Models/NotificationState.php`.
  - Service: `apps/backend/app/Support/NotificationService.php` builds alerts for: low/out-of-stock (configurable reorder level), near-expiry/expired batches, recorded inventory discrepancies, new custom order requests, unresolved failed mobile sync, returned-but-unsettled trips, pending payment verification, commission ready, outstanding customer balances, credit-limit breaches.
  - Controller: `apps/backend/app/Http/Controllers/Api/V1/NotificationController.php` (`index`, `markRead`, `markAllRead`), replacing the old ad-hoc polling implementation.
  - Routes: `GET /api/v1/notifications`, `POST /api/v1/notifications/read`, `POST /api/v1/notifications/read-all` (auth:sanctum).
  - Alert dedupe by stable key; read state keyed by stable key so value changes do not re-open alerts; read state isolated per user.
- Frontend:
  - `apps/frontend/src/pages/NotificationsPage.tsx` rewritten: permission-filtered feed, All/Unread filters, unread badge count, mark-one/mark-all read, 20s auto-refresh + manual refresh + focus refresh, timestamps.
- Tests: `apps/backend/tests/Feature/NotificationTest.php` => 2 passed, 35 assertions.
  - Covers permission filtering, low-stock alert generation, outstanding/credit-breach alerts, stable-key dedupe, guest rejection, mark-read unknown-key handling, unread counts/filter, mark-all, and per-user read isolation.

### Configurable reorder levels (also completed)
- Migration `2026_12_07_172919_add_reorder_level_to_product_variants_table.php`; `ProductVariant` fillable/cast; `ProductController` nested-variant/store/update persistence; `GET /api/v1/inventory/low-stock`; `InventoryPage` low-stock card; `ProductsPage` variant create/edit/detail reorder level.
- Test `ReorderLevelTest.php`: 2 passed, 21 assertions.

### Verification
- Targeted backend tests PASS: NotificationTest 2/35, ReorderLevelTest 2/21, EmployeeAdvanceTest 3/34, CustomProductRequestTest 2/13.
- Frontend lint PASS (only 2 pre-existing FinancePage warnings); frontend build PASS (10.55s).
- Full SQLite/PG suites and Playwright still pending before final audit.

### Remaining unblocked (mission)
1. Complete PRD reporting audit (filters/drilldowns/print/export beyond current CSV).
2. Automatic trip reconciliation (beyond current manual settlement workflow).
3. Urdu/localization + RTL readiness (§21.7).
4. Production NFR hardening evidence.
5. Harden public registration/demo endpoints.
6. Full-suite SQLite + PostgreSQL + lint/build + Playwright rerun, then recompute the final PRD audit honestly.

### Exact next task
- PRD reporting audit: enumerate every §16 report/feature requirement and mark DONE/PARTIALLY DONE/MISSING/BLOCKED, then implement the highest-value missing desktop reporting features (filters, drilldown, print, export) without inventing financial rules.

## 2026-12-07 PRD �16 reporting-depth checkpoint

### Completed in this session
- Implemented PRD �16 desktop/web reporting upgrade on top of existing report endpoints (no invented financial/accounting rules; all figures remain ledger-derived).
- Backend (pps/backend/app/Http/Controllers/Api/V1/ReportController.php, pps/backend/routes/api.php, pps/backend/app/Models/StockLocation.php):
  - Added/expanded reports: sales (date/customer/salesman/trip/warehouse filters; discount_total; credit_sales_total), sales-breakdown (product/category/variant/customer/distributor/salesman/trip/warehouse/day/week/month; rejects unknown dimension), discounts, credit-sales, inventory-by-vehicle, damaged-stock, inventory-expiry, inventory-discrepancies, commissions, 	rip-profitability, expenses (approved/paid summary grouped by category/month, date/category/status filters), ilter-options.
  - Added CSV exports for new report types including expenses; sales export is request-filtered.
  - Fixed ambiguous status SQL when sales filters join trips by fully qualifying sales_invoices.* filter columns.
  - Trip profitability includes vehicle/salesmen names and supports date/trip/vehicle/salesman filters.
  - Employee report now returns real commission earned/paid/pending and sales rank (replaced outdated hardcoded pending_bd004 status field).
  - Stock location/vehicle reporting uses real stock_locations.type (ehicle/damaged) balances.
- Frontend (pps/frontend/src/pages/ReportsPage.tsx):
  - Added report entries for sales breakdown, discounts, credit sales, stock by vehicle, damaged stock, expiry, discrepancies, commissions, trip profitability, expenses.
  - Added filter-options-driven selects (customer/salesman/employee/warehouse/trip/vehicle/product/category), date filters, dimension/group/status selectors, query-string propagation, and filter-aware CSV export.
- Tests (pps/backend/tests/Feature/ReportingUpgradeTest.php): 9 passed, 175 assertions (SQLite). PostgreSQL spiceroute_test (Docker infra-postgres-1, 127.0.0.1:5433): 9 passed, 175 assertions.

### Files/migrations
- Changed: pps/backend/app/Http/Controllers/Api/V1/ReportController.php, pps/backend/routes/api.php, pps/backend/app/Models/StockLocation.php, pps/backend/tests/Feature/ReportingUpgradeTest.php, pps/frontend/src/pages/ReportsPage.tsx, docs/PRD-TRACEABILITY-MATRIX.md, docs/IMPLEMENTATION-PROGRESS.md.
- Migrations: none.

### Verification
- php artisan test --compact tests/Feature/ReportingUpgradeTest.php PASS (SQLite, 9/175).
- Same targeted test PASS on PostgreSQL spiceroute_test with DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 DB_DATABASE=spiceroute_test DB_USERNAME=spiceroute_user DB_PASSWORD=spiceroute_db_secret (9/175).
- Frontend lint PASS (2 pre-existing pps/frontend/src/pages/FinancePage.tsx warnings only).
- Frontend build PASS.
- Full SQLite suite, full PG suite, and Playwright not rerun after this reporting change.

### Remaining / blocked / not done (reporting �16)
- R-059: no dedicated sales-return report/export view (returns exist operationally and in profitability totals).
- R-060: no dedicated stock-movement-history report endpoint/UI; no dedicated stock-by-warehouse/variant grouped report screen (valuation rows contain data); low-stock is operational/alert surface, not a report export.
- R-061: salary payments, daily wage payments, employee deductions missing because there is no payroll module/data model; BLOCKED against inventing payroll rules.
- R-062: no dedicated stock-loading/stock-return/settlement-history report exports; automatic trip reconciliation still pending.
- R-063: no separate cashbook/bankbook book-format reports; no commission-liability/employee-payables statements beyond existing commission/advance reports.
- R-064: CSV only (no Excel/PDF export); filters/drilldown not exhaustive for every PRD combination; no dedicated printable report layouts.
- BD-004 commission basis/formula remains NOT owner-approved (report uses existing commission records only).

### Exact next task
- Implement automatic trip reconciliation (PRD �15): compare loaded/sold/returned/expenses/cash/credit expected-vs-actual using existing trip/loading/return/expense/payment/settlement data; surface discrepancies and reconciliation status without inventing new accounting rules; add tests and docs.

## 2026-12-07 automatic trip reconciliation checkpoint (PRD �15)

### Completed in this session
- Implemented automatic trip reconciliation/settlement calculation from actual source transactions (no invented accounting/shortage policy).
- Backend:
  - pps/backend/app/Http/Controllers/Api/V1/TripSettlementController.php: added GET /api/v1/trips/{trip}/reconciliation and computed reconciliation payload from approved loading sheets, return verifications, confirmed trip sales invoices/payments, trip expenses, and commission records. settle now stores a computed snapshot (cash collected = confirmed invoice paid_amount, credit = balance, expenses = trip expenses sum, variance = stock difference). pprove blocks when reconciliation has unresolved issues (no verification rows, draft verification rows, or stock difference != 0) and refreshes computed totals at approval.
  - pps/backend/app/Http/Controllers/Api/V1/TripReturnVerificationController.php: summary payload now includes computed financial/profitability fields (total sales, cash collected, credit/outstanding, COGS, gross profit, trip contribution, commission payable).
  - pps/backend/routes/api.php: added reconciliation route.
- Frontend:
  - pps/frontend/src/pages/DistributionPage.tsx: settlement card now shows auto-calculated financial totals and reconciliation issues; save settlement posts snapshot (no manual cash/variance entry). Uses new reconciliation endpoint.
- Tests:
  - pps/backend/tests/Feature/TripReconciliationTest.php (new): 2 passed, 36 assertions (computed reconciliation values, settle snapshot ignores manual overrides, approval blocked on unresolved discrepancy).
  - Updated pps/backend/tests/Feature/PhaseFourDistributionTest.php to follow PRD reconciliation flow (verify returns before approval). Test passes (1/16).

### Verification
- TripReconciliationTest PASS on SQLite (2/36) and PostgreSQL spiceroute_test (2/36).
- PhaseFourDistributionTest PASS on SQLite (1/16).
- Frontend lint PASS (2 pre-existing FinancePage warnings only). Frontend build PASS.

### Remaining / blockers
- "Authorized resolution" mechanism for stock discrepancies is not defined by PRD/owner; system preserves/blocks unresolved discrepancies (no silent balancing) but has no dedicated discrepancy-resolution workflow.
- Automatic trip reconciliation is implemented for calculation + approval gating; printable settlement report layout/PDF and any further discrepancy-resolution UX remain follow-up if required.
- Still pending mission items: Urdu/localization + RTL readiness (�21.7), production NFR hardening evidence, harden public registration/demo endpoints, then full SQLite/PG suites + Playwright + final PRD audit/docs.

### Exact next task
- Harden public registration/demo endpoints (inspect auth/register/demo routes/controllers/guards/rate limits; disable or restrict per environment without breaking intended local demo flow), add tests, then proceed to �21.7 localization readiness.


## 2026-12-07 Task 1 security hardening + Task 2 localization/RTL readiness checkpoint

### Completed in this session (do not redo)
- Task 1 (registration + demo/diagnostic endpoints hardened):
  - `apps/backend/config/auth.php`: `registration_enabled` default changed to `(bool) env('ALLOW_REGISTRATION', false)` (secure-by-default; config-cached safe because controller reads config()).
  - `apps/backend/config/app.php`: added `demo_endpoints_enabled` default `(bool) env('DEMO_ENDPOINTS_ENABLED', false)`.
  - `apps/backend/app/Providers/AppServiceProvider.php`: added dedicated `register` rate limiter (5/min by email+IP, same pattern as login/tokens).
  - `apps/backend/app/Http/Middleware/EnsureDemoEndpointsEnabled.php` (new): returns 404 when demo endpoints are not explicitly enabled.
  - `apps/backend/bootstrap/app.php`: aliased middleware as `demo.enabled`.
  - `apps/backend/routes/api.php`: `POST /api/v1/auth/register` now throttled (`throttle:register`); demo endpoints (`/api/v1/tasks`, `/api/v1/queue-test`, `/api/v1/admin-check`) moved behind `demo.enabled`; `queue-test` additionally requires `can:settings.manage`; `admin-check` retains `can:users.view`.
  - `apps/backend/app/Http/Controllers/Api/V1/AuthController.php` unchanged (already enforced config gate); login/logout/me/token behavior unchanged.
  - Docs/env: `.env.example`, `apps/backend/.env.example` set `ALLOW_REGISTRATION=false` and `DEMO_ENDPOINTS_ENABLED=false` with explicit local/demo-only comments; `README.md` updated with secure defaults.
  - Tests updated: `tests/Feature/AuthTest.php` (disabled-by-default deterministic, explicit-enable works, rate limit same-bucket, production-config blocked, no user created on disabled path, login/logout/me unaffected), `tests/Feature/QueueTest.php` (demo disabled by default 404, queue-test requires authz when enabled, authorized dispatch works, tasks/admin-check blocked by default and work when explicitly enabled), `tests/Feature/AuthorizationTest.php` (explicitly enables demo endpoint probe so authorization intent remains tested under secure default).
- Task 2 (PRD §21.7 localization/RTL readiness - scoped, evidence-based):
  - PRD §21.7 states Urdu localization "may be considered in a later release"; initial-release requirements are PKR, Asia/Karachi, appropriate date/number formatting, configurable business info, Pakistani phone formats. Existing app already used PKR/Asia/Karachi in many places.
  - Implemented real localization/RTL readiness infrastructure (no business-logic changes): `apps/frontend/src/features/i18n/I18nContext.tsx` + `translations.ts` (en/ur dictionaries for app shell/auth/common labels), locale persisted in `localStorage` (`spiceroute.locale`), document `lang`/`dir` set (`en`/`ltr`, `ur`/`rtl`), Intl formatting helpers for date/number/currency using `en-PK`/`ur-PK` and Asia/Karachi.
  - `apps/frontend/index.html`: pre-paint locale/dir restore script; Noto Naskh Arabic + Inter fonts loaded for Urdu UI readability.
  - `apps/frontend/src/index.css`: Urdu font variable/family on `[dir=rtl]`; RTL direction base rule; numeric/email/tel/mono fields kept LTR-readable in RTL.
  - `apps/frontend/src/App.tsx`: wrapped app in `I18nProvider`.
  - `apps/frontend/src/components/layout/AppShell.tsx`: translated nav/page titles/shell labels; language toggle (English/اردو); direction-aware sidebar/drawer placement (`ltr/rtl` classes), collapse/expand icon flip, logical padding (`ps-*`), RTL-safe active indicator.
  - `apps/frontend/src/components/layout/AuthLayout.tsx`: language toggle on auth screen; localized hero/pillar text for Urdu mode; direction-aware spacing.
  - `apps/frontend/src/pages/LoginPage.tsx`: localized labels/validation messages/button text; RTL arrow flip.
  - Not claimed as full Urdu translation of every business screen (PRD defers Urdu localization). Shell/auth/common navigation + RTL/LTR switching/persistence/formatting foundation are implemented and verified.

### Files/migrations
- Changed: `apps/backend/config/auth.php`, `apps/backend/config/app.php`, `apps/backend/app/Providers/AppServiceProvider.php`, `apps/backend/bootstrap/app.php`, `apps/backend/routes/api.php`, `apps/backend/tests/Feature/AuthTest.php`, `apps/backend/tests/Feature/QueueTest.php`, `apps/backend/tests/Feature/AuthorizationTest.php`, `.env.example`, `apps/backend/.env.example`, `README.md`, `apps/frontend/index.html`, `apps/frontend/src/index.css`, `apps/frontend/src/App.tsx`, `apps/frontend/src/components/layout/AppShell.tsx`, `apps/frontend/src/components/layout/AuthLayout.tsx`, `apps/frontend/src/pages/LoginPage.tsx`, `apps/frontend/src/test/LoginForm.test.tsx`, `apps/frontend/src/test/ProtectedRoute.test.tsx`, docs.
- Added: `apps/backend/app/Http/Middleware/EnsureDemoEndpointsEnabled.php`, `apps/frontend/src/features/i18n/I18nContext.tsx`, `apps/frontend/src/features/i18n/translations.ts`, `apps/frontend/src/test/I18nContext.test.tsx`.
- Migrations: none.

### Verification (exact)
- Targeted backend (SQLite): `php artisan test --compact tests/Feature/AuthTest.php tests/Feature/QueueTest.php` => PASS (18 tests, 61 assertions).
- Targeted backend (PostgreSQL `spiceroute_test`, Docker infra-postgres-1 127.0.0.1:5433, env-overridden): same command => PASS (18 tests, 61 assertions).
- Full backend SQLite: `php artisan test --compact` => PASS (124 tests, 992 assertions).
- Full backend PostgreSQL `spiceroute_test` (env-overridden, no real DB touched): `php artisan test --compact` => PASS (124 tests, 992 assertions).
- Frontend lint: `npm run -s lint` => PASS with warnings only (2 pre-existing `FinancePage.tsx` warnings + 1 new fast-refresh-only warning in `src/features/i18n/I18nContext.tsx`; no lint errors).
- Frontend build: `npm run -s build` => PASS.
- Frontend unit tests: `npx vitest run src/test` => PASS (6 files, 21 tests). Includes new i18n locale/RTL/persistence/formatting tests and updated LoginForm RTL switch test.
- Playwright/E2E: NOT executed in this session (app stack not started; Playwright config targets local running app). No visual browser claim made.

### Remaining / blocked / not done
- PRD §21.7 Urdu localization is marked by PRD as "may be considered in a later release" - full Urdu translation of every business screen is NOT claimed; RTL/language infrastructure + shell/auth localization implemented.
- BD-004 commission basis/formula remains NOT owner-approved.
- Employee-advance GL posting/account mapping not defined/approved (no auto posting).
- Authorized discrepancy-resolution workflow for trip reconciliation not defined by PRD/owner.
- Mobile/Flutter remains outside approved desktop scope (NOT REQUIRED).
- Production NFR hardening evidence (load/perf/penetration/real TLS deployment) not fully evidenced in this local session.
- Playwright/E2E browser smoke not rerun this session.

### Exact next task
- If owner wants full Urdu rollout beyond PRD-deferred scope, translate remaining in-scope business screens using the new i18n keys and add Playwright visual RTL assertions. Otherwise proceed to final release audit/docs review with the above evidence and explicit blockers.


## 2026-12-08 report-gap closure pass (R-059/R-060/R-062)

### Completed
- Added read-only report endpoints (no business-rule changes): `GET /api/v1/reports/sales-returns`, `GET /api/v1/reports/stock-movements`, `GET /api/v1/reports/settlement-history` + CSV export support (`/reports/{type}/export`) in `apps/backend/app/Http/Controllers/Api/V1/ReportController.php` and routes in `apps/backend/routes/api.php`.
- Frontend: added Sales returns, Stock movements, Settlement history entries/filters to `apps/frontend/src/pages/ReportsPage.tsx` (uses existing generic report/export wiring).
- Test: `apps/backend/tests/Feature/ReportGapsTest.php` (new) PASS.

### Verification
- `php artisan test --compact tests/Feature/ReportGapsTest.php` PASS (SQLite, 1 test, 12 assertions).
- Same on PostgreSQL `spiceroute_test` (env-overridden, 127.0.0.1:5433) PASS (1 test, 12 assertions).
- `php artisan test --compact tests/Feature/ReportingUpgradeTest.php` PASS (SQLite, 9 tests, 175 assertions).
- Frontend lint PASS (warnings only: 2 pre-existing FinancePage + 1 fast-refresh-only I18nContext). Frontend build PASS.

### Remaining
- R-059: sales-returns report endpoint/export/UI added; still no dedicated printable/PDF layout.
- R-060: stock-movement history endpoint/export/UI added; still no dedicated stock-by-warehouse/variant grouped screen (valuation exists).
- R-062: settlement history endpoint/export/UI added; no dedicated loading/return-detail printable report.
- R-064: CSV only, no Excel/PDF. Blocked/PRD-deferred items unchanged (BD-004 basis, employee-advance GL posting, trip discrepancy authorized-resolution, full Urdu translation, mobile out of scope).


## 2026-12-08 final report-gap closure (low-stock/loading/return) + verification

### Completed (this pass)
- Added read-only report endpoints + CSV export + Reports UI entries: GET /api/v1/reports/low-stock (PRD low-stock report), GET /api/v1/reports/loading-report (loading sheet lines), GET /api/v1/reports/trip-returns (return verification lines).
- Files: pps/backend/app/Http/Controllers/Api/V1/ReportController.php, pps/backend/routes/api.php, pps/frontend/src/pages/ReportsPage.tsx, pps/backend/tests/Feature/ReportGapsTest.php.

### Verification (actual)
- php artisan test --compact tests/Feature/ReportGapsTest.php PASS (SQLite, 2 tests, 21 assertions).
- Same on PostgreSQL spiceroute_test (127.0.0.1:5433) PASS (2 tests, 21 assertions).
- php artisan test --compact tests/Feature/ReportingUpgradeTest.php PASS (SQLite, 9 tests, 175 assertions).
- Full backend suite PASS: SQLite **126 tests, 1013 assertions**. PostgreSQL spiceroute_test **126 tests, 1013 assertions**.
- Frontend lint PASS (warnings only: 2 pre-existing FinancePage hook-deps, 1 fast-refresh-only I18nContext). Build PASS. Vitest PASS (6 files, 21 tests).
- Playwright/E2E: not executed (app stack not started).

### Remaining (honest)
- Reports still missing Excel/PDF exports and dedicated printable report layouts (CSV+browser print only).
- No dedicated stock-by-warehouse/variant grouped report screen.
- BD-004 commission basis owner approval still pending.
- Employee-advance GL posting blocked (no approved COA mapping); salary/daily wage/deductions not modeled.
- Trip discrepancy authorized-resolution workflow undefined.
- Full Urdu translation for all business screens not complete (PRD deferred; readiness done).
- Mobile/Flutter out of scope.

## 2026-12-08 (export hardening + final verification)
- PostgreSQL full suite (spiceroute_test, 127.0.0.1:5433): PASS (127 tests, 1022 assertions). SQLite full suite: PASS (127 tests, 1022 assertions).
- Frontend lint PASS (3 pre-existing warnings). Frontend build PASS. Vitest PASS (6 files, 21 tests) with \e2e/**\ excluded from Vitest.
- Playwright NOT RUN (stack not started).
- CSV report exports now include UTF-8 BOM for Excel-friendly opening of Urdu/PK text (\ReportController::csv\). ReportGapsTest still PASS (2/24).
- Remaining safe work limited/blocked: server-side XLSX/PDF export needs package decision; payroll/salary-deduction rules not owner-approved; WhatsApp/email share phase-based; full Urdu translation deferred; trip discrepancy resolution/advance GL mapping/commission formula blocked.
- Next resume: if stack can be started, run Playwright smoke; otherwise only take a dependency-approved export package task (e.g. dompdf/simple-excel) or a clearly PRD-required rule-unambiguous gap. Do not repeat completed work.

## 2026-12-08 (final pass - reports print/share/export hardening)
- Added generic server-rendered report print/PDF layout endpoint: GET /api/v1/print/reports/{report} (PrintController::report) + 
esources/views/print/report.blade.php (title, filters, summary, rows, print/save-as-PDF). Supports report types mapped to existing ReportController methods.
- Frontend Reports page Print button now opens dedicated server-rendered print layout (with current filters/query string); statement reports still use dedicated statement print endpoints.
- Added 	ests/Feature/ReportPrintTest.php PASS (1 test, 4 assertions).
- CSV exports already hardened with UTF-8 BOM for Excel-friendly opening (no server-side XLSX package added).
- Added invoice share actions (desktop web, phase-based): WhatsApp (wa.me prefilled text) and Email (mailto) buttons on SalesInvoicesPage; no WhatsApp Business API/email service integration claimed.
- Fixed regressions introduced during edits: ReportsPage template-string/undefined filter variable TS errors fixed; lint/build pass after fixes.
- Verification (this pass): SQLite full PASS (127 tests, 1022 assertions). PostgreSQL spiceroute_test PASS (127 tests, 1022 assertions). Lint PASS (pre-existing warnings only). Build PASS. Vitest PASS (6 files, 21 tests). Playwright NOT RUN (stack not started).

### Remaining (honest)
- Real .xlsx server export not implemented (no spreadsheet package installed). CSV+BOM is Excel-compatible.
- Binary server-side PDF generation not implemented (no PDF package). Browser print/save-as-PDF + HTML print templates exist.
- Payroll/salary/daily-wage payment records/deductions: PRD defines basics but not full rules/accounting mapping/approval; implementing full payroll risks invention. BLOCKED/needs owner rules for full workflow.
- WhatsApp/email share is basic desktop link share only (phase-based) - no API/service integration.
- Playwright not run (stack not started).
- Urdu full-screen translation deferred by PRD.
- Blocked decisions unchanged: BD-004 commission formula, employee-advance GL mapping, trip discrepancy resolution workflow.

### Resume instruction
- If starting stack is possible, run Playwright smoke and record evidence. If owner approves a dependency, add maintained XLSX/PDF packages and wire server exports/templates; otherwise do not fake binary exports. For payroll, only implement fields/workflows explicitly defined by PRD after confirming rules. Do not repeat completed work.

## 2026-12-08 (Phase A Step 1 - partial, targeted)
### Implemented
- config/app.php: timezone now defaults to Asia/Karachi via APP_TIMEZONE env.
- AccountingPostingService: added optional entryDate to posting methods and postOnce() now uses source document date (invoice/payment/return/purchase/refund dates) instead of always 
ow().
- SalesInvoiceController: cancel now checks PaymentAllocation + pending/confirmed payments (not just confirmed direct payment) and blocks when paid_amount/allocations exist; cancel permission changed to sales.cancel; store accepts 	rip_id and persists 
otes.
- SalesInvoice model: added 
otes to fillable. Migration added: 2026_12_09_100430_add_notes_to_sales_invoices_table.php.
- PaymentController: store/verify now reject payments against non-confirmed invoices and block overpayment over invoice balance; allocation handled in transaction.
- SupplierPaymentController: store wrapped in transaction, validates purchase belongs to supplier/is confirmed, blocks overpayment, updates purchase paid_amount/balance/payment_status on confirmed payment.
- SalesReturnController: uses invoice cost_snapshot (fallback inventory average cost) instead of selling unit_price; damaged/expired returns are routed to a non-sellable/damaged/quarantine location (or require damaged_location_id) instead of being ignored.
- ReportController::dashboard: open_trips now excludes settled/cancelled (was completed/cancelled).
- CommissionController: enforces commissions.view / commissions.manage (was 
eports.view / settings.manage).

### Targeted tests run (PASS)
- 	ests/Feature/SalesInvoiceCancelTest.php, 	ests/Feature/PaymentAllocationTest.php, 	ests/Feature/ReportGapsTest.php => PASS (6 tests, 69 assertions).

### Step 1 remaining (not completed in this pass)
- SupplierRefund payables mismatch in SupplierController/ReportController/print statements (payablesData, supplierStatement, payablesDrilldown, payablesTotal) still needs careful reconciliation.
- LoadingSheetController / StockTransferController / TripReturnVerificationController unit_cost/average_cost fixes not applied.
- StockTransfer two-step receive/confirmation (destination available only on receipt) not implemented.
- DocumentSequence numbering not wired into document generation.
- llow_decimal enforcement on unit quantities not implemented.
- sales.discount permission enforcement not added (permission exists in catalog).
- Purchase confirmation/return/sales return/payment/supplier refund transaction wrapping needs audit (some already transactional).
- Full backend/frontend test suites NOT rerun after these Step 1 changes.

### Resume
- Continue Phase A Step 1 remaining items in order above; then rerun targeted tests + full SQLite/PG suites + frontend lint/build/vitest.

## 2026-12-08 (Phase A Step 1 - completed for scoped critical fixes)
### Completed in this pass
- Payables mismatch fixed (SupplierRefund confirmed cash received back => AP credited): SupplierController::withBalance, ReportController::payablesData/payablesTotal/supplierStatement now use opening + purchases - returns - payments + refunds and include refund totals; PrintController::supplierStatement already matched this formula (verified) and supplier statement print template already shows refunds/closing formula.
- StockTransferController: changed to two-step transfer. Store/dispatch records 	ransfer_out only and sets status in_transit (destination stock NOT available yet). New POST /api/v1/stock-transfers/{id}/receive records 	ransfer_in and sets 
eceived. Unit cost defaults to source location average cost when missing/zero (no zero-cost default corruption).
- LoadingSheetController: uses DocumentSequenceService; approval resolves unit cost from source inventory average cost when item unit_cost is missing/zero; movements use resolved cost.
- TripReturnVerificationController: return movements use vehicle-location average cost instead of hardcoded 0.
- InventoryService: central llow_decimal enforcement based on variant stock unit (stockUnit.allow_decimal); blocks fractional quantities for non-decimal units.
- SalesInvoiceController: enforces sales.discount when header/item discount > 0.
- SalesOrderController: enforces sales.discount when header/item discount > 0.
- DocumentSequenceService added (pp/Support/DocumentSequenceService.php) and wired into main document generators (sales order/invoice, payment, supplier payment, purchase, purchase return, sales return, quotation, expense, trip, stock adjustment/count, loading sheet, stock transfer, employee/advance/custom product request).
- SalesReturnController: damaged/expired returns auto-resolve/create a damaged/non-sellable location when none exists (prevents corrupting sellable stock; keeps flow usable).
- Frontend InventoryPage.tsx: transfer shows status + Receive action for in_transit transfers (matches two-step backend).
- Routes: added POST /api/v1/stock-transfers/{stock_transfer}/receive.

### DB/migration
- Existing migration from earlier Step 1 pass: 2026_12_09_100430_add_notes_to_sales_invoices_table.php (adds sales_invoices.notes). No new migration in this pass.

### Tests/checks
- Targeted PASS: SalesInvoiceCancelTest, PaymentAllocationTest, ReportGapsTest, SupplierRefundTest, PhaseTwoInventoryTest, PhaseThreeSalesTest, PhaseFourDistributionTest, TripReconciliationTest, TripSettlementPrintTest (after fixes).
- Full backend SQLite PASS: 128 tests, 1031 assertions.
- Frontend lint: PASS (3 pre-existing warnings only: FinancePage hook-deps x2, I18nContext fast-refresh-only).
- Frontend build: PASS.
- Frontend Vitest: PASS (6 files, 21 tests).

### Intentional test alignment
- PhaseTwoInventoryTest::test_transfer_symmetry_creates_out_and_in_movements updated to assert new required two-step transfer behavior (dispatch out, then receive in). This matches Step 1 requirement.

### Remaining Step 1 caveats / follow-ups (small)
- llow_decimal is enforced centrally at inventory movement time; request-level validation for non-inventory quantity inputs can be tightened further (safe now because movement/stock paths block).
- Full PostgreSQL suite on spiceroute_test not rerun in this pass (SQLite full suite was rerun). Run before release.
- Step 2 not started.

## 2026-12-09 (Phase A Step 2 - partial, in progress)
### Implemented (this pass)
- DB migrations (additive): `2026_12_09_104253_add_prd_step2_fields_to_trips_vehicles_employees.php` adds `trips.distance_km/fuel_liters/notes`, `vehicles.type/notes`; `2026_12_09_105120_create_customer_product_price_histories_table.php` preserves negotiated customer price history (append-only history rows).
- Models: `Trip` fillable/casts include distance/fuel/notes; `Vehicle` includes type/notes; added `CustomerProductPriceHistory`.
- Master data APIs: `EmployeeController@show/update`, `VehicleController@show/update` (type/notes/is_active), `TripController@update` (distance/fuel/destinations/notes/status; settled trips blocked from edit) + routes `GET/PATCH /employees/{employee}`, `GET/PATCH /vehicles/{vehicle}`, `PATCH /trips/{trip}`.
- Customer pricing history: `CustomerPriceController@store` now records `customer_product_price_histories` before/with current-price upsert and returns history via `GET /customers/{customer}/prices/history`; route added. Existing current-price unique (`customer_id+variant_id`) retained for compatibility/resolution; history is preserved append-only.
- Customer types: `CustomerTypeController` CRUD + routes (`/customer-types`) (customers.update guarded; delete blocked when in use). `CustomersPage` now selects/manages customer types and keeps edit flow.
- Trip expenses: `TripExpenseController` index/store/verify + routes (`/trip-expenses`, `/trip-expenses/{id}/verify`) for PRD trip-expense recording/verification (no invented GL posting).
- Loading sheet: `LoadingSheetController@show` returns summary totals (`total_quantity`, `total_cost`, `potential_revenue`, `potential_gross_margin`); printable loading sheet added (`PrintController@loadingSheet`, route `/print/loading-sheets/{loading_sheet}`, `resources/views/print/loading-sheet.blade.php`).
- Reports/dashboard: dashboard accepts `from/to` and returns period-filtered sales/collections/purchases/expenses/net-profit-estimate fields; GL/Cashbook/Bankbook endpoints added (`/reports/general-ledger`, `/reports/cashbook`, `/reports/bankbook`, accounting.view) with date/account filters; employee report accepts `from/to` and filters sales/commission metrics by period.
- Frontend (existing design unchanged): `DistributionPage` adds employee/vehicle edit+activate/deactivate, vehicle type/notes, trip edit/status update (planned/active/returned/cancelled) + distance/fuel/destinations/notes, trip expense record/verify UI, loading-sheet print action. `SalesOrdersPage`/`SalesInvoicesPage` support multi-line items; `SalesInvoicesPage` adds real Cancel Invoice action (reason prompt, `sales.cancel`). `DashboardPage` has From/To filters. `ReportsPage` includes General Ledger/Cashbook/Bankbook entries and date filter for Employee report (generic report fetch). `CustomerPricingPage` shows negotiated price history. `ProductsPage` adds product edit/archive, shelf-life/batch/expiry edit, variant min-sell/pack-size fields, and price-history table from product detail.

### Verification (this pass)
- Frontend lint: PASS (3 pre-existing warnings only: I18nContext fast-refresh-only, FinancePage hook-deps x2).
- Frontend build: PASS.
- Backend targeted tests PASS: `TripSettlementPrintTest` (1/6), `ReportGapsTest` (2/24), `PhaseFourDistributionTest` (1/16), `TripReconciliationTest` (2/36), plus earlier Step 1 targeted suites still green (SalesInvoiceCancelTest/PaymentAllocationTest/PrdSalesComplianceTest/PhaseTwoInventoryTest/PhaseThreeSalesTest).
- Not rerun in this pass: full SQLite suite, full PostgreSQL `spiceroute_test` suite, Vitest, Playwright (stack not started).

### Remaining / blocked (Step 2 not complete)
- Unit conversion factors/cross-dimension compatibility validation + historical snapshot preservation: BLOCKED/NOT IMPLEMENTED (no existing UnitConversion schema/controller; PRD rule details needed to avoid invention; BD-015 forbids unapproved repackaging workflow).
- Receipt module/UI: `Receipt` model remains orphan; payments already issue/print receipts and are the actual receipt flow. Exposing separate Receipt CRUD would risk duplicating payment flows; needs PRD-precise decision.
- Optional expense links (`employee_id/vehicle_id/trip_id` on general expenses) not added (schema change + workflow ambiguity); trip expenses handled via existing `trip_expenses` table.
- Server-side PDF/XLSX export: BLOCKED (no dompdf/snappy/mpdf/xlsx package). CSV+BOM and browser print/save-as-PDF remain.
- Reports date-range coverage improved but not exhaustively audited for every report endpoint/UI combination; GL/cashbook/bankbook UI uses generic renderer (functional, minimal).
- Product list does not yet show a dedicated pack-size column (variant edit supports pack_size; product detail/history present).
- Full regression suites (SQLite + PostgreSQL `spiceroute_test`) and Vitest must be rerun before declaring Step 2 complete.
- Unchanged blocked decisions: BD-004, BD-006, BD-013, BD-014, COA mappings for advances/adjustments/write-offs/salaries/commissions/customer advances.
- Mobile/offline sync untouched.

### Next resume
- Finish remaining safe Step 2 gaps: audit report date-filter coverage, add minimal receipts read-only view only if it does not duplicate payments, and only implement unit conversion if schema/rule can be grounded in existing PRD fields without invention. Then run full SQLite + PostgreSQL `spiceroute_test` suites, frontend lint/build/Vitest, update traceability/checklist/release docs, and only then start Phase B.


## 2026-12-09 (Phase A Step 2 - closure pass, unblocked scope)
### Completed in this pass
- Date-range filter audit/fix (remaining): `ReportController::trips` now accepts `from/to/trip_id/vehicle_id` (filters trip_date); `ReportsPage.tsx` now exposes date filters for `employee-advances` and `trips` (and trip/vehicle selectors for trips). Existing date-filtered reports retained (sales/discounts/credit/sales returns/breakdown/expenses/commissions/trip-profitability/low-stock/loading/trip-returns/damaged-stock/inventory-expiry/discrepancy/GL/cashbook/bankbook/settlement history). Point-in-time snapshot reports (inventory by warehouse/vehicle/valuation/receivables/payables/profitability) intentionally unchanged to avoid invented period logic.
- Receipts exposed as read-only Finance view (no duplicate payment capture): new `apps/frontend/src/pages/ReceiptsPage.tsx` lists confirmed customer payments as receipts and links to existing receipt print (`/api/v1/print/payment-receipts/{payment}`); route `/receipts` (payments.view) and nav/i18n labels added. Payment entry remains only in Payments.
- Kept CSV+BOM exports and server-rendered HTML print views intact; no composer PDF/XLSX packages installed.

### Verification (actual)
- Frontend lint: PASS (warnings only: pre-existing `I18nContext.tsx` fast-refresh-only, `FinancePage.tsx` hook-deps x2).
- Frontend build: PASS (`tsc -b && vite build`).
- Frontend Vitest: PASS (6 files, 21 tests).
- Backend full SQLite suite: PASS (**128 tests, 1031 assertions**).
- Backend full PostgreSQL suite (`spiceroute_test`, 127.0.0.1:5433): **NOT RUN in this environment** — connection/auth failed for provided local credentials on 5433 (`postgres`/empty and `.env` DB user both rejected). No production/real DB touched.

### Step 2 status
- Step 2 unblocked requested items completed (master-data/UI edit flows, trip expenses UI, customer pricing history preservation, GL/cashbook/bankbook wiring, date-filter audit/fixes, receipts read-only view, docs/verification pass).
- Still blocked / not invented (prevents “100% PRD complete” claim): BD-004/BD-006/BD-013/BD-014 decisions + COA mappings; unit-conversion factor/cross-dimension validation rules (and BD-015 repackaging boundary means no repackaging workflow); server-side PDF/XLSX package decision; full Urdu screen translation beyond scoped readiness; mobile/offline sync out of scope.


## 2026-12-09 Phase B (approved decisions) implementation pass

Owner-approved Phase B decisions/COA mappings were implemented (no mobile/offline sync, no out-of-scope features, no UI palette/layout redesign).

### Implemented
- **COA/permissions:** `ChartOfAccountsSeeder` adds approved accounts/settings: 1130 Employee Advances (`accounting.employee_advance_account`), 2200 Customer Advances (`accounting.customer_advance_account`), 2300 Commission Payable (`accounting.commission_payable_account`), 5300 Inventory Adjustment / Write-off Expense (`accounting.inventory_adjustment_expense_account`), 5400 Trip Shortage / Variance Expense (`accounting.trip_shortage_variance_account`), 5500 Salaries & Wages Expense (`accounting.salaries_wages_expense_account`), 5600 Commission Expense (`accounting.commission_expense_account`). `PermissionCatalog` adds `sales.credit_override`.
- **BD-006 credit limit override:** `SalesInvoiceController::confirm` accepts `credit_limit_override_reason`; when configured credit limit is exceeded, confirmation is blocked unless user has `sales.credit_override` and provides a mandatory reason; override is audit-logged as `sales.credit_limit_override`. Frontend sales invoice confirm includes optional override reason field.
- **BD-014 trip discrepancy override + posting:** `TripSettlementController::approve` accepts `override_reason`. Zero-difference/unblocked settlements approve normally. Unresolved discrepancies require mandatory override reason; approval records audit `trip.settlement_override_approved` and posts explicit trip shortage/variance via `AccountingPostingService::postTripShortageVariance` (DR 5400 / CR 1200 for shortage; reverse for overage) using average loaded unit cost. Frontend Distribution page prompts for override reason on approve.
- **Stock adjustment/count approval + GL posting:** `StockAdjustmentController` posts GL on confirmed adjustment (`postStockAdjustmentConfirmed`) and exposes `POST /api/v1/stock-adjustments/{stock_adjustment}/approve` (`inventory.adjust.approve`). `StockCountController` posts GL on confirm (`postStockCountConfirmed`) and exposes `POST /api/v1/stock-counts/{stock_count}/approve`. Frontend Inventory adjustments table and Stock Counts page include Approve actions.
- **BD-004 commission workflow + GL:** `CommissionController` adds approve/pay endpoints with GL postings (`postCommissionApproved`: DR 5600 / CR 2300; `postCommissionPaid`: DR 2300 / CR cash/bank). Frontend Commissions page adds Approve/Pay actions (`commissions.manage`). Existing proportional commission calculation/reversal on payment reversal/returns remains unchanged. **Follow-up hardening (same pass):** `CommissionService` now reverses commission approval/payout GL when an approved/paid commission is reversed or reduced by payment reversal/return/cancellation (`AccountingPostingService::reverseCommissionApproval/reverseCommissionPaid`), clearing approval/payment markers so reduced amounts require re-approval.
- **BD-013 salaries & daily wages + advance deduction:** new migration `2026_12_09_120000_create_employee_salary_payments_table.php`, model `EmployeeSalaryPayment`, controller `EmployeeSalaryPaymentController` (`GET/POST /api/v1/employee-salary-payments`), frontend `SalaryPaymentsPage` + route/nav. Supports monthly salary and daily wage entries, manual advance selection/deduction, and payout recording. Net payout posts DR 5500 / CR cash-bank; linked advance deduction records advance recovery and posts DR 5500 / CR 1130.
- **Employee advance GL:** `EmployeeAdvanceController` posts issue (DR 1130 / CR cash-bank) and recovery (DR 5500 / CR 1130).

### Verification (this pass)
- Backend targeted: `php artisan test --filter=CommissionTest` PASS (4 tests, 51 assertions); `--filter=TripReconciliationTest` PASS (2 tests, 36 assertions); `--filter=PhaseTwoInventoryTest` PASS (6 tests, 40 assertions).
- Backend full SQLite: `php artisan test` PASS (**128 tests, 1031 assertions**).
- Frontend: `npm run lint` PASS (3 pre-existing warnings only: `I18nContext.tsx` fast-refresh-only, `FinancePage.tsx` hook-deps x2); `npm run build` PASS; `npm run test` PASS (6 files, 21 tests).
- PostgreSQL `spiceroute_test` full suite: **NOT RUN in this environment** (127.0.0.1:5433 auth failed with available local credentials). No production/real DB touched.

### Remaining / honest blockers
- Unallocated customer-advance liability workflow (DR cash/bank / CR 2200, cleared on allocation) is **not implemented** as a dedicated capture/allocation flow because current payments are invoice-allocated and no separate schema/UI exists; COA account is seeded/mapped.
- BD-014 "Employee Advance if assigned" shortage path is not auto-assigned (no explicit assignment rule/UI); override uses inventory/variance posting with mandatory reason+audit.
- Commission clawback GL reversal is not a separate endpoint; existing proportional reversal logic remains; payout/approval postings are idempotent by reference.
- Unit-conversion factor/cross-dimension validation + historical snapshot preservation still pending (BD-015 repackaging disabled).
- Server-side PDF/XLSX export blocked (no approved composer package). Playwright E2E not rerun (stack not started). Mobile/offline sync remains out of scope.


## 2026-12-09 Docker live stack verification

- Docker stack confirmed running: `infra-postgres-1` (postgres:17-alpine, healthy, host 5433->5432), `infra-backend-1` (healthy), `infra-redis-1`, `infra-queue-1`, `infra-scheduler-1`; `infra-nginx-1` restarting (not used). Backend env points to `DB_HOST=postgres`, `DB_DATABASE=spiceroute`, `DB_USERNAME=spiceroute_user`.
- Inside `infra-backend-1`: `php artisan migrate --force` => "Nothing to migrate" (stale container code, missing workspace migrations). `php artisan db:seed --class=ChartOfAccountsSeeder --force` => class not found (stale container code).
- Safe local-workspace fallback against Docker Postgres (`127.0.0.1:5433`, DB `spiceroute`, additive only): `php artisan migrate --force` applied pending migrations including `2026_12_09_100430_add_notes_to_sales_invoices_table`, `2026_12_09_104253_add_prd_step2_fields_to_trips_vehicles_employees`, `2026_12_09_105120_create_customer_product_price_histories_table`, `2026_12_09_120000_create_employee_salary_payments_table` (DONE). `php artisan db:seed --class=ChartOfAccountsSeeder --force` => DONE (802ms).
- `spiceroute_test` DB already existed on postgres-1 (`SELECT 1...` returned 1). Full test suite run from local workspace against Docker Postgres `spiceroute_test` (127.0.0.1:5433): `php artisan test` => **PASS (128 tests, 1031 assertions, 403.16s)**. No primary dev DB touched with RefreshDatabase.
- Note: backend container image is stale relative to workspace Phase B code; rebuild/redeploy needed for container to run new code.
