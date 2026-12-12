# Spice Route — API Architecture

> Conventions, authentication, current endpoints, and the planned resource
> surface for the Spice Route API.

- **Base path:** `/api/v1`
- **Framework:** Laravel 13 + Sanctum
- **Auth:** SPA cookie session **or** bearer personal access token
- **Related:** [System Architecture](SYSTEM-ARCHITECTURE.md) ·
  [Database Design](DATABASE-DESIGN.md) · [Business Rules](BUSINESS-RULES.md)

---

## 1. Principles

1. **Versioned, resource-oriented JSON.** URLs name nouns; verbs are HTTP methods.
2. **Server-authoritative.** Validation, permissions and business rules are
   enforced here, never trusted from the client.
3. **Consistent envelope.** Every error has a stable shape; success payloads are
   predictable and documented.
4. **Idempotent writes.** Mutating requests accept an `Idempotency-Key`; offline
   writes carry a `client_uuid`.
5. **Transactional semantics.** A `201` means the stock/journal/documents were
   committed together; a failure leaves no partial state.
6. **Permission-aware.** Routes are gated by permission middleware; responses only
   include data the caller may see.
7. **No demo data in production.** The `/tasks`, `/queue-test` and `/admin-check`
   endpoints are foundation diagnostics and will be removed or gated before the
   ERP modules ship.

---

## 2. Authentication

### 2.1 SPA session flow

```http
GET  /sanctum/csrf-cookie          → sets XSRF-TOKEN + HttpOnly session
POST /api/v1/auth/login            → establishes session
GET  /api/v1/auth/me               → current user
POST /api/v1/auth/logout           → ends session
```

- The SPA reads `XSRF-TOKEN` and sends `X-XSRF-TOKEN` on `POST/PUT/PATCH/DELETE`.
- Requests include credentials (cookies).
- Session cookies are HttpOnly, SameSite, and Secure in production.

### 2.2 Token flow (mobile / integrations)

```http
POST   /api/v1/tokens              → issue named, expiring token (5/min)
GET    /api/v1/tokens              → list active tokens (no secrets)
DELETE /api/v1/tokens/current      → revoke token used for the request
DELETE /api/v1/tokens/{id}         → revoke a specific owned token
```

Tokens are hashed at rest, scoped by abilities where used, and sent as
`Authorization: Bearer <token>`. Mobile stores them in platform-secure storage.

### 2.3 Authorisation

- `auth:sanctum` is the baseline for protected routes.
- Planned per-route middleware: `permission:products.view`, etc.
- Policies enforce record-level access (e.g. a salesman may only read their own
  trip and sales).
- **403** is returned for authenticated-but-unauthorised requests; the frontend
  must not infer permission from hidden UI alone.

---

## 3. Response Conventions

### 3.1 Success

Single resource:

```json
{
  "data": { "id": 42, "invoice_no": "INV-2026-000042" }
}
```

Collections (paginated):

```json
{
  "data": [ { "id": 1 }, { "id": 2 } ],
  "meta": { "current_page": 1, "per_page": 25, "total": 412, "last_page": 17 },
  "links": { "first": "...", "prev": null, "next": "...", "last": "..." }
}
```

Mutation acknowledgement:

```json
{
  "message": "Invoice posted.",
  "data": { "id": 42, "invoice_no": "INV-2026-000042" }
}
```

Existing authentication endpoints return `{ "user": {...}, "message": "..." }`
and are kept stable for the SPA. New ERP resources use the `data` envelope above.

### 3.2 Errors

| Status | When | Body |
| :--- | :--- | :--- |
| `401` | Missing/invalid session or token | `{ "message": "Unauthenticated." }` |
| `403` | Authenticated but not permitted | `{ "message": "This action is unauthorized." }` |
| `404` | Resource not found | `{ "message": "Resource not found." }` |
| `409` | Conflict / duplicate / stale state | `{ "message": "...", "conflict": {...} }` |
| `422` | Validation failure | `{ "message": "The given data was invalid.", "errors": { "field": ["..."] } }` |
| `429` | Rate limited | `{ "message": "Too many requests. Please try again later." }` with `Retry-After` |
| `500` | Unexpected failure | `{ "message": "Server error." }` (no stack trace in production) |

Validation errors map to form fields in the SPA. Business-rule failures that are
not field errors use `409` with a human-readable reason.

---

## 4. Cross-Cutting Request Semantics

