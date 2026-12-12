# FINAL DEEP PRD GAP ANALYSIS (SpiceRoute / Spriceven)

Date: 2026-12-08 (independent deep audit, analysis-only)
Auditor role: Senior Software Architect / Business Analyst / QA Engineer / Independent Code Auditor
PRD source (read): `C:\Users\Hamza\Downloads\prd-spiceven.docx` (extracted text reviewed: `_prd.txt`, 2233 lines, PRD v1.0, 2026-11-29, project "Spriceven")
Code inspected (read-only): `apps/backend` (routes/controllers/models/services/migrations/tests), `apps/frontend` (router/pages/components), `infra/docker-compose.yml`, `README.md`, existing `docs/*`.
Scope constraint: Desktop Laravel backend + React frontend only. **Flutter/mobile is excluded** from implementation, gap counting, and completion % (owner instruction). No app code/config/migration/package changes made.

## 1) Overall PRD compliance verdict

**Partially compliant (desktop scope) / Not fully PRD-compliant.** The project has substantial real backend+frontend implementation for core catalogue, inventory, purchasing, sales, payments, finance/accounting, distribution/trip settlement, RBAC, audit, reporting, and several workflow hardening items. However, multiple PRD requirements remain PARTIALLY DONE or MISSING, and some are BLOCKED by owner decisions. Mobile/offline Flutter requirements are PRD requirements but are **NOT REQUIRED** for this desktop submission scope and are excluded from completion %.

**Evidence basis:** actual routes (`apps/backend/routes/api.php`), controllers/models/services, migrations (140), backend tests (PHPUnit feature tests present; latest recorded full suites PASS 124/992 SQLite and 124/992 PostgreSQL `spiceroute_test` after Task 1/2; targeted report-gap tests PASS after 2026-12-08 report addition), frontend routes/pages (`apps/frontend/src/app/router.tsx`, 33 pages), frontend lint/build/vitest evidence from latest checkpoint.

## 2) Actual completion (in-scope desktop requirements)

| Status | Requirements |
|---|---:|
| DONE | 56 |
| PARTIALLY DONE | 17 |
| MISSING | 5 |
| BLOCKED | 2 |
| NOT REQUIRED (mobile/explicitly excluded) | 11 |
| **Total tracked** | **93** |

- Total desktop/in-scope PRD requirements (excluding NOT REQUIRED): **82**
- Fully completed (DONE): **56**
- Partially completed (PARTIALLY DONE): **17**
- Missing (MISSING): **5**
- Blocked (BLOCKED): **2**
- **Actual fully completed percentage:** **68.29%** (`56 / 82 * 100`)
- Overall including NOT REQUIRED: 60.22% (`56 / 93 * 100`) — not used as submission claim.

**Honesty note:** PARTIALLY DONE items are not counted as DONE. No mobile requirements were counted as missing desktop work.

## 3) Fully implemented functionality (DONE - evidence)

