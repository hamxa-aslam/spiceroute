# Spice Route — System Architecture

> How the administration app, Laravel API, mobile client and data tier fit
> together, and the engineering rules that keep inventory and money correct.

- **Style:** Modular monolith API + SPA + offline-first mobile client
- **Authoritative layer:** Laravel API (business logic, validation, inventory,
  accounting, audit)
- **Related:** [PRD Analysis](PRD-ANALYSIS.md) · [Database Design](DATABASE-DESIGN.md) ·
  [API Architecture](API-ARCHITECTURE.md) · [Business Rules](BUSINESS-RULES.md) ·
  [Roadmap](DEVELOPMENT-ROADMAP.md)

---

## 1. Architectural Principles

1. **Backend authoritative.** The server owns business rules, permissions,
   inventory and financial state. Client-side validation is UX only.
2. **Ledger-first.** Inventory and accounting are append-only ledgers. Balances
   are derived, cached or rebuildable — never the only record.
3. **Transactional writes.** Any operation touching stock or money runs in a
   database transaction, with row locks where shared state can race.
4. **Idempotent by design.** Offline retries and duplicate submissions cannot
   create duplicate sales, payments or movements.
5. **Immutable history.** Posted transactions, audit events and movement records
   are not editable or deletable through ordinary application paths.
6. **Permissions server-side.** Every protected action is authorised by
   policy/gate, with frontend capability checks used only for presentation.
7. **Explicit over silent.** Conflicts, failed sync and discrepancies are
   surfaced to a human — never discarded.
8. **Modular boundaries.** Domain modules live behind services/actions; controllers
   stay thin. No cross-module writes that bypass the owning service.

---

## 2. System Context

```mermaid
flowchart LR
    Owner["Business owner / admin"] --> Web["React 19 admin SPA"]
    Warehouse["Warehouse manager"] --> Web
    Accountant["Accountant"] --> Web
    Salesman["Salesman"] --> Mobile["Flutter mobile app"]
    Distributor["Distributor / customer"] -.->|"printed invoice / statement"| Web

    Web -->|"HTTPS · /api/v1 · Sanctum session"| API["Laravel 13 API"]
    Mobile -->|"HTTPS · /api/v1 · bearer tokens · sync"| API

    API --> PG[("PostgreSQL 17")]
    API --> Redis[("Redis 7 · cache, sessions, queues")]
    Queue["Queue worker"] --> PG
    Queue --> Redis
    Scheduler["Scheduler"] --> PG

    API -->|"mail / notifications"| Mail["Mail & in-app notifications"]
```

**Trust boundaries**

- Browser and mobile are **untrusted**. Nothing they send is believed without
  server validation.
- Nginx is the only public HTTP entry point; PHP-FPM, PostgreSQL and Redis are
  internal.
- Mobile local storage is untrusted and may be tampered with; credentials are
  stored using platform-secure storage.

---

## 3. Container / Runtime View

```mermaid
flowchart TB
    subgraph Public["Public ingress"]
        NG["Nginx 1.27<br/>SPA static · /api · /sanctum · /storage"]
    end

    subgraph App["Application services"]
        PHP["PHP-FPM 8.4<br/>Laravel 13"]
        QW["Queue worker<br/>artisan queue:work"]
        SCH["Scheduler<br/>artisan schedule:work"]
    end

    subgraph Data["Data tier (internal)"]
        DB[("PostgreSQL 17")]
        RD[("Redis 7 · AOF")]
    end

    NG -->|"FastCGI"| PHP
    PHP --> DB
    PHP --> RD
    QW --> DB
    QW --> RD
    SCH --> DB
    SCH --> RD
```

| Service | Responsibility | Notes |
| :--- | :--- | :--- |
| `nginx` | TLS termination (via Coolify/Traefik), SPA assets, FastCGI proxy, storage | Only public service. |
| `backend` | Laravel API (PHP-FPM) | Runs migrations on explicit deploy trigger. |
| `queue` | Async jobs (reports, notifications, heavy posting) | Redis queue, retries + failed jobs. |
| `scheduler` | Periodic jobs (token pruning, alerts, reconciliation) | `schedule:work`. |
| `postgres` | Relational source of truth | Persistent volume, health checks. |
| `redis` | Cache, sessions, queue broker | Append-only persistence. |

