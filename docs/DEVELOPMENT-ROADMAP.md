# Spice Route — Development Roadmap

> Dependency-led delivery plan from the current foundation to a complete
> wholesale distribution ERP. Each phase has an explicit exit gate; dependent
> modules do not start until the gate passes.

- **Current milestone:** Phases 0–4 core complete · Phase 5/6 core complete · Phase 7 extended (reports/dashboard/exports/notifications/statements/financial reports) · Priority sales/inventory workflows added (quotations, sales orders, delivery status, payment verify/reverse, purchase returns, stock counts)
- **Scope note:** `apps/mobile` is **out of scope** for this execution. Do not modify, develop, or test Flutter/mobile; focus is Laravel backend + React frontend only.
- **Related:** [PRD Analysis](PRD-ANALYSIS.md) · [Open Decisions](OPEN-DECISIONS.md) ·
  [Business Rules](BUSINESS-RULES.md) · [System Architecture](SYSTEM-ARCHITECTURE.md)

---

## 1. Delivery Principles

1. **Vertical, validated milestones.** Ship a coherent slice with data model,
   API, UI, tests and docs — not a screen with no backend.
2. **Foundation before dependants.** Transactions and ledgers stabilise before
   reporting, mobile or settlement.
3. **No invented decisions.** Pending decisions (BD-004/007/015/016) block their
   features rather than being guessed.
4. **Every write is tested.** Inventory and finance paths require automated tests
   for invariants, idempotency and authorisation.
5. **No placeholder metrics or dead buttons.** If it is not real, it is visibly
   planned.
6. **Backend authority.** Frontend guards are UX only; permissions and validation
   live server-side.

---

## 2. Status at a Glance

| Phase | Scope | Status |
| :--- | :--- | :--- |
| **0** | Brand, design system, shell, documentation baseline | **Complete** |
| **1** | Platform foundation (auth, RBAC, settings, audit) | **Core complete** |
| **2** | Product & inventory foundation | **Core complete** |
| **3** | Customers & wholesale sales | **Core complete** |
| **4** | Employees & distribution | **Core complete** |
| **5** | Offline sync / field sales workflow | **Core backend complete**; mobile app out of scope |
| **6** | Finance & accounting | **Core complete** |
| **7** | Settlement & analytics | **Core complete** (dashboard, reports, CSV exports, print view, notifications) |

---

## 3. Phase 0 — Brand & Architecture Foundation (Complete)

**Delivered**

- Spice Route palette and tokens (`@theme`), typography, motion, reduced-motion.
- Brand mark and lockup; favicon and document metadata.
- Responsive app shell: collapsible ink sidebar, mobile drawer, top bar with
  Asia/Karachi date, footer.
- Authentication layout and branded login/register.
- Dashboard showing **real** API/DB/Redis status and an honest roadmap.
- System status page with health, queue and gate diagnostics.
- Reusable primitives: Button, Card, Badge, Input, Alert, Spinner, PageHeader.
- Backend rebrand (seeder admin `admin@spiceroute.dev`, gate domain, demo copy,
  tests).
- Documentation baseline: PRD analysis, architecture, database, API, business
  rules, open decisions, roadmap, design system.

**Exit gate (met)**

- Frontend lint, build and Vitest pass.
- Backend PHPUnit passes.
- No fake business metrics or unimplemented module links.
- Palette applied throughout; old template branding removed from the application.

---

## 4. Phase 1 — Platform Foundation (In Progress)

**Goal:** Make identity, permission and history trustworthy before any domain
data exists.

### 4.1 Authentication (Done)

- Sanctum SPA sessions + personal access tokens.
- Login, register (toggleable), logout, current user.
- Rate limiting, uniform failures, CSRF, CORS whitelist.
- Branded auth screens and protected routing.

### 4.2 RBAC (Complete)