| ID | PRD ref | Functionality | Evidence (actual code) |
|---|---|---|---|
| R-001 | §1-2 | Core wholesale domain entities/workflows | Models/migrations/controllers for products, suppliers, customers, warehouses, vehicles, employees, trips, sales orders/invoices/returns, payments, purchases/returns; `apps/backend/routes/api.php`. |
| R-003 | §4.1-4.5 | Roles (Owner/Admin/Warehouse Manager/Accountant/Salesman) | `database/seeders/RbacSeeder.php`, `app/Support/PermissionCatalog.php`, role/user/permission controllers. |
| R-004 | §4.6 | Backend permission enforcement + frontend visibility guards | `can:*` middleware in `routes/api.php`; `ProtectedRoute`/`hasPermission` in `apps/frontend/src/app/router.tsx`. |
| R-005 | §5.2 | Category CRUD/nested/search/filter | `CategoryController.php`, `Category.php`, `CategoriesPage.tsx`. |
| R-006 | §5.3 | Product management CRUD/fields/images/status | `ProductController.php`, `Product.php`, `ProductImage.php`, `ProductsPage.tsx`. |
| R-008 | §5.5 | Product variants/packaging independent identity | `ProductVariant.php`, variant endpoints in `ProductController.php`, `ProductsPage.tsx`. |
| R-010 | §5.7-5.8 | Packaging config retained; historical price/cost snapshots | Snapshot fields in sales/purchase/invoice item migrations/models (`unit_price_snapshot`, `cost_snapshot` etc.). |
| R-011 | §5.9 | Customer-specific negotiated pricing | `CustomerProductPrice` model/table, `CustomerPriceController.php`, `CustomerPricingPage.tsx`, pricing resolve endpoint. |
| R-013 | §6.1 | Supplier management | `SupplierController.php`, `SuppliersPage.tsx`. |
| R-014 | §6.2 | Stock inward/purchase entry | `PurchaseController.php`, purchase tables/models, `PurchasesPage.tsx`. |
| R-015 | §6.3 | Purchase payment status tracking | Purchase/supplier payment models/controllers/reports. |
| R-016 | §6.4 | Purchase returns with stock/ledger effect | `PurchaseReturnController.php`, `AccountingPostingService::postPurchaseReturnConfirmed`, `PurchaseReturnsPage.tsx`. |
| R-017 | §7.1-7.4 | Inventory ledger/locations/balances/movement history | `InventoryMovement.php` (append-only), `InventoryBalance.php`, `InventoryMovementController.php`, `InventoryPage.tsx`. |
| R-018 | §7.5 | Multiple warehouses | `WarehouseController.php`, `WarehousesPage.tsx`. |
| R-019 | §7.6 | Inventory transfers | `StockTransferController.php`, transfer tables, `InventoryPage.tsx`. |
| R-020 | §7.7 | Inventory adjustments with reason/audit | `StockAdjustmentController.php`, adjustment tables, UI. |
| R-021 | §7.8 | Stock counts/reconciliation sessions | `StockCountController.php`, `StockCountsPage.tsx`. |
| R-023 | §7.10 | Inventory valuation (average-cost style) | `ReportController::inventoryValuation()`, inventory balance average cost, reports UI. |
| R-024 | §8.1-8.3 | Customer/distributor management | `CustomerController.php`, `CustomerType.php`, `CustomersPage.tsx`. |
| R-025 | §8.4 | Customer credit limit enforcement | `Customer.credit_limit`; enforcement in `SalesInvoiceController.php` (credit limit check around lines 329-338). |
| R-027 | §9.2 | Direct wholesale order creation | `SalesOrderController.php`, `SalesOrdersPage.tsx`. |
| R-028 | §9.3 | Manual price override + min-price permission+reason | `SalesInvoiceController.php` checks `sales.override_minimum_price` + requires reason (~289-308). |
| R-032 | §9.7 | Sales returns with inventory/accounting | `SalesReturnController.php`, accounting posting, `SalesReturnsPage.tsx`, `SalesReturnTest.php`. |
| R-033 | §10.1 | Vehicle management | `VehicleController.php`, `Vehicle.php`, distribution UI. |
| R-034 | §10.2 | Dynamic salesman-vehicle assignment per trip | `Trip`, `TripSalesman`, trip creation/salesmen assignment. |
| R-036 | §10.4 | Trip destinations | Trip `destinations` field + UI. |
| R-038 | §11.1-11.4 | Loading sheet create/approve transfers stock to vehicle | `LoadingSheetController.php`, approval endpoint, `DistributionPage.tsx`. |
| R-039 | §11.5 | Loading sheet itemization (variant/qty/batch/expiry) | Loading sheet item fields and UI inputs. |
| R-041 | §11.7 | Van stock returns classification | `TripReturnVerificationController.php`, verification model/UI (`DistributionPage.tsx`). |
| R-047 | §14.1-14.3 | Finance module + chart of accounts + account setup | `AccountController.php`, `ChartOfAccountsSeeder.php`, `FinancePage.tsx`. |
| R-048 | §14.4-14.5 | General ledger + automatic balanced journal posting | `JournalService.php`, `AccountingPostingService.php`, `JournalEntry.php`/`JournalLine.php`, posting methods for sale/purchase/payment/returns/refunds/cancel. |
| R-049 | §14.6 | Customer ledger | `ReportController::customerStatement()`, print endpoint, reports UI. |
| R-050 | §14.7 | Supplier ledger | `ReportController::supplierStatement()`, print endpoint, supplier payment/refund UI. |
| R-051 | §14.8 | Cash/bank accounts & balances | `CashAccount`/`BankAccount` controllers/models/pages, cash-bank report. |
| R-052 | §14.9 | Payment management (methods/partial/allocation/reversal) | `PaymentController.php`, `PaymentAllocation`, reversal endpoint, `PaymentsPage.tsx`. |
| R-053 | §14.10 | Expense management (record/approve/pay) | `ExpenseController.php`, `ExpensesPage.tsx`. |
| R-056 | §14.13 | Financial periods / posting controls | `AccountingController::periodStatus/closePeriod/openPeriod`, `PeriodCloseService`, `PeriodCloseTest`. |
| R-058 | §16.1 | Executive dashboard | `ReportController::dashboard()`, `DashboardPage.tsx`. |
| R-065 | §17 | Notifications/alerts inbox (in-app) | `app/Support/NotificationService.php`, `NotificationController.php`, `NotificationState.php`, `NotificationsPage.tsx`, `NotificationTest.php`. Covers low/out-of-stock, near-expiry/expired, stock discrepancy, pending custom requests, failed sync conflict, trip returned not settled, pending payment verification, commission ready, outstanding balance, credit-limit breach. |
| R-066 | §18 | Audit trail/activity history | `AuditLogger.php`, `AuditLog` model/controller/page, audit logging in key workflows. |
| R-069 | §20.2 | Sales rules (min price/credit/snapshots) | Min-price permission+reason, credit limit, price/cost snapshots. |
| R-070 | §20.3 | Finance rules (balanced journals, no silent posted mutation) | Balanced checks and posted-entry immutability in journal models/services. |
| R-075 | §21.5 | Data integrity (FKs/transactions/idempotency) | FK migrations, DB transactions in critical controllers, idempotency middleware/tables. |
| R-077 | §22 | Out-of-scope exclusions respected | No FBR/tax integration, no route optimization/telematics, no biometric/leave/payroll-tax engine found. |
| R-078 | §23.1 | Admin web navigation/modules | `router.tsx` + pages cover dashboard/catalogue/customers/sales/purchases/inventory/distribution/finance/reports/settings/users/roles/audit/notifications. |
| R-080 | §24.1 | Product creation end-to-end | Category/unit/product/variant endpoints + UI. |
| R-081 | §24.2 | Stock purchase & receipt | `PurchaseController` confirm creates stock inward/accounting; tests. |
| R-082 | §24.3 | Direct distributor sale workflow | Sales order/invoice/payment controllers + postings + tests. |
| R-087 | §26 | Acceptance: product/inventory scenarios | Product/inventory/purchase/batch-expiry tests exist. |
| R-088 | §26 | Acceptance: wholesale sales scenarios | Sales/payment/return tests exist. |
| R-091 | §26 | Acceptance: accounting/security/audit scenarios | Journal/RBAC/audit/idempotency/posting tests exist. |
| R-093 | §27 BD-007/015/016 | Owner-approved safe decisions respected | No automatic reservation; repackaging disabled/not exposed; no tax/FBR; bank reconciliation manual-confirm (F-007). |