| Concern | Convention |
| :--- | :--- |
| **Pagination** | `?page=1&per_page=25` (max 100). Response includes `meta`/`links`. |
| **Filtering** | Explicit query params: `?status=paid&customer_id=12&from=2026-11-01&to=2026-11-30`. |
| **Sorting** | `?sort=-invoice_date` (prefix `-` for descending); whitelist allowed columns. |
| **Search** | `?q=...` against indexed fields; never unbounded wildcard scans. |
| **Sparse fields** | Optional `?include=customer,items` for documented relations only. |
| **Idempotency** | `Idempotency-Key: <uuid>` on POST. Replays return the original response; payload mismatch returns `409`. |
| **Concurrency** | `If-Match`/`updated_at` or `version` on mutable resources; stale writes return `409` with server state. |
| **Rate limits** | `login` and `tokens` 5/min per `email|IP`; general API limiter for authenticated traffic. |
| **Request tracing** | Server returns `X-Request-ID`; clients may send one for correlation. |
| **Dates** | ISO-8601. Business dates use `YYYY-MM-DD`; timestamps include offset/UTC. |
| **Money** | Decimal strings in PKR (e.g. `"1250.00"`); never floats. |
| **Files** | `multipart/form-data` for uploads; validated MIME/size; returned as controlled URLs. |

---

## 5. Current Endpoints (Implemented)

### Public

| Method | Path | Purpose |
| :--- | :--- | :--- |
| `GET` | `/api/v1/health` | Readiness alias. |
| `GET` | `/api/v1/health/live` | Liveness (`{"status":"ok"}`). |
| `GET` | `/api/v1/health/ready` | Deep readiness (DB, Redis; sanitised in production). |
| `POST` | `/api/v1/auth/login` | SPA session login (throttled). |
| `POST` | `/api/v1/auth/register` | Registration (disabled → 403). |
| `POST` | `/api/v1/tokens` | Issue personal access token (throttled). |

### Authenticated (`auth:sanctum`)

| Method | Path | Purpose |
| :--- | :--- | :--- |
| `GET` | `/api/v1/auth/me` | Current user. |
| `POST` | `/api/v1/auth/logout` | End session / revoke current token. |
| `GET` | `/api/v1/tokens` | List active tokens. |
| `DELETE` | `/api/v1/tokens/current` | Revoke the requesting token. |
| `DELETE` | `/api/v1/tokens/{id}` | Revoke an owned token. |
| `GET` | `/api/v1/tasks` | **Diagnostic** demo tasks. |
| `POST` | `/api/v1/queue-test` | **Diagnostic** dispatch a test job. |
| `GET` | `/api/v1/admin-check` | **Diagnostic** gate probe. |

Legacy `GET /api/user` remains as an unversioned authenticated fallback.

---

## 6. Planned Resource Surface

> Planned endpoints are a design target. They are implemented phase by phase and
> gated by the permissions and decisions noted. Nothing here is live yet.

### 6.1 Phase 1 — Platform

| Method | Path | Permission |
| :--- | :--- | :--- |
| `GET/POST` | `/users` | `users.view` / `users.manage` |
| `PATCH/DELETE` | `/users/{id}` | `users.manage` |
| `PUT` | `/users/{id}/roles` | `users.manage` |
| `GET/POST` | `/roles` | `roles.view` / `roles.manage` |
| `PATCH/DELETE` | `/roles/{id}` | `roles.manage` |
| `PUT` | `/roles/{id}/permissions` | `roles.manage` |
| `GET` | `/permissions` | `roles.view` |
| `GET/PUT` | `/settings` | `settings.view` / `settings.manage` |
| `GET/POST/PATCH` | `/payment-methods` | `settings.view` / `settings.manage` |
| `GET` | `/audit-logs` | `audit.view` |

### 6.2 Phase 2 — Catalogue & Inventory

