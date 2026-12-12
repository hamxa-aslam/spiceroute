# Spice Route — Database Design

> PostgreSQL schema: what exists today, the conventions every future table must
> follow, and the dependency-ordered domain model planned for the ERP.

- **Engine:** PostgreSQL 17 (UTF-8)
- **Authoritative migrations:** `apps/backend/database/migrations`
- **Related:** [System Architecture](SYSTEM-ARCHITECTURE.md) ·
  [Business Rules](BUSINESS-RULES.md) · [API Architecture](API-ARCHITECTURE.md)

---

## 1. Current State (Foundation Milestone)

Only framework/authentication tables exist. **No ERP domain table has been
created yet.** The seven foundation tables are:

| Table | Purpose |
| :--- | :--- |
| `users` | Accounts (name, email, password, timestamps). |
| `password_reset_tokens` | Password reset flow. |
| `sessions` | Database session fallback (Redis is default). |
| `cache`, `cache_locks` | Database cache fallback. |
| `jobs`, `job_batches`, `failed_jobs` | Database queue fallback and dead letters. |
| `personal_access_tokens` | Sanctum API tokens (hashed). |

This document labels every other table **Planned**. Planned tables are a design
target, not an implemented claim, and may be adjusted at implementation time as
long as the business invariants are preserved.

### 1.1 `users` (actual)

| Column | Type | Constraints |
| :--- | :--- | :--- |
| `id` | bigint | PK |
| `name` | varchar(255) | not null |
| `email` | varchar(255) | not null, unique |
| `email_verified_at` | timestamp | nullable |
| `password` | varchar(255) | not null, hashed |
| `remember_token` | varchar(100) | nullable |
| `created_at`, `updated_at` | timestamp | |

---

## 2. Schema Conventions

1. **Keys:** `bigint` auto-increment primary keys; `uuid` for externally exposed
   or offline-created records where a client must supply the identifier.
2. **Money:** `numeric(14,2)` in PKR. Never `float`/`double`. Application casts to
   a money value object or integer minor units; arithmetic is exact.
3. **Quantities:** `numeric(14,3)` to support fractional units (litres, kilograms)
   and packaging conversions.
4. **Timestamps:** `timestamptz` stored in UTC; presented in Asia/Karachi.
   `created_at` / `updated_at` everywhere.
5. **Soft deletes:** only on master data (products, customers, suppliers,
   employees, users). **Never** on ledgers, journals, audit or posted documents.
6. **Foreign keys:** explicit, with intentional `restrict` on history and
   `cascade` only for owned line items. No orphaned financial rows.
7. **Enums:** string columns with a PHP enum/check constraint; avoid Postgres
   native enums so values can evolve.
8. **Status columns:** explicit `status` plus timestamps for transitions where
   useful (`confirmed_at`, `settled_at`, `cancelled_at`).
9. **Snapshots:** sale lines store the unit price, cost, and product/variant name
   at posting time; they do not join to mutable current values for history.
10. **Idempotency:** unique `client_uuid` / `idempotency_key` on externally
    created transactional rows.
11. **Indexes:** every FK indexed; unique business references (invoice number,
    journal number, SKU); composite indexes for common report filters
    (`location_id, variant_id, occurred_at`).
12. **Audit columns:** `created_by` / `updated_by` on operational records where
    accountability matters; full before/after values live in `audit_logs`.

---

## 3. Identity, Access & Platform (Phase 1)

### 3.1 RBAC

```mermaid
erDiagram
    users ||--o{ model_has_roles : has
    roles ||--o{ model_has_roles : assigned
    roles ||--o{ role_has_permissions : grants
    permissions ||--o{ role_has_permissions : included
```

| Table | Key columns |
| :--- | :--- |
| `roles` | `id`, `name` (unique), `slug`, `description`, `is_system`, timestamps |
| `permissions` | `id`, `name` (unique, e.g. `sales.override_minimum_price`), `group`, `description` |
| `role_has_permissions` | `role_id`, `permission_id` (composite unique) |
| `model_has_roles` | `role_id`, `model_type`, `model_id` (polymorphic; unique triple) |

