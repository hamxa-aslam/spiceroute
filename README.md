# Spice Route — Wholesale Distribution ERP

[![Laravel 13](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com)
[![React 19](https://img.shields.io/badge/React-19.x-blue.svg)](https://react.dev)
[![TypeScript](https://img.shields.io/badge/TypeScript-Strict-blue.svg)](https://www.typescriptlang.org)
[![PostgreSQL](https://img.shields.io/badge/PostgreSQL-17-blue.svg)](https://www.postgresql.org)
[![Redis](https://img.shields.io/badge/Redis-7-red.svg)](https://redis.io)
[![Coolify Ready](https://img.shields.io/badge/Coolify-Ready-purple.svg)](https://coolify.io)

Spice Route is a wholesale distribution management system for food and grocery
distribution: inventory, customers, wholesale sales, field/van distribution,
employees, commissions and double-entry accounting — with an offline-first
salesman app and a backend that is the authoritative source of truth.

> **Current status:** Foundation milestone. Authentication, the admin shell and
> the Spice Route design system are live. Role-based access control, business
> settings and the ERP domain modules are the next phases. The application does
> not display placeholder business data.

- **Currency / timezone:** PKR · Asia/Karachi
- **Primary docs:** [PRD analysis](docs/PRD-ANALYSIS.md) ·
  [Architecture](docs/SYSTEM-ARCHITECTURE.md) ·
  [Database](docs/DATABASE-DESIGN.md) ·
  [API](docs/API-ARCHITECTURE.md) ·
  [Business rules](docs/BUSINESS-RULES.md) ·
  [Open decisions](docs/OPEN-DECISIONS.md) ·
  [Roadmap](docs/DEVELOPMENT-ROADMAP.md) ·
  [Design system](docs/DESIGN-SYSTEM.md)

---

## 1. System Overview & Technology Stack

| Layer | Technology | Key Capabilities |
| :--- | :--- | :--- |
| **Backend API** | **Laravel 13** on **PHP 8.3+** (image: 8.4-FPM) | Sanctum SPA session auth, Form Requests, API Resources, Gates/Policies, Monolog request correlation. |
| **Frontend SPA** | **React 19** + **TypeScript** (strict) | Vite 8, TanStack Query 5, React Router 7, Tailwind CSS 4, React Hook Form + Zod, accessible UI primitives, error boundary. |
| **Mobile app** | **Flutter** (Android) | Offline-first catalogue, orders, payments and sync (Phase 5). |
| **Gateway** | **Nginx 1.27** | Traefik-aware reverse proxy for `/api/*` and `/sanctum/*`, static assets, SPA fallback. |
| **Database** | **PostgreSQL 17** (Alpine) | Persistent volume, health checks, exact numeric money/quantity. |
| **Cache & Queue** | **Redis 7** (Alpine) | Sessions, cache, AOF queue with worker and scheduler. |
| **DevOps** | **Docker Compose** + **Coolify** | Production base compose + local developer override. |

---

## 2. Quick Start

### Prerequisites

- Docker Engine 24+ & Docker Compose v2.20+
- Optional for host-level development: PHP 8.3+, Composer 2.7+, Node.js 22+, npm 10+

### Setup and launch

```bash
# 1. Clone repository
git clone <repo-url> spiceroute
cd spiceroute

# 2. Generate env files, install dependencies, generate the app key
make setup

# 3. Start the full container stack (development mode with exposed ports)
make up
```

Once running:

- **Application:** [http://localhost:8080](http://localhost:8080)
- **API health:** [http://localhost:8080/api/v1/health](http://localhost:8080/api/v1/health)
- **Nginx health:** [http://localhost:8080/nginx-health](http://localhost:8080/nginx-health)
- **PostgreSQL:** `localhost:5433` — DB `thinkcode`, user `thinkcode_user`, password `thinkcode_db_secret`
- **Redis:** `localhost:6379` — password `thinkcode_redis_secret`

> The database/Redis identifiers are legacy infrastructure names retained so the
> existing Docker volumes and compose configuration keep working. They are not
> product branding and can be renamed in a dedicated infrastructure migration.

### Default developer account

- **Email:** `admin@spiceroute.dev`
- **Password:** `password`

Seeded only in local/testing. In production the seeder skips demo credentials.
Use the **Fill demo credentials** button on the login screen during development.

---

## 3. Developer Workflow

### Option A — Full Dockerized Stack (`make up`)

Runs `nginx`, `backend`, `queue`, `scheduler`, `postgres` and `redis`.

```bash
make up         # start containers
make logs       # follow all logs
make ps         # health status
make down       # stop and remove
```

### Option B — Hybrid Host Iteration (instant HMR)

Run PostgreSQL and Redis in Docker, Laravel and Vite on the host:

```bash
make up-deps      # PostgreSQL + Redis only
make dev-backend  # Laravel API on http://localhost:8000
make dev-frontend # Vite on http://localhost:5173 (proxies /api and /sanctum)
```

---

## 4. Makefile Commands

| Command | Action |
| :--- | :--- |
| `make setup` | Create `.env`, install Composer/npm dependencies, generate the app key. |
| `make up` | Build and start all six containers with dev port mappings. |
| `make up-deps` | Start PostgreSQL and Redis only. |
| `make down` | Stop and remove containers and the local network. |
| `make restart` | Rebuild and restart the stack. |
| `make logs` | Tail logs for all services. |
| `make ps` | List containers and health status. |
| `make migrate` | Run migrations inside the backend container. |
| `make seed` | Seed baseline data inside the backend container. |
| `make test` | Run backend (PHPUnit) and frontend (Vitest) suites. |
| `make test-backend` | Run backend tests. |
| `make test-frontend` | Run frontend tests. |
| `make build` | Build the frontend bundle and Docker images. |
| `make clean` | Purge caches, build artifacts and test logs. |

---

## 5. API Conventions & Authentication

All endpoints are versioned under `/api/v1`.

```text
GET    /sanctum/csrf-cookie     Initialize CSRF protection for the SPA session
POST   /api/v1/auth/login       Login via session cookie (5 req/min)
POST   /api/v1/auth/register    Register (disabled by default; enable only via ALLOW_REGISTRATION=true for explicit local/demo use)

> Security defaults: `ALLOW_REGISTRATION=false` and `DEMO_ENDPOINTS_ENABLED=false`.
> Demo/diagnostic endpoints (`/api/v1/tasks`, `/api/v1/queue-test`, `/api/v1/admin-check`) return 404 unless `DEMO_ENDPOINTS_ENABLED=true` is explicitly set in a local/demo environment. `POST /api/v1/queue-test` also requires `settings.manage` permission.
GET    /api/v1/auth/me          Current authenticated user
POST   /api/v1/auth/logout      End session / revoke current token
POST   /api/v1/tokens           Issue a personal access token (7-day default)
GET    /api/v1/tokens           List active tokens
DELETE /api/v1/tokens/current   Revoke the requesting token
DELETE /api/v1/tokens/{id}      Revoke an owned token
GET    /api/v1/health/live      Liveness check
GET    /api/v1/health/ready     Deep readiness check (DB, Redis)
GET    /api/v1/health           Readiness alias
```

Foundation diagnostics (`/api/v1/tasks`, `/api/v1/queue-test`,
`/api/v1/admin-check`) exist to verify the platform and will be removed or gated
before the ERP modules ship.

### Authentication models

1. **First-party SPA sessions (cookies)** — the SPA fetches the CSRF cookie,
   sends `X-XSRF-TOKEN` on writes with credentials, and uses an HttpOnly session.
2. **Bearer tokens** — mobile and API clients issue named, expiring tokens; tokens
   are stored hashed and revoked on logout.

See [API Architecture](docs/API-ARCHITECTURE.md) for the full conventions,
envelopes, idempotency and planned resource surface.

---

## 6. Production Deployment (Coolify)

1. Create a **Docker Compose** service in Coolify and connect this repository.
2. Select `infra/docker-compose.yml`.
3. Copy `infra/coolify/.env.example` into the environment variables and set
   strong `DB_PASSWORD` / `REDIS_PASSWORD`.
4. Assign the domain to the **`nginx`** service, internal port `80`.
5. Deploy. Coolify builds the images, initialises PostgreSQL/Redis, applies
   migrations on the explicit trigger, warms caches and routes via Traefik.

The entrypoint aborts if `APP_KEY` is missing in production. Set
`RUN_MIGRATIONS=true` only when you intend to migrate on deploy.

---

## 7. Backup & Restore

### Backup PostgreSQL

```bash
docker compose --env-file .env -f infra/docker-compose.yml exec -T postgres \
  pg_dump -U thinkcode_user -F c -b -v -f /tmp/backup.dump thinkcode

docker compose --env-file .env -f infra/docker-compose.yml cp postgres:/tmp/backup.dump ./spiceroute_backup.dump
```

### Restore PostgreSQL

```bash
docker compose --env-file .env -f infra/docker-compose.yml cp ./spiceroute_backup.dump postgres:/tmp/restore.dump

docker compose --env-file .env -f infra/docker-compose.yml exec -T postgres \
  pg_restore -U thinkcode_user -d thinkcode --clean --if-exists -v /tmp/restore.dump
```

Redis uses AOF persistence for sessions and queues. It is not a substitute for
database backups.

---

## 8. Documentation

| Document | Contents |
| :--- | :--- |
| [PRD Analysis](docs/PRD-ANALYSIS.md) | Structured analysis of the authoritative PRD. |
| [System Architecture](docs/SYSTEM-ARCHITECTURE.md) | Containers, layers, auth, posting and sync design. |
| [Database Design](docs/DATABASE-DESIGN.md) | Current schema, conventions and planned domain model. |
| [API Architecture](docs/API-ARCHITECTURE.md) | Conventions, current endpoints and planned surface. |
| [Business Rules](docs/BUSINESS-RULES.md) | Enforceable invariants with stable IDs. |
| [Open Decisions](docs/OPEN-DECISIONS.md) | The 17 PRD decisions; Pending items block features. |
| [Development Roadmap](docs/DEVELOPMENT-ROADMAP.md) | Phases, exit gates, risks and definition of done. |
| [Design System](docs/DESIGN-SYSTEM.md) | Palette, type, components, motion, accessibility. |
| [PRD summary](docs/PRD.md) | Concise in-repo product requirements reference. |
| [Technical design](docs/DESIGN.md) | Infrastructure and security design notes. |
| [Database operations](docs/DB.md) | Operational database notes. |
| [Agent guidelines](docs/AGENT.md) | Contributor and AI agent working rules. |

---

## 9. Engineering Standards

- Backend authoritative; no business rule is trusted from the client.
- Inventory and accounting are append-only ledgers; balances are derived.
- Stock/finance writes are transactional and idempotent.
- Posted transactions, audit events and movements are immutable.
- Permissions are enforced server-side with policies and tests.
- No fake data, dead buttons or out-of-scope modules.
- Pending business decisions are never guessed.

Before submitting work, run `php artisan test` (backend), `npm run test`,
`npm run lint` and `npm run build` (frontend).
