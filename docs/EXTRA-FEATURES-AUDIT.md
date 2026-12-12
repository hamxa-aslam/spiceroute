# Extra Features Audit — SpiceRoute

Date: 2026-12-08 (independent deep audit refresh; analysis-only)
Scope: backend/frontend/db/docs/tests inspected against PRD (`C:\Users\Hamza\Downloads\prd-spiceven.docx`). No app code modified in this analysis pass.

## Classification legend
- A = Required by PRD
- B = Necessary technical implementation detail
- C = Harmless UI/UX improvement
- D = Optional feature outside PRD
- E = Unnecessary or potentially harmful business functionality

## Findings

| ID | Item | Where (evidence) | Why outside PRD / classification | Impact | Recommendation |
|---|---|---|---|---|---|
| X-001 | Public self-registration page/endpoint (`/register`, `POST /api/v1/auth/register`) | `apps/frontend/src/app/router.tsx` (`/register`), `pages/RegisterPage.tsx`, `routes/api.php` (`auth.register`), `AuthController::register`, `config/auth.php` | PRD specifies controlled users/roles by admin/owner; public registration is not requested. **D (potentially risky if exposed)**. | Could allow unintended account creation if enabled. | **Mitigated by default:** registration disabled unless `ALLOW_REGISTRATION=true` (default false) and route has `throttle:register`. Keep disabled in production; use admin-created users. |
| X-002 | Demo/diagnostic endpoints (`/api/v1/ping`, `/demo`, `/admin-check`, `/tasks`, `/queue-test`) | `routes/api.php`, `DemoController.php`, `EnsureDemoEndpointsEnabled.php`, `config/app.php` | Not in PRD business scope. **B/D** (diagnostic). | Low risk but increases surface area. | **Mitigated by default:** gated behind `demo.enabled` (`DEMO_ENDPOINTS_ENABLED=false` default), `queue-test` also requires `can:settings.manage`; `admin-check` requires `can:users.view`. Keep disabled in production. |
| X-003 | System Status page | `apps/frontend/src/pages/SystemStatusPage.tsx`, router `/system` | Not requested by PRD. **C/D** operational aid. | Harmless read-only visibility. | Retain. |
| X-004 | Notifications center (polling) | `NotificationController.php`, `NotificationsPage.tsx`, `/api/v1/notifications`, `app/Support/NotificationService.php` | PRD asks for notifications/alerts (§17); implementation is a lightweight in-app/polling version. **A/C (PRD-supporting)**. | Useful; not real-time push. | Retain; covers required alert types. |
| X-005 | Bank reconciliation workspace (statements/lines/match/unmatch) | `BankReconciliationController.php`, `BankReconciliation*` models/migrations, `FinancePage.tsx`, routes `/bank-reconciliations*` | PRD requires cash/bank management; full assisted reconciliation is an extension. **C/D (useful extension)**. | Helpful; adds complexity. No auto-finalize found (F-007 respected). | Retain; document as extension. |
| X-006 | Idempotency keys/middleware and sync device/conflict plumbing | `Idempotency*` models/middleware/migration, `SyncController.php`, `sync_*` tables | PRD requires offline-first/safe sync; these are technical enablers. **B**. | Positive for integrity. | Retain. |
| X-007 | API token management endpoints (`/api/v1/tokens`) | `TokenController.php`, routes | PRD mentions auth but not token-management UI/API details. **B/D**. | Useful for integrations/testing; must be permission-controlled. | Retain with auth controls. |
| X-008 | Supplier refund module (separate refund transaction + reversal) | `SupplierRefundController.php`, `SupplierRefund` model/migration, `SupplierPaymentsPage.tsx`, accounting postings | PRD requires supplier returns/payables accuracy; owner approved Option C. **A/B**. | Positive; resolves accounting gap. | Retain. |
| X-009 | Commission module/UI (proportional on collection) | `Commission*` models/controller/service/page/routes, tests | PRD includes commissions (§13.4) but basis pending (BD-004). Implementation exists with documented narrow basis. **A (with blocked sign-off)**. | Useful but business-rule basis needs owner approval. | Retain code but require owner sign-off on basis/formula. |
| X-010 | Quotations module | `QuotationController.php`, `QuotationsPage.tsx`, quotation tables/routes | PRD focuses on orders/invoices; quotations not explicitly required in traced sections. **D**. | Low harm; may help sales workflow. | Retain if used; mark as non-PRD. |
| X-011 | Payment allocations/unapplied customer credit handling | `PaymentAllocation*`, `PaymentController` logic | PRD requires partial payments/credit balances/advances. **A/B**. | Positive. | Retain. |
| X-012 | Sales invoice cancel/void endpoint with reversal | `SalesInvoiceController::cancel`, route, tests | PRD requires auditable correction/reversal behavior; cancel endpoint is an implementation mechanism. **B**. | Positive integrity control. | Retain. |
| X-013 | Print endpoints for statements/invoices | `PrintController.php`, routes `/api/v1/print/*` | PRD requires printable/shareable docs/statements. **A/B**. | Positive. | Retain. |
| X-014 | Docker/infra/dev ergonomics and extra compose files | `infra/*`, `docker-compose*.yml` | Operational support. **B**. | No business-data impact. | Retain. |
| X-015 | 2026-12-08 report-gap closure endpoints (sales-returns/stock-movements/settlement-history) | `ReportController.php`, `routes/api.php`, `ReportsPage.tsx`, `ReportGapsTest.php` | PRD-supporting report coverage (R-059/R-060/R-062). **A**. | Positive; closes report gaps. | Retain. |

## Items not found (important negative result)
- No FBR/tax integration, no route optimization/telematics, no biometric/leave/payroll-tax engine, no AI forecasting, no loyalty/promotions engine found in routes/controllers.
- No Flutter mobile feature implementation added (mobile remains out of scope/placeholder).

## Harmful/unnecessary assessment
- **Potentially risky if misconfigured:** public registration (X-001) and demo endpoints (X-002) — both now default-disabled/gated.
- **No evidence of harmful business automation:** no automatic stock reservation (matches BD-007), no tax/FBR automation (matches BD-016), no repackaging automation (matches BD-015), no automatic bank match finalization (matches F-007).
- **No code deletions/modifications performed during this analysis.**