Seed the five PRD roles and the example permissions. The owner may create/assign
roles; system roles are protected from deletion.

### 3.2 Settings, sequences & audit

| Table | Key columns |
| :--- | :--- |
| `business_settings` | `key` (unique), `value` (jsonb), `group`, timestamps |
| `document_sequences` | `document_type` (unique), `prefix`, `next_number`, `padding`, `reset_policy` |
| `payment_methods` | `id`, `name` (unique), `slug` (unique), `sort_order`, `is_active`, `created_by`, timestamps |
| `audit_logs` | `id`, `user_id`, `action`, `entity_type`, `entity_id`, `old_values` (jsonb), `new_values` (jsonb), `reason`, `ip_address`, `request_id`, `created_at` |

`payment_methods` is seeded with **Cash**, **Bank Transfer**, **Easypaisa**,
**JazzCash** and **Other** (BD-012 Confirmed). Administrators may add or edit
methods. A method referenced by a posted payment is deactivated, never deleted.
`references_method`/`requires_reference` may be added when the payment UI is
built; the initial table keeps the catalogue minimal.

`audit_logs` is append-only. No `updated_at`, no soft delete, no application
update/delete path. Index `(entity_type, entity_id)` and `(user_id, created_at)`.

### 3.3 Idempotency

| Table | Key columns |
| :--- | :--- |
| `idempotency_keys` | `key` (unique), `user_id`, `endpoint`, `request_hash`, `response_status`, `response_body` (jsonb), `resource_type`, `resource_id`, `created_at` |

Rows expire after a retention window (configurable; e.g. 30 days) via scheduler.
A repeated key returns the stored response; a key reused with a different payload
returns `409`.

---

## 4. Catalogue (Phase 2)

```mermaid
erDiagram
    categories ||--o{ categories : nests
    categories ||--o{ products : contains
    units ||--o{ products : base_unit
    products ||--o{ product_variants : has
    product_variants ||--o{ product_prices : priced
    products ||--o{ product_images : has
```

| Table | Key columns |
| :--- | :--- |
| `categories` | `id`, `parent_id`, `name`, `slug` (unique), `is_active`, `sort_order` |
| `units` | `id`, `name`, `symbol`, `allow_decimal`, `is_active` |
| `products` | `id`, `category_id`, `base_unit_id`, `name`, `sku` (unique), `description`, `brand`, `is_active`, `track_batch`, `track_expiry`, `shelf_life_days` |
| `product_variants` | `id`, `product_id`, `name`, `sku` (unique), `pack_size`, `stock_unit_id`, `is_active` |
| `product_prices` | `id`, `variant_id`, `cost_price`, `minimum_selling_price`, `standard_selling_price`, `effective_from`, `created_by` |
| `product_images` | `id`, `product_id`, `path`, `alt_text`, `sort_order`, `is_primary` |

- Prices are **history rows**, not overwritten columns. The current price is the
  latest effective row.
- `track_batch` / `track_expiry` are configurable per product (BD-002 Proposed).
- Packaging/stock conversions are modelled as variant pack size plus stock unit.
  A full repackaging conversion workflow is **blocked by BD-015** and must not be
  added speculatively.

---

## 5. Suppliers, Purchasing & Inventory (Phase 2)

```mermaid
erDiagram
    suppliers ||--o{ purchases : supplies
    purchases ||--o{ purchase_items : contains
    warehouses ||--o{ stock_locations : contains
    stock_locations ||--o{ inventory_movements : records
    product_variants ||--o{ inventory_movements : moves
    purchases ||--o{ inventory_movements : references
```

