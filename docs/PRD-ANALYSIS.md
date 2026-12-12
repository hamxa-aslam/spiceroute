# Spice Route — PRD Analysis

> Structured analysis of the authoritative Spice Route Product Requirements
> Document. It translates business intent into engineering scope, surfaces
> assumptions, and records what must **not** be invented.

- **Product:** Spice Route — Wholesale Distribution Management System (WDMS)
- **Document type:** Engineering analysis of PRD v1.0 (29 sections)
- **Status:** Foundation milestone complete; domain modules planned
- **Currency / timezone:** PKR · Asia/Karachi
- **Related documents:** [Business Rules](BUSINESS-RULES.md) ·
  [Open Decisions](OPEN-DECISIONS.md) · [System Architecture](SYSTEM-ARCHITECTURE.md) ·
  [Database Design](DATABASE-DESIGN.md) · [API Architecture](API-ARCHITECTURE.md) ·
  [Roadmap](DEVELOPMENT-ROADMAP.md)

---

## 1. Executive Summary

Spice Route is an ERP for a wholesale food distributor that buys finished goods
from manufacturers and sells through two channels:

1. **Direct wholesale** — negotiated sales to distributors and bulk customers.
2. **Field sales / van distribution** — salesmen load stock onto vehicles, sell
   on route, collect payment, and return unsold or damaged stock.

The product spans catalogue, multi-warehouse inventory, customers and pricing,
sales and receivables, vehicles and trips, employees and commissions, full
double-entry finance, reporting, and an offline-first Flutter app for salesmen.
The backend is the authoritative source of truth for every synchronised
transaction.

The core promise is traceability: every crate, rupee and route must be
accounted for, with immutable inventory movements, balanced journals and an
audit trail that answers the owner's operational questions without spreadsheets.

---

## 2. Business Context

- The business stocks pickles (achar) in multiple sizes and packaging, spices
  and seasoning, cooking oils and liquids, and other packaged/unpackaged goods.
- Products, categories, units, packaging and prices are **dynamic** — the system
  must not hardcode them.
- Product volume is high ("thousands of products") with many variants per
  product, so listings must be paginated and search-indexed.
- Operations are multi-warehouse and multi-vehicle, with stock that must be
  separately identifiable by location.
- The initial deployment is Pakistan-only, in PKR, on Asia/Karachi, with
  Pakistani phone formats. Urdu localisation is a later consideration.

### Explicitly out of scope for the initial release

Full purchase-order lifecycle, manufacturer procurement portal, manufacturing
and production planning, raw-material inventory, recipes, factory management,
live GPS fleet tracking, automated route optimisation, telematics, fuel
automation, navigation integration, advanced HR (biometrics, leave, appraisal,
advanced payroll), automated promotions/loyalty/dynamic pricing, AI forecasting,
and any unapproved external integration (FBR, payment gateways, accounting,
manufacturer or logistics platforms).

---

## 3. Applications

| Application | Stack | Responsibility |
| :--- | :--- | :--- |
| **Administration web app** | React 19 + TypeScript + Vite | Central control panel for every back-office domain. |
| **Backend API** | Laravel 13 (PHP 8.3+) | Business logic, auth, inventory/finance processing, sync, reporting, audit, queues. Authoritative. |
| **Salesman mobile app** | Flutter (Android) | Catalogue, assigned inventory, cart, orders, payments, delivery status, custom requests, GPS capture, offline sync, commission view. |

The Flutter app must remain useful offline. It stores data locally, queues
outbox transactions with client-generated identifiers, and synchronises when
connectivity returns. The server validates everything and resolves conflicts
explicitly.

---

## 4. Users, Roles & Permissions

RBAC is mandatory and **enforced by the backend** — frontend hiding is a UX
convenience, never a control.

| Role | Primary responsibilities |
| :--- | :--- |
| **Business Owner / Super Administrator** | Full system, users/roles, products/pricing, warehouses, parties, sensitive inventory approvals, wholesale orders, trips/loading, employees/commissions, finance, reports, settings. |
| **Administrator** | Daily operations with owner-assigned permissions: products, customers, distributor orders, inventory, trips, employee/vehicle assignment, sales review, expenses, authorised finance. |
| **Warehouse Manager** | Physical inventory: stock view, inward, loading sheets, vehicle assignment, transfers, returned stock verification, damage/expiry, authorised adjustments, movement history. **No automatic finance access.** |
| **Accountant / Finance Manager** | Customer/supplier ledgers, payments/receipts, cash/bank, expenses, employee financial transactions, trip settlement review, accounting entries, financial reports. |
| **Salesman** | Mobile-only scope: assigned trip/vehicle/inventory, catalogue, orders, customer registration, payments, delivery status, custom requests, personal sales/commission/profile. **Only their authorised data.** |