Local development has two modes: full Docker (`make up`, gateway on `:8080`) and
hybrid host iteration (`make up-deps` + Laravel on `:8000` + Vite on `:5173`,
proxying `/api` and `/sanctum`).

---

## 4. Application Layers

### 4.1 Backend (`apps/backend`)

```
app/
├── Http/
│   ├── Controllers/Api/V1/    # Thin transport: validate → service → resource
│   ├── Middleware/            # Request ID, auth, rate limiting
│   ├── Requests/              # Form Request validation
│   └── Resources/             # API serialisation
├── Models/                    # Eloquent models + relationships
├── Policies/                  # (planned) per-entity authorisation
├── Services/                  # (planned) domain actions: inventory, sales, finance
├── Jobs/                      # Queue jobs
├── Events/ Listeners/         # (planned) domain side effects
└── Providers/                 # Gates, bindings, bootstrapping
```

Rules:

- Controllers never write stock or journals directly; they call a domain service.
- Services own invariants and transactions; they are the only place ledger rows
  are appended.
- Form Requests validate shape; services re-validate business preconditions
  under lock.
- API Resources control output; never return raw models with hidden financial
  fields exposed.

### 4.2 Frontend (`apps/frontend`)

```
src/
├── app/            # Router, providers
├── components/     # brand, layout, shared, ui primitives
├── features/       # Domain hooks and queries (auth now; ERP later)
├── lib/api/        # Central client: CSRF, credentials, error normalisation
├── pages/          # Route-level screens
├── test/           # Vitest + Testing Library
└── types/          # Shared API types
```

Rules:

- TanStack Query owns server state; no ad-hoc global stores for API data.
- React Hook Form + Zod for forms; server errors are mapped back to fields.
- Every fetch goes through the central API client (CSRF + credentials + typed
  errors).
- UI capability checks are presentation-only; the API is the gate.

### 4.3 Mobile (`apps/mobile`, planned)

Flutter Android app with a local database, an outbox queue, a sync engine and
platform-secure token storage. See §7.

---

## 5. Authentication & Authorisation

### 5.1 Browser SPA (Sanctum cookies)

```mermaid
sequenceDiagram
    participant B as Browser SPA
    participant L as Laravel API
    participant R as Redis session store

    B->>L: GET /sanctum/csrf-cookie
    L-->>B: XSRF-TOKEN + HttpOnly session cookie
    B->>L: POST /api/v1/auth/login (X-XSRF-TOKEN)
    L->>R: Regenerate & persist session
    L-->>B: 200 user + session cookie
    B->>L: GET /api/v1/auth/me (cookie)
    L->>R: Validate session
    L-->>B: 200 user
```

- CSRF token is read from the cookie and attached as `X-XSRF-TOKEN` on writes.
- CORS origins are explicitly whitelisted; credentials are allowed.
- Login and token issuance are rate-limited (5/min per `email|IP`).
- Registration is toggleable (`ALLOW_REGISTRATION`) and returns 403 when disabled.
- Failed logins return a uniform message.

### 5.2 Mobile / API clients (Sanctum tokens)

- `POST /api/v1/tokens` issues a named, expiring personal access token.
- Tokens are stored hashed; raw values are shown once.
- Mobile stores the token in platform-secure storage, never in plain prefs.
- Expired tokens are pruned by the scheduler.

### 5.3 RBAC (planned, Phase 1)

```
users ──< model_has_roles >── roles ──< role_has_permissions >── permissions
```

- Roles are seeded (Owner, Administrator, Warehouse Manager, Accountant,
  Salesman) and editable by the owner.
- Permissions are granular (`products.view`, `sales.override_minimum_price`, …).
- Every sensitive route carries a permission middleware **and** the service
  re-checks the business permission where needed (e.g. price override reason).
- Capability lists are returned to the SPA for navigation/UX only.

---

## 6. Domain Processing Architecture

### 6.1 Write pipeline

