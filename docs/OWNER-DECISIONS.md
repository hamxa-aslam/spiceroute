# Owner Decisions (SpiceRoute)

Date: 2026-12-06  
Status: **Phase A decisions approved/verified. Phase B decisions approved by owner (2026-12-09 message) and implemented in this pass; see Phase B section and implementation progress for verification status.**

## Approvals (owner-provided)
1. `BD-004: C` â€” Proportional commission on collected payments. Cash sales on collection. Partial payments proportional. Returns/cancellations reverse commission. No commission on uncollected amounts. Basis must follow PRD/existing approved formula; PRD does not specify basis - narrow sub-decision documented below (NOT owner-approved formula).
2. `BD-007: B` â€” No automatic stock reservation. Deduct stock only on confirmed sales invoice/actual stock issue per existing PRD workflow. No reservation tables/automation. Order status transitions must not move inventory.
3. `BD-015: A` â€” Repackaging/product conversion disabled for now. Not exposed in UI/backend as incomplete functionality.
4. `BD-016: A` â€” No tax/FBR calculations/integration for now. No invented tax rates/accounts/compliance fields.
5. `F-007: B` â€” Assisted bank statement matching with manual confirmation only. No auto-finalize. Audit/correction/unmatch preserved.
6. `Purchase return refund: C` â€” Support both AP credit and actual cash/bank refund. Return confirmation creates AP reduction (existing). Actual refund received is separate cash/bank receipt transaction. Partial refunds and remaining supplier credit supported. Never record supplier refund received as supplier payment-out. Prevent duplicate refunds/duplicate journal postings.

## Implementation status (evidence-based)

### BD-004 â€” Commission (Option C) â€” IMPLEMENTED / VERIFIED (narrow basis sub-decision documented)
- Implemented: `CommissionService` (`apps/backend/app/Support/CommissionService.php`) calculates commission proportionally on collected confirmed payment allocations; recalculates on payment confirmation/allocation and on payment reversal; recalculates on sales return confirmation (reduces base by confirmed returns). Handles cancellations/blocked invoices by zeroing/reversing.
- Hooks: `PaymentController` (store/verify/allocate/reverse), `SalesReturnController` (confirm). `SalesInvoiceController` now accepts/stores nullable `salesman_id` (needed for commission linkage).
- API/UI: `CommissionController` + routes (`/api/v1/commissions`, `/summary`, `/rules`), React page `apps/frontend/src/pages/CommissionsPage.tsx`, nav/route added.
- **Narrow sub-decision (PRD basis unspecified; NOT owner-approved):** commission basis = invoice net total after discount (`SalesInvoice.total`) minus confirmed sales return totals, proportional to collected amount. Fixed rule type is prorated by collected/net-sale ratio. No gross-margin invention. Documented in code/UI/docs.
- Tests: `apps/backend/tests/Feature/CommissionTest.php` PASS (1 test, 17 assertions) â€” partial collection earns proportional commission; full collection earns full; payment reversal reduces/reverses commission. Full backend suite PASS (91 tests, 590 assertions).

### BD-007 â€” Stock reservation (Option B) â€” VERIFIED (no change needed)
- Existing implementation already matches: stock deducted on sales invoice confirmation/actual stock issue; order status transitions do not move inventory (`SalesOrderController` status updates only). No reservation tables/automation added.

### BD-015 â€” Repackaging/conversion (Option A) â€” VERIFIED (disabled)
- No repackaging/conversion workflow exposed. No new UI/backend endpoints added.

### BD-016 â€” Tax/FBR (Option A) â€” VERIFIED (disabled)
- No tax/FBR calculations, rates, accounts, or compliance fields added.

### F-007 â€” Bank matching (Option B) â€” VERIFIED (no change needed)
- Bank statement import stores lines; `suggest-match` returns candidates; `confirm-match` requires explicit action and records audit/journal impact; `unmatch` supported. No auto-finalize path.

### Purchase return supplier refund (Option C) â€” IMPLEMENTED / VERIFIED
- Existing: purchase return confirm posts AP reduction (Dr AP / Cr Inventory).
- Implemented: `SupplierRefund` model/migration/controller/routes/print/UI for actual cash/bank refund received (separate transaction). Posting on confirm: Dr Cash/Bank, Cr AP (reverses AP credit for refunded amount). Reversal posts opposite entry. Partial refunds supported; over-refund blocked (> return total remaining). Duplicate posting prevented by idempotent posting key.
- Not a supplier payment-out: separate `supplier_refunds` table/endpoint/UI and separate print receipt.
- Supplier statement updated to include refunds received and adjusted closing formula: `Opening + Purchases - Returns(credit) - Payments out + Refunds received`.
- Files: migration `2026_12_06_091824_create_supplier_refunds_table.php`, `SupplierRefundController`, `AccountingPostingService::postSupplierRefundConfirmed/reverseSupplierRefund`, `PrintController@supplierRefundReceipt/supplierStatement`, `print/supplier-refund-receipt.blade.php`, `print/supplier-statement.blade.php`, frontend `SupplierPaymentsPage.tsx`.
- Tests: `apps/backend/tests/Feature/SupplierRefundTest.php` PASS (1 test, 20 assertions) â€” partial refunds, over-refund blocked, reverse, journal entries balanced, statement shows refunds. Full backend suite PASS.