### Permission granularity (examples from the PRD, not exhaustive)

`products.view`, `products.create`, `products.update`, `inventory.view`,
`inventory.adjust`, `inventory.transfer`, `trips.create`, `trips.approve`,
`trips.settle`, `sales.create`, `sales.discount`,
`sales.override_minimum_price`, `payments.create`, `payments.verify`,
`expenses.create`, `expenses.approve`, `finance.view`, `accounting.view`,
`employees.manage`, `commissions.manage`, `reports.view`.

Permissions should be data-driven (roles ⇄ permissions) so the owner can
reconfigure them, with server-side policies/gates on every protected action.

---

## 5. Functional Domains

### 5.1 Product & Catalogue

- Nested categories with create/edit/archive.
- Products with dynamic base units, multiple variants, packaging quantities and
  stock units; variants are independently identifiable and priced.
- Price history, cost prices, minimum selling price and standard selling price.
- Product images and details (mobile catalogue).
- No hardcoded categories, units or packaging types.

### 5.2 Suppliers & Stock Inward

- Supplier records.
- Receive stock against a supplier with products, variants, quantities, actual
  purchase costs, optional invoice reference, purchase date, and batch/expiry
  where applicable.
- On confirmation: inventory increases, movements are recorded, cost history is
  updated, supplier purchase history is retained, and financial entries are
  generated per the configured payment method.
- Payment status: paid, partially paid, unpaid. Basic supplier payable tracking
  (opening balances, purchases, payments, returns, outstanding balances and
  statements) is included under BD-011 Confirmed. No purchase-order approval
  chain or full procurement lifecycle.

### 5.3 Inventory

- Multi-warehouse stock with separate warehouse and vehicle locations.
- Append-only inventory ledger; every movement has a transaction reference.
- Stock inward, transfers, adjustments (with reasons), stock counts and expiry
  management.
- Negative inventory is prohibited unless an explicitly authorised exception is
  implemented.
- Historical movements are never overwritten.

### 5.4 Customers & Distributors

- Customer and distributor records, types and customer-specific pricing.
- Customer ledger and outstanding balances.
- Credit limits (BD-006), credit sales producing receivables, statements.

### 5.5 Wholesale Sales

- Distributor orders and sales invoices; pricing loaded from customer rules with
  manual price support.
- Partial payments, credit sales, payment/delivery status tracked separately.
- Sales returns referencing the original sale; historical price and cost
  snapshots retained.
- Unique invoice references; below-minimum-price override is permission-based
  with a reason (BD-003).

### 5.6 Vehicles, Trips & Loading Sheets

- Vehicles, trips, destinations and dynamic salesman assignment (multiple
  salesmen may share one vehicle).
- Loading sheet prepared/approved by the warehouse manager; approval transfers
  stock from warehouse to vehicle/trip inventory.
- No salesman acknowledgement of loading is required (BD-008 confirmed).
- Shared vehicle inventory with individual sales attribution (BD-009 proposed).

### 5.7 Salesman Mobile App

- Assigned trip/vehicle/inventory, catalogue with images, cart and order
  creation, customer creation, invoices, payment recording (full/partial/credit),
  delivery status, custom order requests, GPS capture, commission/sales summary,
  profile.
- Offline-first with an outbox, idempotent sync and explicit conflict reporting.
- Custom requests never reduce inventory and are reviewed by an administrator.

### 5.8 Employees, Commissions & Payroll (basic)

- Employee records, assignment to trips, monthly salary records, daily wages,
  advances, and product-specific commissions traceable to invoices.
- Salary calculation: basic salary and payment records (BD-013 confirmed in
  principle). Advanced payroll/tax is out of scope.

### 5.9 Finance & Accounting

- Chart of accounts, journal entries, general ledger, trial balance, P&L,
  balance sheet.
- Automatic journal posting for operational transactions; journals must balance.
- Cash and bank accounts, receipts, payments, expenses tied to accounts.
- Customer receivables, supplier payables, employee advances, salary/commission
  payments.
- Posted entries are immutable; balances must reconcile with ledgers.

### 5.10 Trip Settlement & Reconciliation

- Verify returned stock, classify damaged/expired vs sellable, reconcile cash,
  sales, payments and credit, record trip expenses, calculate profitability,
  settle the trip with approval (BD-014) and retain audit history.
- Settled trips are not silently modified.

### 5.11 Reports & Analytics

- Sales, inventory, employee performance, profitability, receivables/payables,
  cash/bank, trip cost, executive dashboard, export and print.
- Answers the PRD §29 success questions (owned stock, location, cost, price,
  today's sales, distributor debt, stock/sales per salesman, returns, top
  performers, commission, collected vs outstanding, trip cost, gross profit,
  cash/bank, overall financial position).