```mermaid
sequenceDiagram
    participant C as Client
    participant N as Nginx
    participant M as Middleware (auth, permission, idempotency)
    participant Ctrl as Controller
    participant S as Domain service
    participant DB as PostgreSQL

    C->>N: POST /api/v1/sales/invoices (+ Idempotency-Key)
    N->>M: FastCGI
    M->>Ctrl: Authorised, deduplicated request
    Ctrl->>Ctrl: Form Request validation
    Ctrl->>S: confirmSale(command)
    S->>DB: BEGIN
    S->>DB: Lock vehicle stock / customer balance
    S->>DB: Append inventory movements (negative)
    S->>DB: Append journal entry + balanced lines
    S->>DB: Persist invoice, items, snapshots, audit
    S->>DB: COMMIT
    S-->>Ctrl: Invoice resource
    Ctrl-->>C: 201 Created
```

### 6.2 Inventory posting

- Stock is a set of **locations** (warehouse or vehicle) with an append-only
  `inventory_movements` ledger.
- A movement has: location, product variant, quantity (signed), unit cost,
  transaction type, reference (source document), occurred-at and actor.
- Loading transfers warehouse → vehicle as two linked movements.
- Sales reduce vehicle stock; sellable returns increase it; damaged/expired
  returns increase only a non-sellable bucket.
- Available quantity is computed from movements (and optionally cached in a
  balance table that can be rebuilt).
- Negative stock is blocked. Any future authorised exception must be explicit,
  reasoned and audited.

### 6.3 Financial posting

- Every operational event that has a financial effect posts a **balanced journal**
  (sum of debits = sum of credits) inside the same transaction as the source
  document.
- Posted entries are immutable. Corrections are new reversing/adjusting entries
  with a reason.
- Customer/supplier balances reconcile to their ledgers.
- The chart of accounts and default mappings are configuration, not code
  constants.
- `finance.view` / `accounting.view` gate financial reads independently of
  operational roles.

### 6.4 Idempotency & concurrency

- Every write accepts a client-supplied `Idempotency-Key` (or offline client UUID).
- The key is stored with the resulting resource; a repeat returns the original
  result instead of re-posting.
- Shared vehicle inventory uses row locks / conditional updates so two salesmen
  cannot oversell the same crate.
- Optimistic concurrency (`updated_at` / version) prevents lost updates on master
  data; conflicts return `409` with the server state.

### 6.5 Background processing

Queued work: report generation/export, notifications, large imports, statement
generation, scheduled reconciliations, token pruning. Jobs must be idempotent and
safe to retry. Failed jobs are retained for inspection.

---

## 7. Offline-First Mobile Architecture (planned)

```mermaid
flowchart LR
    UI["Flutter UI"] --> Local[("Local SQLite")]
    UI --> Outbox["Outbox queue<br/>client UUID · payload · attempts"]
    Outbox --> Sync["Sync engine"]
    Sync -->|"POST /sync/push"| API["Laravel sync endpoints"]
    API -->|"accepted · duplicate · conflict"| Sync
    Sync --> Local
    API -->|"GET /sync/pull?cursor="| Sync
```

- **Local-first reads:** catalogue, assigned trip, vehicle stock and customers
  are cached locally for offline use.
- **Outbox writes:** orders, customers, payments, delivery updates and custom
  requests are stored with a client-generated UUID and queued.
- **Push:** batches to the server; each item is independently accepted, marked
  duplicate (already applied) or rejected with a conflict payload.
- **Pull:** delta sync by server cursor for catalogue, stock, trip state and
  reference data.
- **Idempotency:** the client UUID is the idempotency key. Retrying never
  duplicates a sale or payment.
- **Conflicts:** server wins on authoritative state; the client receives the
  conflict and preserves the local record for resolution. Nothing is silently
  overwritten or discarded.
- **Security:** tokens in secure storage; local database encrypted where the
  platform supports it; remote wipe on logout is a future consideration.

Open decision **BD-010** (offline inventory conflicts) governs the manual
resolution policy; the architecture reserves the conflict channel but does not
invent the policy.

---

## 8. Security Architecture