| Table | Key columns |
| :--- | :--- |
| `suppliers` | `id`, `name`, `contact_person`, `phone`, `address`, `opening_balance`, `is_active`, `created_by` |
| `purchases` | `id`, `supplier_id`, `warehouse_id`, `reference_no`, `supplier_invoice_no`, `purchase_date`, `payment_status`, `subtotal`, `discount`, `total`, `paid_amount`, `notes`, `status`, `created_by` |
| `purchase_items` | `id`, `purchase_id`, `variant_id`, `batch_no`, `expiry_date`, `quantity`, `unit_cost`, `line_total` |
| `purchase_returns` | `id`, `return_no` (unique), `purchase_id`, `supplier_id`, `reason`, `total`, `status`, `returned_at`, `created_by` |
| `purchase_return_items` | `id`, `purchase_return_id`, `variant_id`, `quantity`, `unit_cost`, `line_total`, `condition` |
| `supplier_payments` | `id`, `payment_no` (unique), `supplier_id`, `purchase_id` (nullable), `purchase_return_id` (nullable), `payment_method_id`, `amount`, `reference`, `paid_at`, `status`, `created_by` |
| `warehouses` | `id`, `name`, `code` (unique), `address`, `is_active` |
| `stock_locations` | `id`, `warehouse_id` (nullable), `vehicle_id` (nullable), `type` (`warehouse`/`vehicle`/`damaged`), `name`, `is_active`; check exactly one owner type |
| `inventory_movements` | `id`, `stock_location_id`, `variant_id`, `quantity` (signed), `unit_cost`, `movement_type`, `reference_type`, `reference_id`, `batch_no`, `expiry_date`, `occurred_at`, `created_by`, `reason`, `client_uuid` (unique, nullable) |
| `stock_transfers` | `id`, `from_location_id`, `to_location_id`, `reference_no`, `status`, `transferred_at`, `created_by` |
| `stock_transfer_items` | `id`, `stock_transfer_id`, `variant_id`, `quantity`, `unit_cost` |
| `stock_adjustments` | `id`, `location_id`, `reference_no`, `reason`, `status`, `adjusted_at`, `approved_by`, `created_by` |
| `stock_adjustment_items` | `id`, `stock_adjustment_id`, `variant_id`, `quantity`, `unit_cost`, `reason` |
| `stock_counts` / `stock_count_items` | count sessions and counted vs system quantities |
| `inventory_balances` | `stock_location_id`, `variant_id`, `quantity`, `average_cost`, `updated_at` (derived cache, rebuildable) |

Key rules enforced by schema/services:

- `inventory_movements` is **append-only**. No updated_at-based history rewrite.
- A unique `client_uuid` makes offline/retried movements idempotent.
- Negative balance is rejected by the service under a row lock on the balance.
- Purchase confirmation and movement creation happen in one transaction.
- Costing uses moving weighted average (BD-001 Proposed) and writes the resulting
  unit cost snapshot onto movements.
- Supplier payables are ledger-derived from opening balance, purchases, purchase
  returns and supplier payments (BD-011 **Confirmed**). The outstanding balance is
  never stored as an independently editable value. Supplier statements read the
  same ledger for a selected period.

---

## 6. Customers & Sales (Phase 3)

```mermaid
erDiagram
    customers ||--o{ sales_orders : places
    sales_orders ||--o{ sales_order_items : contains
    sales_orders ||--o| sales_invoices : invoices
    sales_invoices ||--o{ sales_invoice_items : contains
    sales_invoices ||--o{ payments : receives
    sales_invoices ||--o{ sales_returns : returned_by
```

