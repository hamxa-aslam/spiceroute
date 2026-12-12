# Spice Route — Product Requirements (Summary)

> In-repository summary of the authoritative Spice Route PRD v1.0. The detailed
> engineering analysis, rules and decisions live in the linked documents. This
> page is a reference, not a second source of truth.

- **Product:** Spice Route — Wholesale Distribution Management System (WDMS)
- **Status:** Foundation milestone delivered; domain modules planned
- **Currency / timezone:** PKR · Asia/Karachi
- **Detailed analysis:** [PRD-ANALYSIS.md](PRD-ANALYSIS.md)
- **Decisions:** [OPEN-DECISIONS.md](OPEN-DECISIONS.md)

---

## 1. Overview

Spice Route serves a wholesale food distributor that buys finished goods from
manufacturers and sells through:

- **Direct wholesale** to distributors and bulk customers at negotiated prices.
- **Field sales / van distribution** through salesmen and vehicles.

Products include pickles (achar) in multiple packaging sizes, spices and
seasonings, cooking oils and liquids, and other packaged/unpackaged goods.
Categories, units, packaging and pricing are dynamic.

## 2. Applications

1. **Administration web app** — central control panel for all back-office work.
2. **Backend API** — authoritative business logic, inventory, finance, sync,
   reporting and audit.
3. **Salesman mobile app** — Flutter, offline-first catalogue, orders, payments,
   delivery, custom requests and commission view.

## 3. Roles

- **Business Owner / Super Administrator** — full access, users, settings.
- **Administrator** — daily operations with assigned permissions.
- **Warehouse Manager** — physical inventory; no automatic finance access.
- **Accountant / Finance Manager** — ledgers, payments, expenses, accounting.
- **Salesman** — own assigned trip, stock, customers and sales only.

Permissions are granular and **enforced by the backend**, not merely hidden in
the UI.

## 4. Functional Scope

| Domain | Core requirements |
| :--- | :--- |
| **Catalogue** | Nested categories, dynamic units, products, independently priced variants, packaging, images, price/cost history. |
| **Suppliers & inward** | Supplier records, stock receipt with actual costs, optional invoice/batch/expiry, payment status, payables. |
| **Inventory** | Multi-warehouse, warehouse vs vehicle stock, append-only ledger, transfers, reasoned adjustments, counts, expiry. |
| **Customers** | Types, distributors, customer pricing, credit limits, ledgers, statements. |
| **Wholesale sales** | Orders, invoices, manual prices, partial payments, credit sales, returns, separate delivery/payment status. |
| **Distribution** | Vehicles, trips, multiple salesmen per vehicle, loading sheets, vehicle inventory, returns and reconciliation. |
| **Mobile** | Offline catalogue/orders/payments/customers/delivery, GPS capture, idempotent sync, commission summary. |
| **Employees** | Records, advances, monthly salary, daily wages, product commissions traceable to invoices. |
| **Finance** | Chart of accounts, journals, general ledger, trial balance, P&L, balance sheet, cash/bank, expenses, receivables/payables. |
| **Settlement** | Return verification, damage/expiry classification, cash/credit reconciliation, expenses, profitability, approval and lock. |
| **Reports** | Sales, inventory, employee, trip, profitability, receivables/payables, cash/bank, executive dashboard, export/print. |
| **Audit** | Immutable history for sensitive operations with actor, before/after values and reasons. |

## 5. Business Invariants

- Every inventory movement has a reference; no negative stock; history is never
  overwritten; warehouse and vehicle stock are distinct.
- Every sale has a unique invoice reference with historical price and cost
  snapshots; payment and delivery status are separate; returns reference the
  original sale.
- Every journal balances and, once posted, is immutable; payments are never
  duplicated; balances reconcile with ledgers.
- Every trip references a loading sheet; every sale identifies its salesman;
  reconciliation accounts for all loaded stock; settled trips are locked.
- Offline writes carry client identifiers, retry idempotently, are validated
  server-side, and report conflicts explicitly.

Full rule IDs: [BUSINESS-RULES.md](BUSINESS-RULES.md).

## 6. Non-Functional Requirements

- **Performance:** pagination, indexed search, efficient inventory/report
  queries, optimised mobile sync, queued heavy work.
- **Scalability:** more warehouses, employees, vehicles, territories, products
  and transactions without redesign.
- **Reliability:** transactional finance, atomic inventory, duplicate prevention,
  no partial records, safe job retries.
- **Security:** RBAC, backend enforcement, secure auth, validation, rate
  limiting, secure uploads, audit, protected finance endpoints, secure mobile
  credentials.
- **Integrity:** foreign keys, unique references, transactional stock, balanced
  journals, immutable posted history.
- **Usability:** clear navigation, responsive layouts, searchable/filterable/
  paginated tables, confirmations, clear statuses, printable documents.
- **Localisation:** PKR, Asia/Karachi, Pakistani formats; Urdu later.

## 7. Out of Scope (initial release)

Full purchase-order lifecycle, manufacturing/production, raw materials, recipes,
factory management, live GPS tracking, route optimisation, telematics, fuel
automation, navigation integration, advanced HR/payroll, biometrics, promotions,
loyalty, dynamic pricing, AI forecasting, and unapproved external integrations
(FBR, payment gateways, accounting, logistics).

## 8. Open Decisions

The PRD defines 17 decisions. Four are **Pending** and must not be invented:

- **BD-004** — commission on credit sales (invoiced vs collected).
- **BD-007** — order stock reservation and fulfilment stages.
- **BD-015** — product repackaging/conversion workflow.
- **BD-016** — tax and FBR requirements.

Two decisions were confirmed on 2026-12-01: **BD-011** basic supplier payable
tracking (opening balances, purchases, payments, returns, balances and statements)
and **BD-012** configurable payment methods (Cash, Bank Transfer, Easypaisa,
JazzCash, Other). The remaining decisions are Proposed or Confirmed. See
[OPEN-DECISIONS.md](OPEN-DECISIONS.md) for impact and status.

## 9. Success Criteria

The business can run its primary distribution workflows through Spice Route
without disconnected spreadsheets. The owner can reliably answer:

- How much inventory do we own, and where is each product?
- What did each product cost, and what is its current selling price?
- How much did we sell today, and which distributors owe us money?
- How much stock did each salesman receive, sell and return?
- Which employees generated the most sales, and what commission is due?
- How much was collected, and how much remains outstanding?
- What did each trip cost, and what was the actual gross profit?
- What cash and bank balances do we hold, and what is our overall position?

## 10. Delivery Order

1. Platform foundation (auth, RBAC, settings, audit).
2. Product & inventory foundation.
3. Customers & wholesale sales.
4. Employees & distribution.
5. Field sales mobile app.
6. Finance & accounting.
7. Settlement & analytics.

Dependencies determine order; transaction models stabilise before dependants.
See [DEVELOPMENT-ROADMAP.md](DEVELOPMENT-ROADMAP.md).