| Method | Path | Permission |
| :--- | :--- | :--- |
| `GET/POST/PATCH/DELETE` | `/categories` | `products.*` |
| `GET/POST/PATCH` | `/units` | `products.*` |
| `GET/POST/PATCH` | `/products` | `products.view/create/update` |
| `GET/POST/PATCH` | `/products/{id}/variants` | `products.*` |
| `GET/POST` | `/products/{id}/prices` | `products.update` |
| `GET/POST/PATCH` | `/suppliers` | `suppliers.*` |
| `GET` | `/suppliers/{id}/ledger` | `suppliers.view` + `finance.view` |
| `GET` | `/suppliers/{id}/statement` | `suppliers.view` + `finance.view` |
| `GET/POST` | `/supplier-payments` | `payments.create` |
| `GET/POST` | `/purchase-returns` | `purchases.return` |
| `GET/POST` | `/warehouses` | `warehouses.*` |
| `GET/POST` | `/purchases` | `inventory.receive` |
| `POST` | `/purchases/{id}/confirm` | `inventory.receive` |
| `GET` | `/inventory` | `inventory.view` |
| `GET` | `/inventory/movements` | `inventory.view` |
| `GET` | `/inventory/ledger` | `inventory.view` |
| `POST` | `/stock-transfers` | `inventory.transfer` |
| `POST` | `/stock-adjustments` | `inventory.adjust` |
| `POST` | `/stock-adjustments/{id}/approve` | `inventory.adjust.approve` |
| `GET/POST` | `/stock-counts` | `inventory.count` |
| `GET` | `/inventory/expiry` | `inventory.view` |

### 6.3 Phase 3 — Customers & Sales

| Method | Path | Permission |
| :--- | :--- | :--- |
| `GET/POST/PATCH` | `/customers` | `customers.*` |
| `GET` | `/customers/{id}/ledger` | `customers.view` + `finance.view` |
| `GET/POST` | `/customer-prices` | `customers.pricing` |
| `GET/POST` | `/sales-orders` | `sales.create` |
| `POST` | `/sales-orders/{id}/confirm` | `sales.create` |
| `GET/POST` | `/sales-invoices` | `sales.create` |
| `GET` | `/sales-invoices/{id}` | `sales.view` |
| `POST` | `/sales-invoices/{id}/cancel` | `sales.cancel` |
| `POST` | `/sales-invoices/{id}/payments` | `payments.create` |
| `POST` | `/payments/{id}/verify` | `payments.verify` |
| `POST` | `/payments/{id}/reverse` | `payments.reverse` |
| `GET/POST` | `/sales-returns` | `sales.return` |

**Gated:** stock reservation endpoints/stages wait on **BD-007**; commission
figures on credit sales wait on **BD-004**. Supplier payables, purchase returns
and supplier statements are in scope under **BD-011 Confirmed** but implemented in
Phase 2. Payment methods are configurable under **BD-012 Confirmed** in Phase 1.

### 6.4 Phase 4 — Employees & Distribution

| Method | Path | Permission |
| :--- | :--- | :--- |
| `GET/POST/PATCH` | `/employees` | `employees.manage` |
| `GET/POST` | `/employees/{id}/advances` | `employees.manage` |
| `GET/POST` | `/salary-records` | `employees.manage` |
| `GET/POST` | `/daily-wages` | `employees.manage` |
| `GET/POST` | `/commission-rules` | `commissions.manage` |
| `GET` | `/commissions` | `commissions.view` (own only for salesmen) |
| `POST` | `/commissions/{id}/approve` | `commissions.manage` |
| `GET/POST/PATCH` | `/vehicles` | `distribution.manage` |
| `GET/POST` | `/trips` | `trips.create` |
| `POST` | `/trips/{id}/assign` | `trips.create` |
| `GET/POST` | `/loading-sheets` | `trips.load` |
| `POST` | `/loading-sheets/{id}/approve` | `trips.approve` |
| `POST` | `/trips/{id}/return` | `trips.return` |
| `POST` | `/trips/{id}/settle` | `trips.settle` (approver per BD-014) |

**Gated:** commission basis **BD-004**, commission reversal **BD-005**,
settlement approver **BD-014**.

### 6.5 Phase 5 — Mobile Sync

| Method | Path | Purpose |
| :--- | :--- | :--- |
| `GET` | `/mobile/bootstrap` | Assigned trip, vehicle, stock, catalogue version, config. |
| `GET` | `/mobile/catalogue?cursor=` | Delta catalogue for offline cache. |
| `POST` | `/mobile/sync/push` | Batch outbox write; per-item accepted/duplicate/conflict. |
| `GET` | `/mobile/sync/pull?cursor=` | Delta of authoritative state since cursor. |
| `POST` | `/mobile/custom-requests` | Custom product request (never reduces stock). |
| `POST` | `/mobile/device` | Register device/token, update last seen. |
| `GET` | `/mobile/me/summary` | Personal sales/commission summary. |

Push response shape (per item):

```json
{
  "results": [
    { "client_uuid": "…", "status": "accepted", "server_id": 812 },
    { "client_uuid": "…", "status": "duplicate", "server_id": 812 },
    { "client_uuid": "…", "status": "conflict", "conflict_id": 31, "server": { } }
  ]
}
```