- [x] `roles`, `permissions`, `role_has_permissions`, `model_has_roles` migrations/models.
- [x] Seeded Owner, Administrator, Warehouse Manager, Accountant, Salesman.
- [x] Seeded granular permissions in `PermissionCatalog` and default role matrix.
- [x] `Gate::before` + policies; backend allow/deny tests (`RbacApiTest`, `AuthorizationTest`).
- [x] RBAC API: `/users`, `/roles`, `/permissions`, `/audit-logs` with permission middleware.
- [x] Audit logging for user/role/permission changes; audit records append-only.
- [x] Owner-facing Users, Roles & permissions, Audit log screens; permission-aware nav/route gating.
- [x] Super-admin bootstrap on seed (production guarded by `SEED_DEFAULT_ADMIN`).
- [x] UX polish baseline: permission-aware nav/routes, role/user/permission admin screens, audit log screen, backend allow/deny tests.

### 4.3 Business settings & sequences (Complete)

- [x] usiness_settings, document_sequences, payment_methods migrations/models.
- [x] Seed defaults for PKR / Asia/Karachi and base document sequences.
- [x] Seed payment methods (BD-012 Confirmed): Cash, Bank Transfer, Easypaisa, JazzCash, Other.
- [x] Settings API: GET/PUT /api/v1/settings (settings.view/settings.manage).
- [x] Payment methods API: GET/POST/PATCH /api/v1/payment-methods (settings.view/settings.manage); no delete path.
- [x] Settings/payment-method changes audited.

### 4.4 Audit infrastructure (Complete)

- [x] Append-only udit_logs table/model (no updated_at, update/delete guarded).
- [x] AuditLogger service and GET /api/v1/audit-logs read API (udit.view).
- [x] Covered: auth login/register/logout, user/role/permission changes, settings and payment-method changes.
- [ ] Extend coverage to every future sensitive operation as modules land (ongoing rule).

### 4.5 Flutter shell (Complete)

- [x] Flutter scaffold in `apps/mobile` (android/ios).
- [x] Secure token storage (`flutter_secure_storage`), environment config (`AppConfig`), API client with Bearer token.
- [x] Auth flow: token login via `/api/v1/tokens`, profile via `/api/v1/auth/me`, logout via `/api/v1/tokens/current`.
- [x] App shell, connectivity indicator, honest empty home with feature stubs marked 'Coming soon'.
- [x] `flutter analyze` clean; `flutter test` passing.

**Exit gate (Satisfied 2026-12-02)**

- [x] RBAC enforced server-side with tests for each role boundary.
- [x] Audit observable for user/permission changes.
- [x] Settings and sequences usable by the admin.
- [x] Flutter app authenticates and shows an honest empty home.
- [x] Frontend/backend suites green; Flutter analyze/test green.

**Depends on:** Phase 0. **Decisions:** BD-012 confirmed for payment-method
settings. BD-011 is implemented with Phase 2 supplier/inventory work.

---

## 5. Phase 2 — Product & Inventory Foundation (Core Complete)

**Goal:** A trustworthy, append-only stock ledger with dynamic catalogue.

**Scope / status**

- [x] Units, products, variants, price history rows (cost/min/standard), basic product CRUD APIs.
- [x] Suppliers, warehouses, stock locations (warehouse/vehicle/damaged type modelled).
- [x] Purchases/receipts with costs, optional batch/expiry fields; atomic confirm creates inventory movements.
- [x] Inventory ledger (append-only movements), balances, transfers, adjustments (reasoned), movement/balance read APIs.
- [x] Authorisation per inventory/product/supplier/warehouse/purchase permission.
- [x] Supplier payables per **BD-011 Confirmed**: opening balances, purchases, supplier payments, ledger-derived outstanding balance. No full PO lifecycle.
- [x] Purchase returns: draft/confirm API, stock deduction movement, audit, frontend page.
- [x] Stock counts: draft/confirm API, system vs counted difference posts adjustment movements, audit, frontend page.
- [x] Supplier statement report endpoint and frontend report view.
- [ ] Category/image full CRUD, packaging polish.
- [ ] Costing policy finalization per **BD-001 Proposed** (moving weighted average currently implemented in isolated service; confirm before finalizing).
- [ ] Batch/expiry behavior per **BD-002 Proposed** (fields stored; enforcement/alerts gated).
- [ ] Repackaging **BD-015 Pending**.

**Exit gate (Core satisfied 2026-12-02)**

- [x] Receive, transfer and adjust stock; every movement has a reference.
- [x] Valuation reproducible for implemented flow; no negative stock; no overwritten history.
- [x] Authorisation per inventory permission.
- [x] Tests: atomic receipt, oversell prevention, transfer symmetry, adjustment audit; BD-011 payable balance test.