## 4) Partially implemented functionality (PARTIALLY DONE)

| ID | PRD ref | Feature | PRD requires | What exists (evidence) | What is missing / incomplete | Backend required | Frontend required | DB changes | Testing required | Priority | Files |
|---|---|---|---|---|---|---|---|---|---|---|---|
| R-002 | §3.1 | Platform components (desktop scope) | Web admin + Laravel API + Flutter mobile + Postgres/Redis/Docker | Laravel+React+Postgres/Redis+Docker present (`infra/docker-compose.yml`) | Flutter mobile missing (NOT REQUIRED by owner scope) | None (mobile out of scope) | None | None | N/A | P2 (scope-excluded) | `infra/docker-compose.yml`, `apps/backend`, `apps/frontend` |
| R-007 | §5.4 | Dynamic units/conversions + compatibility validation | Configurable units/conversions; prevent invalid cross-dimension conversion | `UnitController.php`, `Unit.php`, units UI; decimal qty fields | No explicit proof of invalid cross-dimension conversion rejection (e.g., kg->litre) in unit conversion workflows/tests; conversion UX is basic | Add/verify validation rule where conversions applied | Show validation errors clearly | None expected | Unit conversion validation tests | P2 | `apps/backend/app/Http/Controllers/Api/V1/UnitController.php`, `app/Models/Unit.php` |
| R-009 | §5.6 | Loose/fractional sales quantities | Fractional quantities supported by configured unit | Decimal quantities in schema/models/controllers | End-to-end UX/validation for fractional selling by unit type not fully audited | Validate per-unit `allow_decimal` where quantities accepted | Quantity input hints/validation | None | Feature tests for decimal/invalid integer-only units | P2 | sales/purchase/invoice controllers, migrations |
| R-022 | §7.9 | Batch/expiry tracking | Configurable per product; expiry/near-expiry visibility; FEFO recommendation | Batch/expiry fields on movements; expiry report endpoint/UI (`inventoryExpiry`); `BatchExpiryTrackingTest` | Full per-product configurable enforcement and FEFO picking policy not evidenced; batch-level operational workflows limited | Enforce config where required | Product config/UI clarity | Maybe product flag migration if missing | Batch/expiry enforcement tests | P1 | `InventoryMovement*`, `ProductController.php`, `ReportController::inventoryExpiry` |
| R-026 | §8.5 | Customer advances | Advance balances, apply to future invoices, traceable | Payments can be unallocated/allocated (`PaymentController`, allocations); customer ledger exists | No dedicated "customer advance" UX/report label/explicit apply-advance workflow surfaced; operator flow is implicit | Optional explicit advance endpoints/reporting | Advance balance/apply UI | None | Allocation/advance application tests | P1 | `PaymentController.php`, `PaymentAllocation*`, `PaymentsPage.tsx` |
| R-029 | §9.4 | Order statuses/workflow | Draft/confirmed/processing/ready/dispatched/delivered/cancelled (+ payment/delivery separation) | `SalesOrderController` status transitions exist; delivery/payment fields exist on invoice/order models | Full operational dispatch/ready/delivered workflow and UI depth not fully evidenced; separation present but workflow not end-to-end polished | Tighten status transition rules/docs | Clear status actions/timeline UI | None | Status transition tests | P1 | `SalesOrderController.php`, `SalesOrdersPage.tsx` |
| R-030 | §9.5 | Order-inventory integration / reservation policy | Distinguish order vs posted sale; reservation/final deduction per policy | Stock deducted on confirmed invoice (BD-007 no reservation). Order confirm does not reserve stock. | PRD mentions reservation may be configured; policy not owner-finalized. Current behavior is safe by BD-007 but not full PRD option coverage | Only if owner chooses reservation | Only if owner chooses reservation | Possible reservation tables if approved | Reservation/idempotency tests if approved | BLOCKED/P2 | `SalesInvoiceController.php`, `SalesOrderController.php`, `docs/OWNER-DECISIONS.md` |
| R-031 | §9.6 | Invoicing PDF/share/print | Printable/shareable invoice | `PrintController` invoice/receipt/delivery note routes; `SalesInvoicesPage.tsx` print actions | PDF export/share parity not fully audited; browser print depends on frontend route/templates | PDF generation endpoint if required | Print/PDF buttons/layouts | None | Print endpoint/browser smoke | P2 | `PrintController.php`, `SalesInvoicesPage.tsx` |
| R-035 | §10.3 | Trip management lifecycle | Draft/Loading/Ready/Dispatched/In Progress/Returned/Under Reconciliation/Settled/Cancelled | Trip create/load/start/return/settle endpoints and UI exist | Status naming/lifecycle is simplified vs PRD; not all intermediate states exposed | Align status enum/transitions if required | Expose full lifecycle states | Migration if enum/state change needed | Trip lifecycle tests | P1 | `TripController.php`, `TripSettlementController.php`, `DistributionPage.tsx` |
| R-037 | §10.5 | Trip expenses | Trip-related expenses associated with trip | `TripExpense` model, trip expense create/list in distribution | UI/validation/reporting depth limited; not a full polished expense workflow | Minor validation/report improvements | Better trip-expense UI | None | Trip expense tests | P2 | `TripExpense.php`, `TripController/DistributionPage.tsx` |
| R-040 | §11.6 | Shared vehicle inventory + salesman attribution | Shared pool; per-sale attribution; no oversell | Shared trip/loading sheet model; salesman on sales; sync conflict table exists | No mobile multi-device concurrent selling proof (mobile out of scope); desktop attribution exists but not full PRD concurrency demo | Concurrency checks on mobile sync (out of scope) | Mobile UX out of scope | None | Concurrency tests for sync | P2 | `SyncController.php`, sales/trip models |
| R-043 | §13.1-13.3 | Employee management/compensation types | Profiles, types, compensation config | `EmployeeController.php`, `Employee.php`, `Users/Distribution` related UI | Full HR profile/compensation configuration depth limited (salary/daily wage config records not complete) | Add compensation config endpoints if required | Employee profile/comp fields | Tables for compensation config/payments | Employee CRUD tests | P1 | `EmployeeController.php`, `Employee.php` |
| R-045 / R-054 | §13.5/§14.11 | Employee advances & recovery | Advance tracking, receivable, deduction/recovery, traceable; GL effect as required | `EmployeeAdvanceController.php`, `EmployeeAdvance*.php`, `EmployeeAdvancesPage.tsx`, report endpoint; recovery/cancel; audit logs | **No accounting journal posting** for advance issue/recovery (explicitly blocked by missing account mapping). Salary/settlement auto-deduction not implemented | Posting rules only after owner mapping approval | Show accounting-status clearly (already noted) | None now; COA mapping decision needed | Posting tests after approval | BLOCKED (posting) / P1 (UI done) | `EmployeeAdvanceController.php`, `AccountingPostingService.php`, `ChartOfAccountsSeeder.php` |
| R-046 | §13.6 | Employee performance reporting | Sales/commission/collection/returns/trip participation | Employee report/commission report endpoints and UI | Summary-level; some metrics limited (return quantities/collection detail not fully comprehensive) | Extend report query | Report columns/filters | None | Report tests | P2 | `ReportController.php`, `ReportsPage.tsx` |
| R-055 | §14.12 | Financial statements | P&L, balance sheet, trial balance, general ledger, cashbook, bankbook, etc. | Trial balance/P&L/balance sheet/cash-bank endpoints exist; journal/ledger data exists | "Cashbook/Bankbook" presented as cash-bank summary, not dedicated book-format reports; full statement set/formatting not fully evidenced | Add book-format endpoints if required | Book-format report views/print | None | Statement correctness tests | P2 | `ReportController.php`, `FinancePage.tsx`, `ReportsPage.tsx` |
| R-057 | §15.1-15.7 | Trip settlement/reconciliation | Reconcile load/sold/returned/damaged/expired/missing/cash/credit/expenses/commission; discrepancy visible; approval rules; printable settlement report | `TripSettlementController.php` computes from real records; blocks approval on unresolved reconciliation issues; preserves discrepancies; distribution UI shows auto totals. Tests: `TripReconciliationTest`, `PhaseFourDistributionTest` | No dedicated authorized discrepancy-resolution workflow (owner/PRD mechanism undefined). No dedicated printable/PDF settlement report layout. | Resolution workflow only if owner defines it | Settlement print/PDF view | Maybe resolution table if approved | E2E settlement test | P1 (print) / BLOCKED (resolution policy) | `TripSettlementController.php`, `DistributionPage.tsx`, `PrintController.php` |
| R-059 | §16.2 | Sales reports | Daily/weekly/monthly, by product/category/variant/customer/distributor/salesman/trip/warehouse, discounts, returns, credit sales | Sales, breakdown, discounts, credit sales, sales-returns endpoints + CSV + UI filters (`ReportController.php`, `ReportsPage.tsx`); `ReportingUpgradeTest`, `ReportGapsTest` | PDF/Excel export missing; no dedicated printable report layout; some filter combos may be limited | PDF/Excel export if required | Printable layouts | None | Report/export tests | P1 | `ReportController.php`, `ReportsPage.tsx` |
| R-060 | §16.3 | Inventory reports | Current stock/warehouse/variant/vehicle/movement/valuation/low-stock/damaged/expired/near-expiry/adjustment/discrepancy | Inventory/valuation/by-vehicle/damaged/expiry/discrepancies/stock-movements endpoints + CSV + UI; low-stock operational alert exists | Low-stock is not a report export/view; no dedicated stock-by-warehouse/variant grouped screen; no PDF/Excel | Low-stock report endpoint/export | Low-stock report view | None | Report tests | P1 | `ReportController.php`, `ReportsPage.tsx`, `InventoryPage.tsx` |
| R-061 | §16.4 | Employee reports | Salesman performance, ranking, commission earned/paid, salary payments, daily wage payments, advances, deductions | Employee/commissions/employee-advances reports exist | Salary payments, daily wage payments, deductions/payroll not implemented (no approved payroll model) | Payroll only if PRD/owner requires beyond basic; currently risky to invent | Payroll UI | Payroll tables | Payroll tests | P2/BLOCKED for payroll rules | `ReportController.php`, `EmployeeAdvance*` |
| R-062 | §16.5 | Trip reports | Trips by date/vehicle/salesman, profitability, loading/return reports, fuel/expenses, settlement history, discrepancies | Trips, trip-profitability, settlement-history endpoints + CSV + UI; discrepancy/return verification exists in distribution | No dedicated loading report export, no dedicated stock-return report export, no printable settlement-history report | Add loading/return report endpoints/exports | Add report views/print | None | Report tests | P1 | `ReportController.php`, `ReportsPage.tsx`, `DistributionPage.tsx` |
| R-063 | §16.6 | Financial reports | P&L, BS, TB, cashbook, bankbook, ledgers, receivables/payables, expense summaries, employee payables, commission liabilities | Receivables/payables/statements/TB/P&L/BS/cash-bank/expenses/commissions/advances reports exist | Dedicated cashbook/bankbook format missing; commission-liability/employee-payables statement not a dedicated report; expense report not printable/PDF | Add dedicated report endpoints if needed | Report/print views | None | Report tests | P2 | `ReportController.php`, `ReportsPage.tsx` |
| R-064 | §16.7 | Report features (filters/export/print/drilldown) | Date/product/category/warehouse/customer/employee/trip filters; CSV/Excel; printable; PDF where required | CSV exports for selected reports; filters in UI; browser print; drilldown links in some reports | Excel/PDF exports missing; not all PRD filter combinations across all reports; no dedicated print layouts for reports | PDF/Excel export endpoints | Print layouts/PDF buttons | None | Export/print smoke tests | P1 | `ReportController.php`, `ReportsPage.tsx` |
| R-067 | §19 | Offline-first mobile/sync backend+client | Local DB, sync, conflict, idempotency, server validation, shared inventory concurrency | Backend sync endpoints/idempotency/conflict tables exist (`SyncController.php`, `Idempotency*`, `sync_*` tables) | No Flutter mobile offline client/local DB/UI; backend-only partial | Mobile out of scope | Mobile out of scope | N/A | Mobile tests out of scope | NOT REQUIRED (desktop scope) | `SyncController.php`, migrations |
| R-068 | §20.1 | Inventory invariants | No negative where prevented, immutable ledger, no silent balance overwrite | Append-only movement model; transactions in flows; stock checks in some flows | Not every invariant formally proven by tests (all negative-stock paths/concurrency) | Add guards where missing | Error handling | None | Invariant tests | P1 | inventory/sales controllers, `InventoryMovement.php` |
| R-071 | §20.4 | Trip rules | Load/return/settlement accountability; settled trips not silently modified | Loading/return verification/settlement flows exist; approval gating added | No owner-defined discrepancy resolution workflow; settled-trip immutability not fully proven | Add immutable-state guards if needed | UI guards | None | Trip settlement tests | P1 | `TripSettlementController.php`, `TripController.php` |
| R-072 | §20.5 | Offline rules | No duplicate sync, conflict handling, no silent discard | Backend idempotent sync/conflict records | Client-side offline behavior missing (out of scope) | N/A for mobile | N/A | N/A | N/A | NOT REQUIRED | `SyncController.php` |
| R-073 | §21.1-21.3 | Performance/scalability/reliability NFRs | Pagination/indexing/efficient queries/transactional/background/retry | Pagination/transactions/indexes in places; queues exist | No load/perf benchmark evidence; no formal NFR verification | Profiling/index review | N/A | possible indexes | Load/perf tests | P2 | various |
| R-074 | §21.4 | Security | Authn/authz/validation/secrets/rate limiting/protected finance endpoints | Sanctum, RBAC, Form validation, password hashing, audit; registration disabled by default + register throttle; demo endpoints gated by `demo.enabled` default false | No pen-test/production hardening evidence; some dev-only endpoints remain code-present but gated; CSP/rate-limit coverage not fully audited | Security review/hardening | N/A | None | Security tests | P1 | `AuthController.php`, `routes/api.php`, `config/auth.php`, middleware |
| R-076 | §21.6-21.7 | Usability/localization readiness | Responsive clear UI; PKR/Asia-Karachi/date-number formatting; Urdu localization may be considered later | React responsive pages exist; en/ur language toggle, persisted locale, RTL/LTR `dir/lang`, Urdu font, Intl en-PK/ur-PK/Asia/Karachi formatting helpers, localized shell/auth/common nav (`I18nContext.tsx`, `translations.ts`, `AppShell.tsx`, `LoginPage.tsx`) | **Full Urdu translation of every business screen not implemented** (PRD says may be considered later). No browser visual RTL/E2E proof in this session | Continue translation extraction | Translate remaining screens/forms/tables/errors | None | UI/E2E RTL smoke | P2 (PRD-deferred) | `apps/frontend/src/features/i18n/*`, pages/components |
| R-083 | §24.4 | Daily van sales end-to-end | Load->sell->return->settle including salesman mobile execution | Desktop distribution/loading/return/settlement exists; reconciliation auto-calculated | Mobile salesman execution missing (out of scope); desktop flow still needs E2E confirmation | N/A mobile | N/A mobile | N/A | E2E desktop+mobile | P1 desktop / NOT REQUIRED mobile | `DistributionPage.tsx`, trip controllers |
| R-084 | §24.5 / §12.11 | Custom product request | Salesman creates request; admin reviews/approves/rejects/modifies/converts; status visible | Backend+frontend desktop/admin workflow exists: `CustomProductRequestController.php`, migration/models, routes, `CustomProductRequestsPage.tsx`, audit, `CustomProductRequestTest.php` | Salesman mobile creation/status UI missing (out of scope); customer-facing/requester flow limited to desktop/admin | N/A mobile | N/A mobile | None | Desktop workflow test (exists) | P2 desktop-done/mobile excluded | `CustomProductRequest*`, `CustomProductRequestsPage.tsx` |
| R-090 | §26 | Acceptance: returns/settlement scenarios | Returns, damaged/expired separately, discrepancies identified, reconciliation, profitability, settled audit history | Sales/purchase returns and trip settlement flows/tests exist; discrepancies preserved | Full automated end-to-end acceptance not rerun in browser; no owner-approved discrepancy resolution workflow | N/A | N/A | N/A | Playwright/E2E | P1 | return/settlement controllers/tests |
| R-092 | §27 BD-004 | Commission basis/trigger decision | Owner-approved basis | Commission module implemented with documented narrow basis (proportional on collected confirmed payment allocations; net after discount minus confirmed returns). | Owner has not explicitly approved final basis/formula | No code change without approval | N/A | N/A | N/A | BLOCKED | `CommissionService.php`, `docs/OWNER-DECISIONS.md` |