### 6.6 Phase 6 — Finance

| Method | Path | Permission |
| :--- | :--- | :--- |
| `GET/POST/PATCH` | `/accounts` | `accounting.manage` |
| `GET/POST` | `/journal-entries` | `accounting.post` |
| `POST` | `/journal-entries/{id}/reverse` | `accounting.post` |
| `GET` | `/ledgers/general` | `accounting.view` |
| `GET` | `/reports/trial-balance` | `reports.view` |
| `GET` | `/reports/profit-loss` | `reports.view` |
| `GET` | `/reports/balance-sheet` | `reports.view` |
| `GET/POST` | `/expenses` | `expenses.create` |
| `POST` | `/expenses/{id}/approve` | `expenses.approve` |
| `GET/POST` | `/cash-accounts`, `/bank-accounts` | `finance.manage` |
| `GET/POST` | `/receipts`, `/payments` | `payments.create` |

**Gated:** tax/FBR reporting waits on **BD-016**.

### 6.7 Phase 7 — Reports

| Method | Path | Permission |
| :--- | :--- | :--- |
| `GET` | `/reports/sales` | `reports.view` |
| `GET` | `/reports/inventory` | `reports.view` |
| `GET` | `/reports/salesmen` | `reports.view` |
| `GET` | `/reports/trips` | `reports.view` |
| `GET` | `/reports/receivables` | `reports.view` |
| `GET` | `/reports/payables` | `reports.view` |
| `GET` | `/reports/dashboard` | `reports.view` |
| `POST` | `/reports/{report}/export` | `reports.export` |

---

## 7. Endpoint Design Rules

1. **Document endpoints are commands.** `POST /purchases/{id}/confirm`,
   `POST /loading-sheets/{id}/approve`, `POST /trips/{id}/settle` — never a raw
   `PATCH status`. The server decides valid transitions.
2. **Ledger reads are read-only.** No endpoint updates a movement or a posted
   journal line.
3. **Cancellation and reversal are new records.** `cancel`/`reverse` create
   audit-visible effects; they do not delete history.
4. **Lists are filtered server-side** by the caller's scope (e.g. salesman sees
   only their trip/sales).
5. **Bulk endpoints are explicit** and bounded (max batch size), with per-item
   results.
6. **No endpoint returns unrestricted models.** Use API Resources with explicit
   fields; never leak cost to salesmen or finance to warehouse roles.

---

## 8. Validation & Business Errors

- **Shape** → Form Requests (`required`, `exists`, types, max lengths).
- **Business preconditions** → service layer inside a transaction (stock
  available, invoice not cancelled, period open, journal balanced).
- **422** for field-level validation; **409** for state/conflict; **403** for
  permission; **422/403** for a price override without permission/reason.
- Duplicate `client_uuid` or `Idempotency-Key` is **not** an error: return the
  original result (or `409` if the payload differs).
- Never expose internal exception text; log with the request ID and return a
  sanitised message.

---

## 9. Offline Sync Contract

- **Client-generated UUID** per transaction; unique per device and retained on
  retry.
- **Push is per-item idempotent**; one bad item does not roll back accepted items
  in the batch.
- **Pull uses an opaque cursor** (server sequence/timestamp), never client clock.
- **Conflicts are persisted** in `sync_conflicts` and returned to the device with
  the authoritative server state.
- **Ordering:** the server applies items in dependency order (customer before
  order, order before payment) and reports unmet dependencies as retryable.
- **Recoverability:** rejected items remain in the outbox until resolved; they are
  never silently dropped.
- **Authorisation** is re-checked for every item; a device cannot push on behalf
  of another salesman.

The conflict *policy* (who resolves, what wins) follows **BD-010** and must not be
invented in code.

---

## 10. Versioning & Deprecation

- Breaking changes require a new path version (`/api/v2`); additive fields are
  non-breaking.
- Deprecated endpoints return `Deprecation`/`Sunset` headers and remain for a
  documented window.
- Diagnostic endpoints are removed before production launch or restricted to
  non-production environments.

---

## 11. Documentation & Testing

- Each implemented resource gets request/response examples and a permission
  entry in this document (or an OpenAPI spec when the surface stabilises).
- Feature tests cover: happy path, validation, authorisation, idempotent replay,
  concurrent stock writes, and posting balance.
- Contract tests verify the SPA and mobile clients against the documented shape.