### 5.12 Notifications, Audit & Settings

- In-app notifications/alerts (low stock, outstanding balances, pending payment
  verification, commission ready). Push is a later consideration.
- Immutable audit trail: user, action, entity type/ID, timestamp, previous/new
  values, reason where required. Covers products, prices, inventory, transfers,
  loading approval, invoices/cancellations, payments/reversals, balance
  adjustments, expenses, commissions, settlements, journal posting, permission
  changes.
- Configurable business settings (identity, financial defaults, payment methods).
  Payment methods are confirmed (BD-012): Cash, Bank Transfer, Easypaisa,
  JazzCash and Other, managed by authorised administrators.

---

## 6. Critical Workflows

1. **Product creation** — category → product → base unit → variants → packaging →
   stock units → cost/min/standard prices → available for inventory.
2. **Stock purchase & receipt** — supplier → products/quantities/costs →
   optional invoice/batch/expiry → confirm → inventory ↑, movements, cost
   history, purchase record, financial entries.
3. **Direct distributor sale** — customer → order → pricing → final price →
   totals → confirm → delivery → invoice posted → inventory updated at the
   fulfilment stage → payment → ledger → journals.
4. **Daily van sale** — trip → warehouse/vehicle/salesmen/destinations → loading
   sheet → approve → stock to vehicle → salesmen sell/collect → sync → return →
   verify stock → classify damage/expiry → reconcile finance/expenses/commission
   → settle trip.
5. **Custom product request** — salesman records demand offline → sync →
   administrator reviews/approves/rejects/modifies → optional conversion to order
   → normal fulfilment.
6. **Commission settlement** — sales recorded → commission calculated → returns
   applied → review → approve → pay → employee financial records updated.

---

## 7. Business Invariants

The PRD's foundational rules are expanded and given stable identifiers in
[BUSINESS-RULES.md](BUSINESS-RULES.md). Summary:

- Every inventory movement has a transaction reference; no negative stock; no
  overwriting history; warehouse and vehicle stock are distinct.
- Every sale has a unique invoice reference with historical price/cost snapshots;
  payment and delivery status are separate; returns reference the original sale.
- Every posted journal is auditable, balanced and immutable; payments are not
  duplicated; balances reconcile with ledgers.
- Every trip references a loading sheet; every sale identifies its salesman;
  reconciliation accounts for all loaded stock; settled trips are locked.
- Offline transactions use unique client identifiers; retries are idempotent;
  the server validates; conflicts are reported, never silently overwritten.

---

## 8. Non-Functional Requirements

| Area | Requirement |
| :--- | :--- |
| **Performance** | Pagination, indexed search, efficient inventory/report queries, optimised mobile sync, background jobs for expensive work. |
| **Scalability** | More warehouses, employees, vehicles, cities/territories, products and transactions without redesign. |
| **Reliability** | Transactional finance, atomic inventory, duplicate-submission prevention, no partial records, safe job retries. |
| **Security** | RBAC, backend enforcement, secure auth, validation, rate limiting, secure uploads, audit logging, protected finance endpoints, secure mobile credential storage. |
| **Data integrity** | FKs, unique identifiers, referential integrity, transactional stock, balanced journals, immutable posted history. |
| **Usability** | Clear navigation, responsive layouts, searchable/filterable/paginated tables, confirmations for sensitive actions, clear statuses, printable documents; fast mobile operations. |
| **Localisation** | PKR, Asia/Karachi, Pakistani formats, configurable business info; Urdu later. |

---

## 9. Navigation Target

The PRD's recommended admin navigation (Dashboard; Products → Categories/
Products/Variants/Units/Price History; Inventory → Overview/Warehouses/Inward/
Transfers/Adjustments/Counts/Ledger/Expiry; Suppliers; Customers → List/
Distributors/Ledger; Sales → Orders/Invoices/Returns/Payments; Distribution →
Vehicles/Trips/Loading Sheets/Settlement; Employees → List/Salary/Daily Wages/
Commissions/Advances; Finance → Overview/Cash/Bank/Expenses/Receipts/Payments;
Accounting → CoA/Journals/GL/Trial Balance/P&L/Balance Sheet; Reports; Users &
Permissions; Settings) must **respect the user's permissions**.

The mobile target navigation is Home, Products, Orders, Customers, Commission,
Profile, with trip and sync status prominent on Home.

---

## 10. Delivery Priorities

The PRD mandates dependency order, not screen-by-screen delivery. The phases are
reproduced and expanded in [DEVELOPMENT-ROADMAP.md](DEVELOPMENT-ROADMAP.md):