## 5) Completely missing functionality (MISSING)

| ID | PRD ref | Feature | PRD requires | What exists | Exact missing functionality | Backend work | Frontend work | DB changes | Testing | Priority | Files |
|---|---|---|---|---|---|---|---|---|---|---|---|
| R-043M | §13.3/13.5 | Salary/daily wage payment records | Salary amount/effective date/payment history/outstanding; daily rate/workday record/approved workday/total payable/payment history | Employee basic records exist; employee advances exist | No salary payment module, no daily wage workday/approval/payment module, no salary/daily-wage payable records | Add payroll-lite models/controllers/endpoints (only if rules approved) | Salary/daily wage pages | New tables/migrations | Payroll tests | P2 (rule-sensitive) | `EmployeeController.php` area (new module needed) |
| R-046M | §16.4 | Salary/daily wage/employee-deduction reports | Salary payments, daily wage payments, employee deductions in reports | Employee/advance/commission reports exist | Salary/daily wage/deduction report data and exports missing because source modules missing | Depends on payroll modules | Report UI sections | Depends | Report tests | P2 | `ReportController.php`, `ReportsPage.tsx` |
| R-060M | §16.3 | Low-stock report (report/export) | Low-stock report | Low-stock alert exists in notifications; inventory valuation report exists | Dedicated low-stock report endpoint/export/UI table (report, not just alert) missing | Add `/reports/low-stock` + export | Add Reports page entry | None | Report test | P1 | `ReportController.php`, `ReportsPage.tsx` |
| R-062M | §16.5 | Stock loading / stock return report exports | Stock loading reports, stock return reports | Loading/return data exists in distribution workflows | Dedicated report endpoints/exports/UI for loading sheets and trip returns missing | Add report endpoints/exports | Add report entries | None | Report tests | P1 | `ReportController.php`, `ReportsPage.tsx`, `LoadingSheet*`, `TripReturnVerification*` |
| R-064M | §16.7 | PDF/Excel report exports | Export to CSV/Excel where appropriate; PDF exports where required | CSV export implemented for many reports; browser print exists | Excel export and PDF export for reports not implemented | Export services/endpoints (Excel/PDF) | Export buttons | None | Export tests | P1 | `ReportController.php`, `ReportsPage.tsx` |
| R-064M2 | §16.7 | Dedicated printable report layouts | Printable views | Browser `window.print()` and some transactional print endpoints exist | No dedicated print-optimized layouts/templates for report screens (filters/headers/pagination print styling) | Optional print endpoints/templates | Print CSS/layout per report | None | Browser print smoke | P2 | `ReportsPage.tsx`, print templates |
| R-076M | §21.7 | Full Urdu translation for all business screens | Urdu localization may be considered later (PRD) | Localization/RTL readiness implemented (en/ur toggle, persisted, RTL/LTR, Urdu font, Intl PK/Asia-Karachi, shell/auth/nav translations) | Full Urdu translation of every form/table/validation/business message not implemented | Optional message catalogs | Translate all screens/components | None | Visual/RTL/E2E review | P2 (PRD deferred) | `apps/frontend/src/features/i18n/translations.ts`, all pages |

