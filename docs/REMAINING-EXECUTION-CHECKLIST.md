# Remaining Execution Checklist (SpiceRoute)

Date: 2026-12-06 (final implementation pass)
Source of truth: `C:\Users\Hamza\Downloads\prd-spiceven.docx` (text extracted) + owner approvals in `docs/OWNER-DECISIONS.md`

## Verified completed (this workspace/session evidence)
- [x] Auth bootstrap/login/me/logout/change-password/throttle. (tests)
- [x] Products/categories/brands/units/variants/import-export/barcode/labels. (tests)
- [x] Customers/suppliers/ledgers/aging + print statements. (tests/smoke)
- [x] Inventory balances/movements/transfers/adjustments/opening stock/stock counts/batch-expiry/warehouses-locations. (tests)
- [x] Purchases/confirm/GRN/attachments (DB+multipart) + purchase returns confirm (AP credit) + supplier payment-out. (tests; code+UI)
- [x] **Purchase return actual refund received (BD-006 approved Option C):** separate supplier refund receipt (cash/bank in), partial refunds, remaining credit, over-refund block, reversal, no supplier-payment-out, AP/cash posting + reversal, statement/print updated. (SupplierRefundTest PASS; full suite PASS)
- [x] Sales orders lifecycle (no stock reservation), quotations, invoices confirm (stock deduct + COGS), returns, payments confirm/verify/reverse/allocate. (tests)
- [x] **Commission BD-004 Option C:** proportional on collected confirmed payment allocations; partial proportional; reversal on payment reversal; recalculation on sales return/cancellation; salesman/global rules; report/API/UI. Narrow basis sub-decision documented (invoice net total after discount minus confirmed returns). (CommissionTest PASS; full suite PASS)
- [x] POS/hold-resume/parked + walk-in + POS report; print invoice/receipt/delivery note/return/quotation. (tests/smoke)
- [x] Finance accounts/journals (immutability), expenses, bank accounts/transactions/reconciliation (assisted/manual confirm only). (tests)
- [x] Reports/dashboard/sales/inventory/valuation/receivables/payables/profitability/employees/trips/customer-supplier statements/exports. (tests)
- [x] Settings/users/RBAC/audit/backup/export + imports. (tests)
- [x] Notifications templates/logs/read (polling). (tests)
- [x] Frontend lint/build PASS. Playwright smoke 30/30 PASS (previous run, Playwright engine script evidence).

## Approved decisions — status
- [x] BD-004 Option C implemented/verified (see basis sub-decision note).
- [x] BD-007 Option B verified (no reservation; no order-status stock moves).
- [x] BD-015 Option A verified (repackaging disabled/not exposed).
- [x] BD-016 Option A verified (tax/FBR disabled).
- [x] F-007 Option B verified (assisted matching, manual confirm only).
- [x] Purchase refund Option C implemented/verified.

## Remaining / not fully closed (factual)
- [x] PostgreSQL full rerun (final pass, actual): Docker Desktop started; existing infra `infra/docker-compose.yml`/`docker-compose.dev.yml` (postgres:17-alpine, 127.0.0.1:5433, user `spiceroute_user`, DBs `spiceroute`/`spiceroute_test`). Migrations on `spiceroute_test` only: `php artisan migrate:fresh --force` PASS (including `2026_12_06_091824_create_supplier_refunds_table`). Full suite: **94 passed, 624 assertions** PASS (`php artisan test --configuration=phpunit.pg.xml`). PG-specific fix applied: `SupplierRefundController` aggregate sum no longer uses `lockForUpdate()` with aggregate (PG FOR UPDATE restriction); return row lock preserves over-refund race protection. No production/real data modified.
- [ ] BD-004 basis is documented narrow sub-decision (PRD did not specify gross/net/margin). Owner approved proportional-on-collection; implementation uses net total after discount minus confirmed returns.
- [ ] Broader Playwright end-to-end expansion beyond smoke is limited by existing Playwright CLI harness hang in this environment; smoke script passed 30/30 earlier. New workflows covered by backend feature tests and frontend build.
- [ ] Mobile/Flutter remains out of scope (NOT REQUIRED).
- [ ] No commit/push performed.


