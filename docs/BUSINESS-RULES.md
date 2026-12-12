# Spice Route — Business Rules & Invariants

> Enforceable rules derived from the Spice Route PRD. Each rule has a stable ID
> so it can be referenced by code, tests and decisions. Rules marked
> **PENDING** depend on an open business decision and must not be implemented by
> assumption.

- **Source:** Spice Route PRD v1.0, §§5–29
- **Related:** [PRD Analysis](PRD-ANALYSIS.md) · [Open Decisions](OPEN-DECISIONS.md) ·
  [Database Design](DATABASE-DESIGN.md) · [API Architecture](API-ARCHITECTURE.md)
- **Enforcement:** domain services + database constraints + policies, never the
  client alone.

---

## 1. Access & Governance

| ID | Rule |
| :--- | :--- |
| **RBAC-001** | Every protected action is authorised on the backend by role/permission or policy. Hiding UI is never sufficient. |
| **RBAC-002** | A salesman can only access data for their own assigned trips, vehicle stock, customers and sales. |
| **RBAC-003** | A warehouse manager has no automatic access to financial records; finance requires explicit permission. |
| **RBAC-004** | Permission changes are audited (actor, target, before/after). |
| **RBAC-005** | System roles and system accounts used by automatic postings cannot be deleted or renamed into ambiguity. |
| **SET-001** | Business identity (name, address, phone, currency, timezone, document numbering) is configuration, not hardcoded. |
| **SET-002** | Currency is PKR and business timezone is Asia/Karachi for the initial deployment. |

---

## 2. Catalogue

| ID | Rule |
| :--- | :--- |
| **CAT-001** | Categories, units, packaging types and products are data-driven; no hardcoded category/unit lists. |
| **CAT-002** | Categories may nest; archiving a category must not orphan active products (reassign or block). |
| **CAT-003** | Each product has a base unit and one or more independently identifiable variants. |
| **CAT-004** | Variants are independently priced and independently stock-tracked. |
| **CAT-005** | A product cannot be sold or received without an active variant, base/stock unit and current price. |
| **CAT-006** | Price changes append history; they never overwrite the price used on a posted sale. |
| **CAT-007** | Cost price, minimum selling price and standard selling price are distinct values. |
| **CAT-008** | SKUs and product/variant references are unique. |
| **CAT-009** | Batch/expiry tracking is enabled per product when applicable (BD-002 Proposed). |
| **CAT-010** | Repackaging/conversion of stock is **PENDING (BD-015)**; no conversion workflow may be assumed. |

---

## 3. Inventory

| ID | Rule |
| :--- | :--- |
| **INV-001** | Every inventory movement has a transaction reference (source document type + ID). |
| **INV-002** | Inventory quantity is derived from an append-only ledger; it is never updated by an untracked balance write. |
| **INV-003** | Inventory cannot become negative unless an explicitly authorised, reasoned and audited exception is implemented. |
| **INV-004** | Warehouse and vehicle inventory are separately identifiable locations. |
| **INV-005** | Loading transfers stock from warehouse to vehicle/trip location as linked movements. |
| **INV-006** | Selling reduces the relevant vehicle/warehouse location, not a global pool. |
| **INV-007** | Sellable returns increase sellable stock; damaged and expired returns go to a non-sellable bucket and never become sellable. |
| **INV-008** | Adjustments require a reason and produce an audit record. |
| **INV-009** | Historical movements are never overwritten or deleted; corrections are new movements. |
| **INV-010** | Packaging variants remain independently identifiable down to the ledger. |
| **INV-011** | Stock valuation is reproducible from movements, cost and the agreed costing method (BD-001 Proposed: moving weighted average). |
| **INV-012** | Stock counts compare counted vs system quantity and post a reasoned adjustment, never a silent overwrite. |
| **INV-013** | Transfers, receipts, adjustments and sales post atomically with their movements. |
| **INV-014** | A movement's unit cost is the authoritative cost at posting time and is retained. |

---

## 4. Procurement & Suppliers

| ID | Rule |
| :--- | :--- |
| **PUR-001** | A purchase records supplier, receiving warehouse, lines, quantities, actual costs and purchase date. |
| **PUR-002** | Confirming a purchase increases stock, writes movements, updates cost history and posts financial entries in one transaction. |
| **PUR-003** | Purchase payment status is paid, partially paid or unpaid; `paid_amount` never exceeds `total`. |
| **PUR-004** | Supplier payables track outstanding balances (BD-011 **Confirmed**). |
| **PUR-005** | Purchase returns reference the original purchase where possible, reduce stock, record a reason and post the financial reversal. |
| **PUR-006** | There is no purchase-order approval chain or full procurement lifecycle in the initial release. |
| **PUR-007** | Supplier opening balances are posted as opening ledger entries, never edited silently into a running balance. |
| **PUR-008** | Supplier ledger/statements reconcile opening balance, purchases, purchase returns, payments and outstanding balance for the selected period. |