## 6) BLOCKED requirements (owner/external decision)

| ID | PRD ref | Item | Why blocked | Evidence |
|---|---|---|---|---|
| R-092 | §27 BD-004 | Commission basis/formula final sign-off | PRD marks commission-on-credit/invoice timing pending; owner approved proportional-on-collection but final gross/net/margin basis not explicitly approved. | `CommissionService.php`, `docs/OWNER-DECISIONS.md` (BD-004) |
| R-045B | §14.11 / §20.3 | Employee advance automatic GL posting | PRD requires traceable employee advance/receivable handling; no approved COA mapping exists for auto journal posting. Posting would invent accounting rule. | `EmployeeAdvanceController.php` comment, `AccountingPostingService.php`, `ChartOfAccountsSeeder.php` |

## 7) NOT REQUIRED (excluded from desktop scope / counted separately)

| ID | PRD ref | Item | Why NOT REQUIRED for this desktop submission |
|---|---|---|---|
| R-012 | §5.10 | Mobile product catalogue | Flutter/mobile excluded by owner scope. |
| R-042 | §12.1-12.16 | Full salesman Flutter mobile app (auth/dashboard/trip/catalogue/cart/customer/GPS/payments/delivery/custom requests/commission/offline/sync/conflicts) | Mobile excluded by owner scope. |
| R-067C | §19 client-side | Offline local DB + mobile sync client behavior | Mobile client excluded; backend sync plumbing exists partially. |
| R-072C | §20.5 client-side | Mobile offline conflict UX/client retry behavior | Mobile client excluded. |
| R-079 | §23.2 | Mobile app navigation/modules | Mobile excluded. |
| R-084MOB | §12.11 mobile | Salesman mobile custom-request creation/status screen | Mobile excluded (desktop admin workflow exists). |
| R-086 | §25 Phase 5 | Field sales mobile deliverables | Mobile excluded. |
| R-089 | §26 | Field sales mobile acceptance scenarios | Mobile excluded. |
| R-002M | §3.1 mobile-only part | Flutter mobile app delivery | Mobile excluded. |
| R-083M | §24.4 mobile execution | Salesman mobile execution during van sales | Mobile excluded. |
| R-040M | §11.6 mobile concurrency UX | Multi-device mobile shared-stock selling UX | Mobile excluded. |