| Table | Key columns |
| :--- | :--- |
| `customer_types` | `id`, `name`, `pricing_rule` (`standard`/`custom`/`tier`) |
| `customers` | `id`, `customer_type_id`, `name`, `business_name`, `phone`, `email`, `address`, `city`, `credit_limit`, `is_distributor`, `opening_balance`, `is_active`, `created_by` |
| `customer_prices` | `id`, `customer_id`, `variant_id`, `price`, `effective_from`, `created_by` |
| `sales_orders` | `id`, `order_no` (unique), `customer_id`, `warehouse_id`, `status`, `delivery_status`, `payment_status`, `subtotal`, `discount`, `total`, `notes`, `ordered_at`, `confirmed_at`, `created_by`, `client_uuid` |
| `sales_order_items` | `id`, `sales_order_id`, `variant_id`, `quantity`, `unit_price`, `cost_snapshot`, `discount`, `line_total`, `price_override_reason` |
| `sales_invoices` | `id`, `invoice_no` (unique), `sales_order_id`, `customer_id`, `trip_id`, `salesman_id`, `invoice_date`, `subtotal`, `discount`, `total`, `paid_amount`, `balance`, `payment_status`, `delivery_status`, `status`, `created_by`, `client_uuid` |
| `sales_invoice_items` | `id`, `sales_invoice_id`, `variant_id`, `product_name_snapshot`, `quantity`, `unit_price`, `cost_snapshot`, `discount`, `line_total`, `price_override_reason` |
| `payments` | `id`, `payment_no` (unique), `customer_id`, `invoice_id` (nullable), `method`, `amount`, `reference`, `received_at`, `status`, `created_by`, `client_uuid` |
| `payment_allocations` | `id`, `payment_id`, `invoice_id`, `amount` |
| `sales_returns` | `id`, `return_no` (unique), `invoice_id` (nullable), `customer_id`, `reason`, `total`, `status`, `returned_at`, `created_by`, `client_uuid` |
| `sales_return_items` | `id`, `sales_return_id`, `variant_id`, `quantity`, `unit_price`, `condition` (`sellable`/`damaged`/`expired`), `line_total` |

Notes:

- Invoice lines snapshot **name, price and cost**; later edits never rewrite them.
- `payment_status` and `delivery_status` are independent (PRD §20.2).
- Credit sales create a receivable; partial payments are supported.
- **Order stock reservation is blocked by BD-007.** The order/invoice split is
  modelled, but reservation/fulfilment stage rules are not implemented until the
  decision is made.
- Credit limit enforcement depends on **BD-006** (Proposed: configurable limits);
  store the limit now, enforce per the approved rule.
- Payment methods are configurable (BD-012 **Confirmed**); sales and supplier
  payments reference `payment_methods.id` rather than a hardcoded enum. Inactive
  methods remain readable on historical documents.

---

## 7. Employees & Distribution (Phase 4)

```mermaid
erDiagram
    employees ||--o{ trip_salesmen : assigned
    vehicles ||--o{ trips : used
    trips ||--o{ trip_salesmen : includes
    trips ||--o| loading_sheets : loads
    loading_sheets ||--o{ loading_sheet_items : contains
    trips ||--o{ trip_expenses : incurs
    trips ||--o| trip_settlements : settles
```

| Table | Key columns |
| :--- | :--- |
| `employees` | `id`, `user_id` (nullable), `employee_no` (unique), `name`, `role`, `phone`, `address`, `joined_at`, `salary_type` (`monthly`/`daily`/`commission`), `base_salary`, `daily_rate`, `is_active` |
| `employee_advances` | `id`, `employee_id`, `amount`, `reason`, `issued_at`, `status`, `created_by` |
| `salary_records` | `id`, `employee_id`, `period_start`, `period_end`, `gross`, `deductions`, `net`, `paid_at`, `status`, `created_by` |
| `daily_wages` | `id`, `employee_id`, `work_date`, `amount`, `status`, `created_by` |
| `commission_rules` | `id`, `scope` (`product`/`variant`/`category`/`global`), `reference_id` (nullable), `rate_type` (`percent`/`fixed`), `rate`, `effective_from`, `is_active` |
| `commissions` | `id`, `employee_id`, `sales_invoice_id`, `commission_rule_id`, `base_amount`, `commission_amount`, `status`, `earned_at`, `approved_by`, `paid_at`; unique `(employee_id, sales_invoice_id, commission_rule_id)` |
| `vehicles` | `id`, `registration_no` (unique), `name`, `capacity`, `is_active` |
| `trips` | `id`, `trip_no` (unique), `warehouse_id`, `vehicle_id` (nullable), `trip_date`, `destinations`, `status` (`planned`/`loading`/`active`/`returned`/`settled`/`cancelled`), `started_at`, `returned_at`, `settled_at`, `created_by` |
| `trip_salesmen` | `id`, `trip_id`, `employee_id`, `role`, unique `(trip_id, employee_id)` |
| `loading_sheets` | `id`, `loading_no` (unique), `trip_id`, `warehouse_id`, `status` (`draft`/`approved`), `approved_by`, `approved_at`, `created_by` |
| `loading_sheet_items` | `id`, `loading_sheet_id`, `variant_id`, `quantity`, `unit_cost`, `expected_selling_price` |
| `trip_expenses` | `id`, `trip_id`, `category`, `amount`, `description`, `status`, `recorded_by`, `verified_by` |
| `trip_settlements` | `id`, `trip_id` (unique), `status`, `cash_collected`, `credit_sales`, `sellable_returned`, `damaged_returned`, `expired_returned`, `expenses_total`, `variance`, `settled_by`, `approved_by`, `settled_at` |