## Remaining external/confirmation notes
- BD-004 basis is a narrow documented sub-decision because PRD did not specify gross/net/margin basis; owner-approved proportional-on-collection rule is implemented using net invoice total after discount minus confirmed returns.
- Tax/FBR remains disabled until owner/accountant confirms legal requirements.
- PostgreSQL full rerun for this pass could not be executed because Docker/Postgres was unavailable at rerun time (`docker compose` daemon unreachable); previous same-session PG evidence remains recorded in final report/checklist.



## Phase B approvals (owner-provided, 2026-12-09)

These decisions were explicitly approved by the owner in chat and are the authority for Phase B implementation.

1. **BD-004 (Commission Formula & Workflow):** Approve **Option A** — Commission = collected confirmed payment amount × commission rate, calculated on net invoice total after discount and confirmed returns, proportional by payment allocation, and reversed proportionally on returns/cancellations/reversals. Commission approval and payout workflow + UI actions must work end-to-end.
2. **BD-006 (Credit Limit Enforcement):** Approve **Option A** — Block invoice confirmation when customer credit limit is exceeded; allow override only for users with explicit permission (`sales.credit_override`) with a mandatory reason recorded in the audit log.
3. **BD-013 (Monthly Salary & Daily Wages):** Implement the PRD Monthly Salary & Daily Wages workflow + Admin UI (record monthly salaries and daily wage workdays/rates, link/deduct employee advances manually, and record salary/wage payouts).
4. **BD-014 (Trip Settlement & Discrepancy Resolution):** Keep strict computed reconciliation; allow `trips.settle` approvers to approve zero-difference settlements normally, and allow authorized override resolution for unresolved discrepancies only with a mandatory reason, audit log entry, and explicit posting to the Trip Shortage/Variance account.
5. **Stock Adjustment / Stock Count Approval + GL Posting:** Complete the approval workflow and automatic double-entry journal posting for confirmed stock adjustments and stock counts.
6. **COA Mappings (approved):** Map these events to existing Chart of Accounts (seed missing accounts; codes below):
   - **Employee Advances & Recovery:** DR Employee Advances (Asset 1130, `accounting.employee_advance_account`) / CR Cash or Bank on issue; DR Salaries & Wages Expense (5500) / CR Employee Advances (1130) on deduction/recovery.
   - **Inventory Adjustments / Write-offs / Damaged-Expired Stock:** DR Inventory Adjustment / Write-off Expense (5300, `accounting.inventory_adjustment_expense_account`) / CR Inventory (1200) for loss/write-off; reverse for gain.
   - **Trip Stock/Cash Shortage or Excess:** DR Trip Shortage/Variance Expense (5400, `accounting.trip_shortage_variance_account`) / CR Inventory or Cash (and reverse for overage). Implemented override posting uses average loaded unit cost and posts DR 5400 / CR 1200 for stock shortage (or reverse for overage). "Or Employee Advance if assigned" is documented but not auto-assigned because no explicit assignment rule/UI exists; override requires mandatory reason and audit.
   - **Salaries & Daily Wages:** DR Salaries & Wages Expense (5500, `accounting.salaries_wages_expense_account`) / CR Cash or Bank (net of advance deductions). Advance deduction portion posts separately as DR 5500 / CR 1130.
   - **Commissions:** DR Commission Expense (5600, `accounting.commission_expense_account`) / CR Commission Payable (2300, `accounting.commission_payable_account`) on approval; DR Commission Payable (2300) / CR Cash or Bank on payout. Reversal on clawback: existing commission reversal logic (BD-004 proportional reversal on payment reversal/returns/cancellations) remains in place; explicit clawback GL reversal entry is not added as a separate endpoint in this pass beyond existing reversal behavior (documented).
   - **Customer Advances (if unallocated):** DR Cash or Bank / CR Customer Advances (Liability 2200, `accounting.customer_advance_account`), cleared against AR upon invoice allocation. COA account seeded/mapped; dedicated unallocated-customer-advance capture/allocation workflow was **not implemented** in this pass because current payments are invoice-allocated (AR) and no separate unallocated-advance schema/UI exists. This remains a narrow follow-up if owner requires unallocated advance capture.

### Phase B implementation notes (2026-12-09)
- Code: `ChartOfAccountsSeeder` adds accounts 1130/2200/2300/5300/5400/5500/5600 and setting keys. `PermissionCatalog` adds `sales.credit_override`.
- BD-006: `SalesInvoiceController::confirm` accepts `credit_limit_override_reason`; override requires permission + reason and logs `sales.credit_limit_override`.
- BD-014: `TripSettlementController::approve` accepts `override_reason`; unresolved discrepancy requires reason, logs `trip.settlement_override_approved`, posts trip shortage/variance via `AccountingPostingService::postTripShortageVariance`.
- Stock adjustments/counts: `StockAdjustmentController`/`StockCountController` post GL on confirm and expose approve endpoints; frontend Inventory/Stock Counts pages have Approve actions (`inventory.adjust.approve`).
- Commissions: `CommissionController` adds approve/pay endpoints and GL postings; Commissions page has Approve/Pay actions (`commissions.manage`).
- BD-013: `employee_salary_payments` migration/model/controller/routes + `SalaryPaymentsPage` (monthly/daily, manual advance link/deduction, payout). Net payout posts to 5500/cash-bank; linked advance deduction posts to 5500/1130.
- Employee advances: issue/recovery now post GL (1130/cash-bank; 5500/1130).