## 8) Extra functionality (not required by PRD)

(See `docs/EXTRA-FEATURES-AUDIT.md` for full table.) Summary:
- **X-001 Public registration** (`/register`, `POST /api/v1/auth/register`): outside PRD controlled-admin user creation; currently **guarded by default** (`ALLOW_REGISTRATION=false`, throttle). Risk if enabled in production.
- **X-002 Demo/diagnostic endpoints** (`/api/v1/tasks`, `/queue-test`, `/admin-check`): not PRD business scope; now **gated by default** behind `demo.enabled=false` and permissions. Keep disabled in prod.
- **X-003 System Status page**: harmless operational UI.
- **X-005 Bank reconciliation workspace**: useful extension beyond PRD minimum; manual confirmation preserved (no auto-finalize). 
- **X-010 Quotations module**: not explicitly required by traced PRD sections.
- **X-006/X-007/X-012/X-013** sync/idempotency/token/print/sale-cancel mechanisms: technical/supporting or integrity-supporting; generally harmless.

## 9) Critical issues / risks

1. **Commission formula basis not owner-approved (BD-004)** — module exists but business sign-off missing.
2. **Employee advance GL posting missing by design** — no approved COA mapping; auto-posting would be unsafe.
3. **Trip discrepancy resolution workflow undefined** — system correctly blocks approval/preserves discrepancy, but no authorized resolution action exists.
4. **Report exports incomplete vs PRD** — CSV exists broadly, but Excel/PDF and some required report views (low-stock report, loading/return reports) are missing.
5. **Payroll-lite gaps** — salary/daily wage payments/deductions not modeled; PRD mentions them in reports/finance areas.
6. **Full Urdu translation not complete** — readiness exists; PRD defers full Urdu.
7. **Playwright/E2E not rerun in this session** — no browser-visual proof for latest state.