---

## 5. Sales & Customers

| ID | Rule |
| :--- | :--- |
| **SAL-001** | Every confirmed sale has a unique invoice reference. |
| **SAL-002** | Sale lines retain historical product name, unit price and cost snapshots. |
| **SAL-003** | Customer-specific pricing applies when configured; a manual price is always allowed but recorded. |
| **SAL-004** | Selling below the minimum price requires the override permission and a reason (BD-003 Proposed). |
| **SAL-005** | Partial payments and credit sales are supported; unpaid balances become receivables. |
| **SAL-006** | Payment status and delivery status are independent fields/transitions. |
| **SAL-007** | Returns reference the original sale whenever possible and record a reason. |
| **SAL-008** | Cancelling an invoice does not delete it; it creates an auditable cancellation and reverses stock/finance. |
| **SAL-009** | Customer balances must reconcile with sales, payments, returns and opening balances. |
| **SAL-010** | Credit limits are configurable and enforce a documented policy (BD-006 Proposed). |
| **SAL-011** | Order stock reservation and fulfilment stages are **PENDING (BD-007)**; do not assume when stock is reserved or released. |
| **SAL-012** | A sale cannot be posted for an inactive customer or inactive product/variant. |

---

## 6. Payments & Receivables

| ID | Rule |
| :--- | :--- |
| **PAY-001** | Payments reference the relevant invoice/customer and the method used. |
| **PAY-002** | Payment methods are configurable (BD-012 **Confirmed**); the initial set is Cash, Bank Transfer, Easypaisa, JazzCash and Other. |
| **PAY-003** | A payment is never recorded twice; duplicate submissions are idempotent. |
| **PAY-004** | Payment reversal creates a new auditable record; the original is retained. |
| **PAY-005** | Customer credit (receivable) remains distinguishable from money actually collected. |
| **PAY-006** | A payment allocation cannot exceed the invoice balance. |
| **PAY-007** | Payment verification is a distinct permissioned step where the workflow requires it. |
| **PAY-008** | Authorised administrators manage payment methods; a method referenced by a posted transaction cannot be deleted, only deactivated. |

---

## 7. Distribution, Trips & Loading

| ID | Rule |
| :--- | :--- |
| **TRIP-001** | Every trip has an identifiable operational record: warehouse, date, destinations, status and assigned salesmen. |
| **TRIP-002** | Every trip references its loading sheet. |
| **TRIP-003** | Multiple salesmen may share one vehicle and its stock. |
| **TRIP-004** | Every sale identifies the responsible salesman, even when stock is shared (BD-009 Proposed). |
| **TRIP-005** | A loading sheet is prepared and approved by the warehouse manager/authorised user; approval transfers stock warehouse → vehicle. |
| **TRIP-006** | No salesman acknowledgement is required for loaded stock (BD-008 **Confirmed**). |
| **TRIP-007** | Stock reconciliation accounts for every loaded quantity: sold, returned sellable, damaged, expired, missing. |
| **TRIP-008** | Unexplained discrepancies remain visible; they are never zeroed out silently. |
| **TRIP-009** | Trip expenses are separately identifiable from trip sales and stock. |
| **TRIP-010** | Settled trips are locked; later corrections are new documented events. |
| **TRIP-011** | Settlement approval follows the agreed authority (BD-014 Proposed). |
| **TRIP-012** | A trip cannot be settled while unexplained stock/cash discrepancies remain unresolved. |

---

## 8. Employees & Commission

| ID | Rule |
| :--- | :--- |
| **EMP-001** | Employees are recorded with identity, role, contact, joining date and compensation type. |
| **EMP-002** | Monthly salary records and daily wage records are distinct and traceable to periods/days. |
| **EMP-003** | Advances are tracked independently from salary and commission. |
| **EMP-004** | Commission is traceable to the originating sales transaction and rule. |
| **EMP-005** | Commission on credit sales is **PENDING (BD-004)**; do not calculate on invoiced or collected basis until decided. |
| **EMP-006** | Commission reversal/recalculation after returns follows BD-005 (Proposed). |
| **EMP-007** | Commission must be reviewed/approved before payment; paid commission is immutable. |
| **EMP-008** | Advanced payroll, biometric attendance, leave and appraisal are out of scope. |

---

## 9. Finance & Accounting