## 2026-12-07 addendum (Task 1 + Task 2)
- [x] Task 1 security hardening: public registration disabled by default (`ALLOW_REGISTRATION=false`), explicit local/demo enable only; dedicated `throttle:register` rate limiter; demo/diagnostic endpoints (`/api/v1/tasks`, `/api/v1/queue-test`, `/api/v1/admin-check`) blocked by default via `demo.enabled` (404) and `DEMO_ENDPOINTS_ENABLED=false`; `queue-test` requires `settings.manage` when explicitly enabled; no auth/login/logout/me regression. Evidence: AuthTest+QueueTest PASS on SQLite (18/61) and PostgreSQL `spiceroute_test` (18/61).
- [x] Task 2 PRD §21.7 localization/RTL readiness (scoped): PRD states Urdu localization may be considered in a later release; implemented language selection (en/ur), persistence (`spiceroute.locale`), RTL/LTR `dir/lang` switching, Urdu font (Noto Naskh Arabic), direction-aware shell/sidebar/drawer/login layout, Intl PKR/Asia/Karachi date/number/currency formatting helpers, and translated app shell/auth/common navigation labels. Full Urdu translation of every business screen NOT claimed.
- [x] Full backend suite PASS: SQLite 124 tests / 992 assertions; PostgreSQL `spiceroute_test` 124 tests / 992 assertions (env-overridden; no real DB touched).
- [x] Frontend lint PASS (warnings only: 2 pre-existing FinancePage + 1 fast-refresh-only I18nContext). Frontend build PASS. Frontend vitest PASS (6 files / 21 tests).
- [ ] Playwright/E2E not rerun (app stack not started in session). No visual browser claim.
- [ ] Remaining blockers unchanged: BD-004 commission basis owner approval; employee-advance GL posting mapping; trip discrepancy authorized-resolution workflow; PRD-deferred full Urdu screen translation; mobile out of scope.

## 2026-12-09 addendum (Phase A Step 2 closure - unblocked scope)
- [x] Step 2 unblocked master-data/UI/API gaps closed: employee/vehicle/trip show+update APIs and UI edit/activate-deactivate/status flows; product edit/archive + min-sell/pack-size/price-history detail UI; customer type CRUD/UI; negotiated customer price history preserved append-only (customer_product_price_histories) with history endpoint/UI; loading sheet show/print; trip expense record/verify API+UI; GL/cashbook/bankbook report endpoints wired to Reports UI; dashboard from/to filters; sales order/invoice multi-line create; invoice cancel action UI.
- [x] Remaining report date-range audit/fix: trips report accepts rom/to/trip_id/vehicle_id; Reports UI exposes date filters for trips and employee-advances. Point-in-time snapshot reports intentionally unchanged.
- [x] Receipts: read-only receipts list/detail view under Finance (/receipts, payments.view) linked to confirmed payment receipts/print; no duplicate payment capture flow.
- [x] CSV+BOM and server-rendered HTML print views kept intact; no unapproved PDF/XLSX composer packages installed.
- [x] Verification: frontend lint PASS (3 pre-existing warnings), frontend build PASS, frontend Vitest PASS (6 files/21 tests), backend full SQLite PASS (128 tests/1031 assertions).
- [ ] Verification blocked in this environment: full PostgreSQL spiceroute_test suite (127.0.0.1:5433) could not run due DB auth failure with available local credentials; no production/real DB touched.
- [ ] Still blocked (do not invent): BD-004 commission basis/formula, BD-006 credit-limit override rule, BD-013 salary/deduction rules, BD-014 trip discrepancy resolution/approval authority/COA mappings, COA mappings for advances/adjustments/write-offs/salaries/commissions/customer advances, unit-conversion factor/cross-dimension validation rules (BD-015 keeps repackaging disabled), server-side PDF/XLSX package decision, full Urdu screen translation, mobile/offline sync.


## Phase B (2026-12-09) - completed in this pass / remaining

Completed (approved decisions):
- [x] BD-006 credit limit override (permission sales.credit_override, mandatory reason, audit) - backend + Sales Invoice confirm UI.
- [x] BD-014 trip settlement discrepancy override (mandatory reason, audit, explicit variance posting) - backend + Distribution approve prompt.
- [x] Stock adjustment/count approval endpoints + GL posting + Inventory/Stock Count Approve UI actions.
- [x] Commission approve/pay endpoints + GL posting + Commissions UI actions (BD-004 workflow end-to-end actions).
- [x] BD-013 salaries & daily wages: migration/model/controller/routes/UI, manual advance deduction/link, payout posting.
- [x] Employee advance issue/recovery GL posting.
- [x] COA seeded/mapped for approved accounts (1130/2200/2300/5300/5400/5500/5600).

Remaining (honest):
- [ ] Unallocated customer-advance capture/allocation workflow (COA 2200 mapped/seeded only; no dedicated schema/UI flow). 
- [ ] BD-014 employee-advance-assigned shortage auto-assignment rule/UI (currently inventory/variance posting + reason/audit).
- [ ] Separate commission clawback GL reversal endpoint (existing proportional reversal logic remains).
- [ ] PostgreSQL spiceroute_test full suite rerun (blocked here: 127.0.0.1:5433 auth failed with available local credentials).
- [ ] Playwright E2E rerun (stack not started). Server-side PDF/XLSX (blocked by no approved package).
- [ ] Unit conversion factor/validation + historical snapshots (BD-015 repackaging disabled).