## 10) Recommended implementation order for tonight (realistic, no business-rule invention)

**P0 (must-do before submission, safe):**
- Run/record fresh verification for current state (backend sqlite+PG `spiceroute_test`, frontend lint/build/vitest) and capture exact outputs.
- Add low-stock report endpoint/export/UI (read-only) using existing reorder/inventory data.
- Add loading-sheet and trip-return report endpoints/exports/UI (read-only).
- Add report print CSS/layout pass for Reports page (print-friendly) without changing business logic.
- Update README/demo/run/test instructions and final docs with exact evidence.

**P1 (should-do if time remains):**
- Add Excel export (or clearly document CSV-only limitation) for key reports.
- Improve order/trip status UI clarity (no rule invention).
- Add/strengthen negative-stock/settled-trip invariant tests.

**P2 (lower priority / can defer):**
- Full Urdu screen translation.
- Cashbook/bankbook dedicated formats and PDF report exports.
- Payroll-lite salary/daily wage modules (only after rule confirmation).

**BLOCKED (do not invent):**
- BD-004 final commission basis/formula approval.
- Employee-advance GL posting account mapping.
- Authorized trip discrepancy-resolution policy.

## 11) Final submission readiness

- **PRD fully complete?** No.
- **Desktop submission-ready for demo?** **Conditionally yes** for core flows (catalogue, inventory, purchases, sales, payments, returns, finance, trips, reports, RBAC, notifications) with documented gaps/blockers.
- **Submission-ready as “100% PRD complete”?** No.
- **Safe claim:** “Substantial PRD-aligned desktop implementation with verified core workflows; remaining gaps/blockers documented with evidence.”

## 12) Evidence / verification snapshot (latest recorded)

- Backend full suites (post Task 1/2, 2026-12-07): SQLite PASS 124 tests / 992 assertions; PostgreSQL `spiceroute_test` PASS 124 tests / 992 assertions.
- Targeted (2026-12-08 report-gap closure): `ReportGapsTest` PASS SQLite (1/12) and PG `spiceroute_test` (1/12); `ReportingUpgradeTest` PASS SQLite (9/175).
- Frontend: lint PASS (warnings only: 2 pre-existing FinancePage hook-deps, 1 I18nContext fast-refresh-only), build PASS, vitest PASS 6 files / 21 tests.
- Playwright/E2E: not executed this session (app stack not started).
- No commit/push. No app code changes in this analysis pass. No mobile changes.
