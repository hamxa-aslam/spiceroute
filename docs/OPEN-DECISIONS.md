# Spice Route — Open Business Decisions

> The PRD explicitly forbids inventing business rules. This register is the single
> place where decisions are tracked, debated and resolved. **Pending** decisions
> block their dependent behaviour until the business owner decides.

- **Source:** Spice Route PRD §27 (17 decisions) plus implementation follow-ups
- **Related:** [PRD Analysis](PRD-ANALYSIS.md) · [Business Rules](BUSINESS-RULES.md) ·
  [Roadmap](DEVELOPMENT-ROADMAP.md)
- **Status values:** `Pending` · `Proposed` · `Confirmed` · `Rejected`
- **Last reviewed:** 2026-12-01 (BD-011 and BD-012 confirmed)

---

## 1. Rules of Engagement

1. **Pending means blocked.** No code, schema column, validation rule or UI may
   assume an answer to a Pending decision. Reserve space only if it cannot imply a
   behaviour.
2. **Proposed is not decided.** A recommendation may shape the design, but the
   business owner must confirm it before the dependent behaviour is considered
   complete.
3. **One change at a time.** Resolve the decision here, record the date, owner and
   rationale, then update the business rules and implementation with tests.
4. **Documented assumptions are allowed only with approval.** If work must
   continue, the assumption is recorded as `Proposed` with an explicit expiry and
   owner — never silently embedded.
5. **Reversibility.** Prefer designs that can accommodate either answer until the
   decision is made (e.g. store a limit without enforcing it).

---

## 2. Decision Register

| ID | Decision | Recommendation | Status | Blocks | Owner |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **BD-001** | Stock costing method | Moving weighted average | Proposed | Valuation, COGS, gross profit | Business owner |
| **BD-002** | Batch and expiry tracking | Configurable per product | Proposed | Receiving, expiry alerts, returns | Business owner |
| **BD-003** | Below-minimum selling price | Permission-based override with reason | Proposed | Sales pricing, approvals, audit | Business owner |
| **BD-004** | **Commission on credit sales** | Define whether commission is earned on invoiced or collected amount | **Pending** | Commission calculation, salesman earnings, payroll posting | Business owner |
| **BD-005** | Commission after returns | Reverse/recalculate affected commission | Proposed | Commission adjustments, settlement | Business owner |
| **BD-006** | Customer credit limits | Configurable limits | Proposed | Credit sale approval, receivables risk | Business owner |
| **BD-007** | **Order stock reservation** | Define reservation and fulfilment stages | **Pending** | Order lifecycle, stock availability, oversell prevention | Business owner |
| **BD-008** | Stock loading acknowledgement | No salesman approval required | **Confirmed** | Loading sheet completion | — |
| **BD-009** | Shared vehicle inventory | Shared trip inventory with individual sales attribution | Proposed | Van stock, multi-salesman trips, reconciliation | Business owner |
| **BD-010** | Offline inventory conflicts | Server validation and manual exception resolution | Proposed | Mobile sync conflict policy | Business owner |
| **BD-011** | Supplier payment tracking | Basic payable tracking: opening balances, purchases, supplier payments, purchase returns, outstanding balances, supplier ledger/statements | **Confirmed** | Purchase payments, supplier ledger, purchase returns | Business owner |
| **BD-012** | Payment methods | Cash, Bank Transfer, Easypaisa, JazzCash, Other; configurable by authorised administrators | **Confirmed** | Payments, receipts, reconciliation | Business owner |
| **BD-013** | Salary calculation | Basic salary and payment records | **Confirmed in principle** | Salary module scope | — |
| **BD-014** | Trip settlement approval | Warehouse manager/authorised administrator | Proposed | Settlement workflow, permissions | Business owner |
| **BD-015** | **Product repackaging** | Separate stock conversion workflow if needed | **Pending** | Catalogue, stock conversion, costing | Business owner |
| **BD-016** | **Tax and FBR requirements** | Excluded until confirmed | **Pending** | Invoicing, accounting, reporting | Business owner |
| **BD-017** | Multiple mobile devices sharing stock | Support shared stock with server-side concurrency validation | Proposed | Offline concurrency, conflict handling | Business owner |

---

## 3. Detail & Impact

### BD-001 — Stock costing method (Proposed)

- **Question:** Which costing method values inventory and COGS?
- **Recommendation:** Moving weighted average, recalculated on each receipt and
  snapshotted onto sale lines.
- **Impact if unresolved:** valuation reports, gross profit and cost snapshots
  cannot be finalised. The ledger can still store quantities and receipt costs.
- **Decision needed before:** inventory valuation and profitability reporting.

### BD-002 — Batch and expiry tracking (Proposed)

- **Question:** Must every product track batch/expiry, or only some?
- **Recommendation:** Configurable per product (`track_batch`, `track_expiry`).
- **Impact:** receiving, expiry alerts, return classification, mobile catalogue.
- **Decision needed before:** stock inward and expiry management ship.

### BD-003 — Below-minimum selling price (Proposed)

- **Question:** Can a salesman/admin sell below the minimum, and under what
  controls?
- **Recommendation:** Permission `sales.override_minimum_price` plus a mandatory
  reason, audited.
- **Impact:** sales validation, approvals, audit, commission base.

### BD-004 — Commission on credit sales (Pending) — **BLOCKED**

- **Question:** Is commission earned on the **invoiced** amount, or only on the
  **amount actually collected**?
- **Why it matters:** Determines when commission accrues, what happens on partial
  payments, and how returns/reversals adjust it.
- **Status:** Pending. Do not assume either basis.
- **Safe work that may proceed:** store rule configuration and sale/commission
  references; do not compute commission for credit sales.