Notes:

- Multiple salesmen may share one vehicle/trip (BD-009 Proposed). Every sale must
  carry `salesman_id`, so attribution survives shared stock.
- Loading approval transfers stock warehouse → vehicle. No salesman acknowledgement
  is required (BD-008 **Confirmed**).
- Trip settlement approval follows BD-014 (Proposed: warehouse manager/authorised
  administrator). Settled trips are locked; corrections are new documented events.
- Commission on credit sales is **blocked by BD-004** and commission reversal on
  returns follows BD-005 (Proposed). Do not implement either rule until decided;
  the schema reserves fields but no calculation assumes an answer.

---

## 8. Finance & Accounting (Phase 6)

```mermaid
erDiagram
    accounts ||--o{ journal_lines : posted_to
    journal_entries ||--o{ journal_lines : contains
    accounts ||--o{ expenses : categorises
    customers ||--o{ journal_lines : ledgers
    suppliers ||--o{ journal_lines : ledgers
```

| Table | Key columns |
| :--- | :--- |
| `accounts` | `id`, `code` (unique), `name`, `type` (`asset`/`liability`/`equity`/`income`/`expense`), `parent_id`, `is_system`, `is_active` |
| `journal_entries` | `id`, `journal_no` (unique), `entry_date`, `reference_type`, `reference_id`, `memo`, `status` (`posted`/`reversed`), `posted_by`, `posted_at`, `reversal_of_id` (nullable) |
| `journal_lines` | `id`, `journal_entry_id`, `account_id`, `debit`, `credit`, `description`, `customer_id` (nullable), `supplier_id` (nullable), `employee_id` (nullable) |
| `cash_accounts` | `id`, `name`, `account_id`, `opening_balance`, `is_active` |
| `bank_accounts` | `id`, `name`, `bank_name`, `account_number`, `account_id`, `opening_balance`, `is_active` |
| `expenses` | `id`, `expense_no` (unique), `account_id`, `paid_from_account_id`, `category`, `amount`, `expense_date`, `description`, `status` (`draft`/`approved`/`paid`), `approved_by`, `created_by`, `attachment_path` |
| `receipts` | `id`, `receipt_no` (unique), `customer_id`, `amount`, `method`, `received_at`, `status`, `created_by` |
| `supplier_payments` | `id`, `payment_no` (unique), `supplier_id`, `purchase_id` (nullable), `payment_method_id`, `amount`, `reference`, `paid_at`, `status`, `created_by` |
| `account_transfers` | `id`, `from_account_id`, `to_account_id`, `amount`, `transferred_at`, `created_by` |

Invariants:

- `journal_lines` are only created as part of a balanced entry
  (`SUM(debit) = SUM(credit)`), validated in the service and optionally by a
  deferred constraint trigger.
- Posted entries cannot be updated or deleted. Reversal creates a mirrored entry
  linked by `reversal_of_id`.
- Customer/supplier balances are ledger-derived; `customers.opening_balance`
  posts an opening journal, never a silent balance edit.
- Accounts used by system postings are flagged `is_system` and protected.
- Tax/FBR postings are **blocked by BD-016**. No tax accounts or fields are
  assumed beyond optional configuration placeholders.