**Depends on:** Phase 1. **Gated:** repackaging (**BD-015 Pending**).

---

## 6. Phase 3 — Customers & Wholesale Sales (Core Complete)

**Goal:** Quote-to-cash for direct wholesale with accurate receivables.

**Scope / status**

- [x] Customers (type/distributor/credit_limit/opening_balance) with ledger-derived outstanding balance.
- [x] Sales invoices with line snapshots (product name, unit price, cost snapshot, discount, override reason).
- [x] Confirm flow deducts stock atomically; no negative stock; BD-007 respected (no reservation semantics).
- [x] Partial payments, credit sales, payment allocations, invoice paid/balance/payment status updates.
- [x] Sales returns with condition classification; sellable returns restock inventory.
- [x] BD-003 proposed controls: below-minimum price requires permission and reason.
- [x] BD-006 proposed: credit limit stored and enforced when configured.
- [x] Quotations: draft/send/accept/reject/expire, convert to sales order, audited; frontend page.
- [x] Sales orders: draft/confirm/cancel, delivery status updates, no stock reservation (BD-007 pending), audited; frontend page.
- [x] Delivery workflow: invoice and sales order delivery status endpoints with audit; frontend actions.
- [x] Payment verification/reversal: pending->verified confirms allocations; reversal rolls back confirmed allocations and marks payment reversed with reason; audited.
- [x] Customer/supplier statement report endpoints and frontend report views.
- [x] Customer pricing rules: per-customer/per-variant CRUD + resolve endpoint; sales document pricing auto-resolves (2026-12-03, PhaseEightRemainingTest).
- [x] Richer printable statements/invoices/delivery notes: backend print endpoints + Blade views for invoice, delivery note, customer statement, supplier statement; frontend print actions (2026-12-03).
- [ ] Full payment method-specific verification workflows (beyond current verify/reverse/status flow).

**Exit gate (Core satisfied 2026-12-02)**

- [x] Create -> sell -> collect -> return.
- [x] No negative stock, no overwritten history, no line without price/cost snapshot.
- [x] Receivables match ledger.
- [x] Tests: credit sale, partial payment, oversell prevention, return stock/cost, immutable line snapshots.

---

## 7. Phase 4 — Employees & Distribution

**Goal:** Load, sell and reconcile van stock with individual attribution.

**Scope**

- Employees, advances, monthly salary, daily wages, commission rules.
- Vehicles, trips, dynamic salesman assignment, destinations.
- Loading sheets, approval, warehouse → vehicle transfer.
- Trip returns, sellable/damaged/expired classification, reconciliation.
- Commission calculation per **BD-004/BD-005**; settlement approver **BD-014**.

**Exit gate**

- Multiple salesmen share a vehicle with per-sale attribution (**BD-009**).
- Loading approval moves stock; no salesman acknowledgement required (BD-008).
- Every loaded unit is reconciled; discrepancies visible.
- Tests: shared stock concurrency, reconciliation totals, settlement locking.

**Depends on:** Phases 2–3. **Gated:** **BD-004 Pending**, BD-005, BD-014.

---

## 8. Phase 5 — Offline Sync & Mobile Workflow (Core Complete)

**Goal:** Offline-first salesman app that syncs safely.

**Scope / status**

- [x] Sync infrastructure: `sync_devices`, `sync_batches`, `sync_conflicts`, `idempotency_keys` tables/models.
- [x] Device registration, batch push, pull cursor endpoint, conflict listing/resolution endpoints.
- [x] Idempotency: `Idempotency-Key` middleware + batch_uuid dedupe; duplicate client_uuid items reported, not duplicated.
- [x] BD-010 proposed respected conservatively: conflicts surfaced as unresolved records, never silently discarded; explicit resolution required.
- [ ] Full mobile offline DB/outbox/sync engine in Flutter; full operational entity push/pull mapping.
- [ ] Full order/payment offline flow end-to-end on device; per-salesman server-side sync authorization hardening; BD-017 shared-stock race tests.

**Exit gate (Partial - core verified 2026-12-02)**