| Control | Implementation |
| :--- | :--- |
| Transport | HTTPS terminated at Traefik/Nginx; secure cookies in production. |
| Session | Sanctum SPA cookies, HttpOnly, SameSite, CSRF token on writes. |
| Tokens | Hashed at rest, expiring, revocable, abilities scoped. |
| Passwords | Bcrypt/Argon hashing; rate-limited login; uniform failure message. |
| RBAC | Server-side permission middleware + policies; no client trust. |
| Validation | Form Requests + service preconditions; typed numeric/business checks. |
| Uploads | Validated MIME/size, stored outside executable paths, served via controlled route. |
| Rate limiting | Auth and sensitive endpoints throttled; global API limiter. |
| Audit | Append-only audit events for sensitive operations with before/after values. |
| Secrets | Environment-only; never in `VITE_` variables or the repo. |
| Error disclosure | Sanitised JSON in production; no stack traces or DB details. |
| Request tracing | `AssignRequestId` injects/propagates `X-Request-ID`; secrets filtered from logs. |

---

## 9. Observability

- **Health:** `/api/v1/health/live` (liveness) and `/api/v1/health/ready` (DB,
  Redis, sanitised in production); `/api/v1/health` alias.
- **Request correlation:** UUID per request, echoed in `X-Request-ID`, included
  in logs.
- **Logging:** structured Monolog with daily rotation locally, stderr in
  containers; sensitive fields filtered.
- **Queue visibility:** failed jobs table, queue health, scheduled task output.
- **Audit:** business-level history is separate from technical logs and is
  queryable by entity and actor.

---

## 10. Deployment Topology

- **Local:** Docker Compose base + dev override; host ports for gateway, DB and
  Redis. Hybrid mode runs Vite/Laravel on the host for HMR.
- **Production (Coolify):** Docker Compose service, Traefik TLS, only Nginx
  public, internal network for PHP-FPM/PostgreSQL/Redis, explicit migration
  trigger, entrypoint aborts if `APP_KEY` is missing.
- **Backups:** `pg_dump` custom-format backups and `pg_restore` restores; Redis
  AOF for sessions/queues.
- **Configuration:** environment-driven; business settings live in the database
  (planned), not in code.

---

## 11. Non-Functional Mapping

| NFR | Architectural response |
| :--- | :--- |
| Performance | Pagination, indexed search, derived report tables, queued heavy work, optimised mobile delta sync. |
| Scalability | Stateless API + shared DB/Redis; add warehouses/vehicles/territories as data, not code; horizontal API/queue workers. |
| Reliability | DB transactions, row locks, idempotency, retry-safe jobs, no partial postings. |
| Security | See §8. |
| Data integrity | FKs, unique references, append-only ledgers, balanced journals, immutable posted history. |
| Usability | Responsive shell, permission-aware navigation, clear status, confirmations, printable documents. |
| Localisation | PKR, Asia/Karachi, `en-PK` formatting; business identity configurable. |

---

## 12. Architecture Decisions (ADR summary)

| # | Decision | Status | Rationale |
| :--- | :--- | :--- | :--- |
| AD-01 | Modular monolith, not microservices | Accepted | One team, strong transactional invariants, simpler consistency. |
| AD-02 | Ledger-first inventory and accounting | Accepted | Traceability and reproducibility required by the PRD. |
| AD-03 | Sanctum SPA cookies + mobile tokens | Accepted | First-party browser security with API-client support. |
| AD-04 | Server-authoritative validation | Accepted | PRD §20/§28; clients are untrusted. |
| AD-05 | Client UUID idempotency for offline writes | Accepted | Prevents duplicate sync without distributed locks. |
| AD-06 | Derived/cached balances, rebuildable from ledger | Accepted | Query performance without sacrificing history. |
| AD-07 | PostgreSQL + Redis | Accepted | Existing infrastructure; relational integrity + fast queues. |
| AD-08 | Domain services own transactions | Accepted | Keeps invariants out of controllers and prevents bypass. |
| AD-09 | Business decisions are configuration/data where possible | Accepted | Owner-configurable roles, accounts, payment methods, pricing rules. |
| AD-10 | No ERP module without an approved roadmap phase | Accepted | PRD §28 scope discipline; pending decisions block specific features. |

Technical decisions recorded here are implementation choices, not substitutes for
the business decisions tracked in [OPEN-DECISIONS.md](OPEN-DECISIONS.md).