- **Decision needed before:** commissions module, salesman earnings, payroll
  posting.

### BD-005 — Commission after returns (Proposed)

- **Question:** When a sale is returned, is commission reversed, recalculated or
  left untouched?
- **Recommendation:** Reverse/recalculate the affected commission and record the
  adjustment.
- **Impact:** commission settlement, employee ledger.

### BD-006 — Customer credit limits (Proposed)

- **Question:** Are credit limits enforced, warned or informational?
- **Recommendation:** Configurable limit per customer; block or require approval
  when exceeded.
- **Impact:** credit sales, receivables risk, order confirmation.

### BD-007 — Order stock reservation (Pending) — **BLOCKED**

- **Question:** At which stage is stock reserved, and when is it released or
  fulfilled?
- **Why it matters:** Determines availability, overselling, fulfilment and
  cancellation behaviour.
- **Status:** Pending. Do not implement reservation stages.
- **Safe work that may proceed:** orders and invoices as documents without
  reservation semantics.
- **Decision needed before:** order confirmation/fulfilment logic.

### BD-008 — Stock loading acknowledgement (Confirmed)

- Salesman approval of loaded stock is **not required**. Loading approval by the
  warehouse manager transfers stock to the vehicle.

### BD-009 — Shared vehicle inventory (Proposed)

- **Question:** How is stock shared when multiple salesmen ride one vehicle?
- **Recommendation:** Shared trip inventory with per-sale salesman attribution.
- **Impact:** stock deduction, reconciliation, commission attribution.

### BD-010 — Offline inventory conflicts (Proposed)

- **Question:** How are conflicting offline stock movements resolved?
- **Recommendation:** Server validation with a manual exception queue.
- **Impact:** mobile sync, conflict UI, stock integrity.
- **Note:** the architecture provides conflict storage regardless of the policy.

### BD-011 — Supplier payment tracking (Confirmed)

- **Decision:** Basic supplier payable tracking is included in the first release.
- **Scope:** supplier opening balances, purchase entries, supplier payments,
  purchase returns, outstanding balances, and supplier ledger/statements.
- **Out of scope:** a full purchase-order procurement lifecycle, approval chains
  and manufacturer procurement portals.
- **Impact:** purchase confirmation, supplier ledger, cash flow, payables reports.
- **Rules:** `PUR-004`, `PUR-007`, `PUR-008`, `PAY-006`.

### BD-012 — Payment methods (Confirmed)

- **Decision:** Payment methods are configurable in the first release.
- **Initial methods:** Cash, Bank Transfer, Easypaisa, JazzCash, Other.
- **Management:** authorised administrators may add, rename, reorder, activate or
  deactivate methods. A method in use by a posted transaction cannot be deleted.
- **Impact:** payment capture, receipts, reconciliation and reports.
- **Rules:** `PAY-002`, `PAY-008`.

### BD-013 — Salary calculation (Confirmed in principle)

- Basic salary and payment records are in scope; advanced payroll/tax is not.
- **Remaining detail:** exact deduction/advance handling to be confirmed during
  the employee phase.

### BD-014 — Trip settlement approval (Proposed)

- **Question:** Who may approve a trip settlement?
- **Recommendation:** Warehouse manager or an authorised administrator.
- **Impact:** settlement permissions and workflow.

### BD-015 — Product repackaging (Pending) — **BLOCKED**

- **Question:** Is there a stock conversion/repackaging workflow (e.g. bulk →
  retail packs)?
- **Status:** Pending. Do not add conversion tables, movements or UI.
- **Safe work that may proceed:** independent variants with pack sizes and stock
  units, without conversion semantics.
- **Decision needed before:** any repackaging feature.

### BD-016 — Tax and FBR requirements (Pending) — **BLOCKED**

- **Question:** Are sales tax/FBR fields and filings required?
- **Current recommendation:** excluded until confirmed.
- **Status:** Pending. Do not add tax columns, calculations or reports.
- **Decision needed before:** invoicing/accounting/reporting finalisation.

### BD-017 — Multiple mobile devices sharing stock (Proposed)

- **Question:** Can several devices operate against the same vehicle stock?
- **Recommendation:** Yes, with server-side concurrency validation.
- **Impact:** sync, locking, oversell prevention.

---

## 4. What Can Be Built Without Decisions

Safe foundation work that does not depend on any open decision:

- RBAC, users, roles, permissions, audit, settings.
- Categories, units, products, variants, warehouses, locations.
- Append-only inventory ledger with quantity and receipt cost.
- Customers, suppliers, employees, vehicles as master data.
- Document numbering and immutable posted-document patterns.
- Authentication, API conventions, offline idempotency primitives.
- Reporting infrastructure fed by real data (no speculative metrics).

Anything that depends on a Pending decision stays behind a feature gate until the
decision is recorded.

---

## 5. Resolution Log

Record every resolution here (newest first) and update the register, business
rules and implementation in the same change.

| Date | Decision | Resolution | Decided by | Notes |
| :--- | :--- | :--- | :--- | :--- |
| 2026-12-01 | BD-012 | Configurable payment methods, initial set Cash, Bank Transfer, Easypaisa, JazzCash, Other | Business owner | Authorised administrators manage methods. |
| 2026-12-01 | BD-011 | Basic supplier payable tracking in the first release | Business owner | Opening balances, purchases, payments, returns, balances and statements; no purchase-order lifecycle. |
| — | BD-008 | No salesman loading acknowledgement | PRD | Confirmed in source PRD. |
| — | BD-013 | Basic salary + payment records | PRD | Confirmed in principle; deduction detail later. |

### Resolution template

```
Date:
Decision ID:
Resolution (one sentence):
Rationale:
Impacted modules/rules:
Migration/API changes required:
Tests added:
Decided by:
```