- [x] Duplicate retries do not duplicate sync batches/items; idempotency replay verified.
- [x] Conflicts surfaced and recoverable via resolution endpoint; audited.
- [ ] Full offline order/payment flow and BD-017 race coverage remain.

---

## 9. Phase 6 — Finance & Accounting (Core Complete)

**Goal:** Double-entry books that reconcile with operations.

**Scope / status**

- [x] Accounts, journal entries/lines, cash/bank accounts, expenses, account transfers schema + APIs.
- [x] `JournalService` enforces balanced atomic posting; posted/reversed entries immutable (model guards + reversal flow).
- [x] Reversal creates linked mirrored entry and marks original reversed.
- [x] Expense pay and account transfer post balanced journals automatically.
- [x] Permissions enforced (`accounting.*`, `finance.*`, `expenses.*`).
- [x] Financial reports: trial balance, profit & loss, balance sheet, cash/bank report endpoints (`accounting.view`) and frontend report views.
- [x] Statements: customer and supplier statement endpoints with opening/invoices-purchases/returns/payments/closing.
- [ ] **Partially implemented:** operational-event journal auto-posting added for sales invoice confirm, payment create-confirm/verify/reverse, sales return confirm, purchase confirm, purchase return confirm via `AccountingPostingService` (idempotent `[auto:*]` memos, conservative account-mapping; skips with warning when required mapped accounts missing). Remaining: salaries/commissions/settlements/receipts module integration and any uncovered operational events; BD-004/BD-016 still blocked. (2026-12-03)
- [x] Receivables/payables reconciliation drilldowns (`reports.receivables-drilldown`, `reports.payables-drilldown`) with frontend report entries. (2026-12-03)
- [x] Opening journal posting workflow (`POST /api/v1/accounting/opening-journal`) and period close controls (`period-status`, `period-close`, `period-open`; `JournalService` blocks posting on/before `accounting.period_closed_through`). (2026-12-03)
- [ ] BD-016 tax/FBR blocked - no tax assumptions implemented.

**Exit gate (Partial - core verified 2026-12-02)**

- [x] Balanced journal posting atomic; unbalanced rejected.
- [x] Posted entries cannot be edited/deleted; reversals linked.
- [x] Basic expense/transfer postings produce balanced journals; financial endpoints permission-protected.
- [ ] Full reconciliation reports, all automatic postings, and concurrent posting stress coverage remain.

---

## 10. Phase 7 — Settlement & Analytics (Core Complete)

**Goal:** Close the loop and answer the owner's questions.

**Scope / status**

- [x] Trip settlement record/approval/lock implemented in Phase 4 core (audit retained).
- [x] Real-data report endpoints: dashboard, sales, inventory, receivables, payables, profitability, employees, trips (`reports.view`).
- [x] Statements: customer and supplier statements (`reports.view`).
- [x] Financial reporting: trial balance, profit & loss, balance sheet, cash/bank (`accounting.view`).
- [x] Executive dashboard UI with live ledger-derived metrics and PRD success-question answers (React frontend).
- [x] CSV exports for supported operational reports (`reports.export`).
- [x] Printables: report print view (`window.print()`) plus dedicated print endpoints/Blade views for sales invoice, delivery note, customer statement, supplier statement; frontend print actions. (2026-12-03)
- [x] Notifications endpoint/UI for low/out-of-stock, outstanding balances, pending expense action; BD-004 commission-ready notification explicitly blocked.
- [ ] Full PRD A26 end-to-end acceptance pass across every module/workflow; some PRD areas remain partial outside Phase 7 core (see gaps below).

**Exit gate (Core satisfied 2026-12-02; full PRD acceptance pending)**

- [x] Key dashboard/report numbers derived from real ledger data; no placeholder metrics in implemented endpoints/screens.
- [x] Settled trips locked with audit history (Phase 4).
- [x] Report endpoints permission-protected; export endpoint requires `reports.export`.
- [x] Frontend dashboard/reports/notifications implemented in existing React/TanStack Query/Tailwind stack; lint/test/build pass.
- [ ] Full PRD acceptance remains incomplete where modules/workflows are partial or blocked by pending decisions.

---

## 11. Cross-Phase Quality Gates

Every phase must satisfy:

- [ ] Migrations additive, reversible and applied in dependency order.
- [ ] Domain writes use transactions and locks; invariants tested.
- [ ] Permissions enforced server-side with allow/deny tests.
- [ ] Idempotency respected for external/offline writes.
- [ ] Audit events written for sensitive operations.
- [ ] API documented (endpoint, permission, errors, examples).
- [ ] Frontend states: loading, empty, error, unauthorised.
- [ ] Accessibility: keyboard, focus, labels, status not colour-only.
- [ ] `php artisan test`, `npm run test`, `npm run lint`, `npm run build` pass.
- [ ] No fake data, dead controls or out-of-scope modules.
- [ ] Decision gates honoured (Pending = not implemented).

---

## 12. Risk Register

| Risk | Impact | Mitigation |
| :--- | :--- | :--- |
| Pending decisions block commissions/reservation/tax | Schedule slip | Keep safe foundation work parallel; resolve decisions early with owner. |
| Inventory/finance divergence | Incorrect books | Single transactional service per event; reconciliation tests. |
| Offline duplicates/conflicts | Double sales or lost orders | client UUID idempotency + conflict queue + replay tests. |
| Shared vehicle stock races | Overselling | Row locks/conditional updates + concurrency tests. |
| Scope creep (POs, manufacturing, GPS, HR) | Delivery risk | PRD §22 out-of-scope list; no module without roadmap approval. |
| Costing changes retroactively | Wrong profit | Snapshot costs on sale lines; never rewrite history. |
| Reporting load on live tables | Slow UI | Derived/read models, indexes, queued exports. |
| Role leakage | Data exposure | Policies + deny tests; finance permissions separate. |
| Mobile data loss | Lost field sales | Outbox persistence, recoverable failures, server acknowledgement. |

---

## 13. Definition of Done (per feature)

1. Business rule IDs identified and covered by tests.
2. Data model + migration (additive) reviewed.
3. API endpoint(s) with validation, permission, idempotency and error shape.
4. UI with real states and permission-aware navigation; no placeholders.
5. Audit events for sensitive actions.
6. Documentation updated (API, rules, decisions if resolved).
7. Automated tests pass; manual happy-path verified.
8. No unresolved Pending decision is silently assumed.

---

## 14. Immediate Next Step

Phase 7 core reporting/dashboard/exports/notifications are implemented within backend+frontend scope. Remaining-pass work (2026-12-03) closed additional gaps: search/selectors, category CRUD + product image management, customer pricing rules, dedicated payments/sales invoice management UI, printable invoice/delivery note/statements, operational auto-posting for key sale/payment/purchase/return events, receivables/payables drilldowns, and period close/opening journal controls.

**Remaining in-scope gaps / follow-up:**
- **Full PRD end-to-end acceptance pass** across every module/workflow; some PRD areas remain partial/blocked.
- **Payment method-specific verification workflows** beyond current verify/reverse/status flow.
- **Full automatic posting coverage** for remaining operational events (salaries, commissions, settlements, receipts module integration as applicable); no BD-004/BD-016 assumptions.
- **PostgreSQL migration/application verification** - not verified in this environment (no local Postgres service/psql/docker; prior `php artisan migrate --force` failed connection refused at `127.0.0.1:5432`, DB `thinkcode`). Do not claim PostgreSQL verification.
- **Blocked decisions:** BD-004 commission-on-credit-sales (no computation/commission-ready notifications); BD-007 reservation/fulfilment; BD-015 repackaging; BD-016 tax/FBR. BD-001/002/003/005/006/009/010/014/017 remain proposed/guarded as documented.
- **Mobile out of scope:** `apps/mobile` must not be modified, developed, or tested.

**Verification evidence (2026-12-03):**
- Backend Pint: `php vendor/bin/pint --dirty --format=txt` - dirty files fixed.
- Backend tests: `php artisan test` - **76 passed, 459 assertions** (includes `PhaseEightRemainingTest` covering pricing rules, category/image CRUD, print endpoints, drilldowns, auto-posting/reversals, period close/opening journal).
- Frontend lint: `npm run lint` - clean.
- Frontend build: `npm run build` - passed (TS build + Vite production build).
- PostgreSQL: **NOT VERIFIED** (environment unavailable; connection refused at `127.0.0.1:5432`).