---

## 9. Mobile Sync Support (Phase 5)

| Table | Key columns |
| :--- | :--- |
| `sync_devices` | `id`, `user_id`, `device_id` (unique), `platform`, `app_version`, `last_seen_at`, `last_pull_cursor` |
| `sync_batches` | `id`, `device_id`, `batch_uuid` (unique), `pushed_at`, `status`, `summary` (jsonb) |
| `sync_conflicts` | `id`, `device_id`, `entity_type`, `client_uuid`, `payload` (jsonb), `server_state` (jsonb), `status` (`unresolved`/`resolved`/`discarded`), `resolution_note`, `resolved_by`, timestamps |

The client UUID on transactional tables is the primary idempotency mechanism.
`sync_conflicts` preserves rejected local records for manual resolution
(BD-010 governs the policy).

---

## 10. Migration Order

Migrations must follow dependencies:

1. **Phase 1:** RBAC, business settings, payment methods, document sequences,
   audit logs, idempotency keys.
2. **Phase 2:** categories, units, products, variants, prices, images; suppliers,
   warehouses, stock locations, purchases, inventory movements, transfers,
   adjustments, counts, balances.
3. **Phase 3:** customer types, customers, customer prices, orders/items,
   invoices/items, payments/allocations, returns/items.
4. **Phase 4:** employees, advances, salary, wages, commission rules/records,
   vehicles, trips, trip salesmen, loading sheets/items, trip expenses,
   settlements.
5. **Phase 5:** sync devices/batches/conflicts.
6. **Phase 6:** accounts, journal entries/lines, cash/bank, expenses, receipts,
   supplier payments, account transfers.

Each migration is additive and reversible where safe. Never rewrite a migration
that has run in a shared environment; add a new one.

---

## 11. Data Retention & Immutability

| Data | Retention | Mutation policy |
| :--- | :--- | :--- |
| `inventory_movements` | Permanent | Append-only |
| `journal_entries` / `journal_lines` | Permanent | Posted entries immutable; reverse only |
| `audit_logs` | Permanent (or legally agreed) | Append-only |
| `sales_invoices` / lines | Permanent | Posted immutable; cancel/return creates new records |
| `payments` | Permanent | Reversal creates a new record; never delete |
| `trip_settlements` | Permanent | Locked after settlement; corrections are new events |
| Master data | Life of business | Soft delete/archive only |
| `idempotency_keys` | Configurable (e.g. 30 days) | Pruned by scheduler |
| `sync_conflicts` | Until resolved + audit window | Status changes only |

Backups use `pg_dump` custom format; restores use `pg_restore`. Redis AOF covers
sessions and queues, not business records.

---

## 12. Decision Gates

| Table/feature | Gate |
| :--- | :--- |
| Costing columns / weighted average recalculation | BD-001 (Proposed) |
| Batch/expiry per product | BD-002 (Proposed) |
| Price override reason enforcement | BD-003 (Proposed) |
| Commission calculation basis | **BD-004 Pending** |
| Commission reversal on returns | BD-005 (Proposed) |
| Customer credit limit enforcement | BD-006 (Proposed) |
| Order reservation / fulfilment stages | **BD-007 Pending** |
| Shared vehicle stock | BD-009 (Proposed) |
| Offline conflict resolution | BD-010 (Proposed) |
| Supplier payable tracking | BD-011 **Confirmed** — implement in Phase 2 |
| Payment method catalogue | BD-012 **Confirmed** — implement in Phase 1 settings |
| Salary records | BD-013 Confirmed in principle |
| Trip settlement approver | BD-014 (Proposed) |
| Repackaging conversion tables | **BD-015 Pending** |
| Tax/FBR columns and postings | **BD-016 Pending** |
| Multi-device shared stock concurrency | BD-017 (Proposed) |

A Pending decision must not be implemented by assumption. Where the schema
reserves space, it must remain unused until the decision is recorded in
[OPEN-DECISIONS.md](OPEN-DECISIONS.md).