| ID | Rule |
| :--- | :--- |
| **FIN-001** | Every posted financial transaction is auditable. |
| **FIN-002** | Every journal entry balances: sum(debits) = sum(credits). Unbalanced entries are rejected. |
| **FIN-003** | Posted journal entries cannot be edited or deleted; corrections are reversing entries linked to the original. |
| **FIN-004** | Operational documents post their financial effect in the same database transaction as the stock/document change. |
| **FIN-005** | Customer and supplier balances reconcile with their ledgers. |
| **FIN-006** | Expenses reference an appropriate expense account and a paying cash/bank account. |
| **FIN-007** | Cash and bank balances reconcile with their transactions. |
| **FIN-008** | Customer credit is distinguishable from collected money; employee advances are tracked separately. |
| **FIN-009** | Opening balances are posted as opening journals, not edited into a running balance. |
| **FIN-010** | The chart of accounts and posting mappings are configuration; system accounts are protected. |
| **FIN-011** | Financial endpoints require finance/accounting permissions independent of operational roles. |
| **FIN-012** | Tax and FBR postings are **PENDING (BD-016)**; no tax logic may be assumed. |

---

## 10. Offline & Synchronisation

| ID | Rule |
| :--- | :--- |
| **SYNC-001** | Every offline transaction carries a unique client identifier. |
| **SYNC-002** | Retrying synchronisation must not duplicate transactions (idempotency). |
| **SYNC-003** | Server-side validation is mandatory for every synced item. |
| **SYNC-004** | Failed transactions remain recoverable and are never silently discarded. |
| **SYNC-005** | Conflicts are explicitly reported and preserved for resolution. |
| **SYNC-006** | Financial and inventory transactions are never silently overwritten by a later sync. |
| **SYNC-007** | The server is authoritative for stock and money; the client's cached state yields to server state on conflict. |
| **SYNC-008** | Shared vehicle stock across devices requires server-side concurrency validation (BD-017 Proposed; conflict policy BD-010 Proposed). |
| **SYNC-009** | Custom order requests never reduce inventory and only become sales after administrator approval and normal fulfilment. |
| **SYNC-010** | A device may only push data for the authenticated salesman's authorised scope. |

---

## 11. Audit & Data Integrity

| ID | Rule |
| :--- | :--- |
| **AUD-001** | Sensitive events are audited: product/price changes, inventory adjustments/transfers, loading approval, invoice create/cancel, payment create/reverse, balance adjustments, expense create/approve, commission changes, trip settlement, journal posting, permission changes. |
| **AUD-002** | An audit record includes actor, action, entity type/ID, timestamp, previous/new values where applicable, and reason where required. |
| **AUD-003** | Audit history is append-only and not editable through ordinary application paths. |
| **AUD-004** | Posted invoices, payments, movements, journals and settlements are immutable; changes create linked records. |
| **DAT-001** | Database foreign keys and unique constraints protect referential integrity and business references. |
| **DAT-002** | Money uses exact numeric types; quantities support the configured precision. |
| **DAT-003** | Stock and financial writes are transactional; a failure leaves no partial records. |
| **DAT-004** | Duplicate submissions are prevented at the API and database level. |
| **DAT-005** | Timestamps are stored consistently (UTC) and presented in Asia/Karachi. |
| **DAT-006** | Soft delete applies to master data only; ledgers and posted documents are never soft-deleted. |

---

## 12. Reporting & Success

| ID | Rule |
| :--- | :--- |
| **REP-001** | Reports read from authoritative, indexed data; they never invent or estimate figures. |
| **REP-002** | The owner must be able to answer the PRD §29 questions from real records: owned stock, location, cost, selling price, today's sales, distributor debt, stock/sales per salesman, returns, top performers, commission, collected vs outstanding, trip cost, gross profit, cash/bank, overall financial position. |
| **REP-003** | Gross profit uses the cost snapshot at sale time, not current cost. |
| **REP-004** | Exports and printed documents reflect the same figures as the screen. |

---

## 13. Enforcement Map

| Rule family | Primary enforcement |
| :--- | :--- |
| RBAC / SET | Permission middleware + policies + settings service |
| CAT | Form Requests + catalogue service + unique constraints |
| INV | Inventory service (transaction + locks) + append-only ledger + balance check |
| PUR / SAL / PAY | Document services (transaction) + status transition guards + unique references |
| TRIP | Trip/loading services + reconciliation calculator + settlement lock |
| EMP | Employee/commission services + immutable paid records |
| FIN | Accounting service (balance validation) + immutable posted entries |
| SYNC | Idempotency middleware + sync service + `client_uuid` unique keys + conflict records |
| AUD / DAT | Audit writer + DB constraints + no update/delete routes |

Automated tests must cover every rule that can fail: negative stock, duplicate
sync, unbalanced journal, over-allocation, cancelled-document reposting, shared
stock concurrency, and permission denial.

---

## 14. Pending Decision Guards

These rules are intentionally incomplete until the business decides:

| Rule area | Blocked by |
| :--- | :--- |
| Commission on credit sales | **BD-004 Pending** |
| Order stock reservation / fulfilment stage | **BD-007 Pending** |
| Repackaging/conversion workflow | **BD-015 Pending** |
| Tax and FBR postings | **BD-016 Pending** |

When a decision is made, update [OPEN-DECISIONS.md](OPEN-DECISIONS.md) first, then
this document, then the implementation and tests — in that order.