1. Platform foundation (API, web, Flutter shells, Docker, auth, users/roles,
   permissions, settings, audit).
2. Product & inventory foundation.
3. Customers & wholesale sales.
4. Employees & distribution.
5. Field sales mobile app.
6. Finance & accounting.
7. Settlement & analytics.

Phases may overlap where dependencies allow, but transaction and data models
must be stable before dependants are built.

---

## 11. Acceptance Criteria (initial product)

The release is incomplete until these work end-to-end:

- **Product/inventory:** dynamic categories and units, multi-variant products,
  supplier receipts, transfers, ledger for every movement, reproducible
  valuation.
- **Wholesale sales:** distributor orders, customer pricing, manual prices,
  partial payments, accurate credit, invoices, reconciling statements.
- **Field sales:** loading sheets transfer stock to vehicles, multiple salesmen
  share a vehicle, offline orders/payments, duplicate sync prevented, individual
  attribution retained.
- **Returns/settlement:** unsold returns, damaged/expired separated, discrepancies
  identified, trip expenses, reconciled sales/payments/credit, trip profitability,
  retained audit history.
- **Employees:** monthly salary, daily wages, product commissions traceable to
  invoices, payments/advances.
- **Accounting:** accurate customer/supplier ledgers, reconciled cash/bank,
  balanced automatic journals, financial statements, immutable posted entries.
- **Security/audit:** backend-enforced permissions, protected finance, audited
  sensitive actions, safe duplicate handling, no inconsistent partial records.

---

## 12. Analysis Findings & Implementation Implications

### 12.1 Decisions that must not be invented

Four business decisions are **Pending** and block their specific behaviour:
**BD-004** (commission on credit sales), **BD-007** (order stock reservation),
**BD-015** (product repackaging), **BD-016** (tax/FBR). They are tracked in
[OPEN-DECISIONS.md](OPEN-DECISIONS.md). No code may assume an answer for them.
The remaining decisions are Proposed/Confirmed and may inform design, but should
still be validated with the business owner.

### 12.2 Architectural implications

- The **inventory ledger and journal are append-only** ledgers. Balance columns,
  if cached, are derived and rebuildable.
- Money and quantities need exact numeric types; no floating-point arithmetic.
- Every external write needs an **idempotency key** (offline client UUID or API
  request key) to make retries safe.
- Inventory and financial writes must run inside **database transactions** with
  row-level locking for shared vehicle stock.
- Costing must retain **historical cost snapshots** on sale lines, independent of
  later cost changes.
- Permissions are server-side policies, seeded and configurable; the frontend
  receives capabilities only for UX.
- Audit records are append-only and excluded from ordinary edit/delete paths.
- Mobile sync needs a **push/pull protocol** with server cursors, conflict
  responses and recoverable failures.
- Reporting should read from indexed, derived tables/views — not recompute the
  entire ledger per request.

### 12.3 Scope discipline

- Do not build purchase-order approval chains, manufacturing, GPS tracking,
  route optimisation, advanced HR/payroll, promotions, forecasting or external
  integrations.
- Do not add ERP modules beyond the current approved milestone. The foundation
  milestone intentionally exposes only verified platform capabilities.
- Do not present demonstration or placeholder data as business metrics.

### 12.4 Traceability

| PRD area | Analysis section | Downstream document |
| :--- | :--- | :--- |
| §3 Applications | 3 | System Architecture |
| §4 Roles/permissions | 4 | System Architecture, Business Rules |
| §5–19 Domains | 5–6 | Database Design, API Architecture, Roadmap |
| §20 Invariants | 7 | Business Rules |
| §21 NFRs | 8 | System Architecture |
| §22 Out of scope | 2 | Roadmap |
| §23 Navigation | 9 | Roadmap |
| §25 Priorities | 10 | Roadmap |
| §26 Acceptance | 11 | Roadmap |
| §27 Decisions | 12.1 | Open Decisions |
| §28 Agent rules | 12 | Business Rules, Roadmap |
| §29 Success | 5.11 | Roadmap |

---

## 13. Current Implementation Status

**Delivered (foundation milestone):**

- Laravel 13 API with Sanctum SPA sessions and personal access tokens.
- React 19 admin with authentication, protected routing, dashboard and system
  diagnostics.
- Spice Route brand system, responsive app shell, collapsible sidebar, mobile
  drawer, accessible primitives and reduced-motion support.
- Backend-authoritative health, queue and gate probes; no fake business data.
- Documentation baseline (this analysis plus architecture, schema, API, rules,
  decisions and roadmap).

**Not yet implemented:** roles/permissions tables and policies, audit trail,
business settings, and every ERP domain module. These are the subject of the
next phases in [DEVELOPMENT-ROADMAP.md](DEVELOPMENT-ROADMAP.md).
