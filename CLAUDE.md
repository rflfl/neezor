# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Neezor — a multi-tenant SaaS for beauty-salon management (agenda, cash register, customers, services, commissions, financial reports). Backend in Portuguese-domain terms; see `AGENTS.md` for a dense Portuguese-language contributor brief and `docs/technical/CHANGELOG.md` for architectural history.

**Stack:** Laravel 13 + Vue 3 + Inertia + Tailwind CSS. SQLite in-memory for tests, PostgreSQL in prod (SQLite also works for local dev per `AGENTS.md`). Auth via Laravel Jetstream + Sanctum. Queue: Redis (sync in tests). Email: Resend. Realtime: Laravel Reverb (not yet implemented, see Known Gaps).

## Commands

```bash
# Full setup (composer install, .env, key:generate, migrate, npm install --ignore-scripts, build)
composer run setup

# Dev — runs server, queue:listen, pail (logs), and vite concurrently
composer run dev

# Run full test suite (clears config first)
composer run test
php artisan test                              # equivalent, no config:clear

# Run a single test file / filter by name
php artisan test --filter=CustomerApiTest
php artisan test tests/Feature/Api/CustomerApiTest.php

# Asaas sandbox integration tests (read-only, skipped unless credentials set)
php artisan test --group=asaas-sandbox        # requires ASAAS_API_KEY + ASAAS_SANDBOX=true in .env

# Frontend build
npm run dev            # vite dev server (normally run via `composer run dev`)
npm run build

# Verify Vue import casing matches PascalCase folder conventions (Linux is case-sensitive)
npm run check:imports   # run before committing frontend changes

# PHP code style (Laravel Pint, preset "laravel")
vendor/bin/pint
```

Note: `composer run setup` installs npm deps with `--ignore-scripts` — run `npm install` separately if native build scripts are needed.

**Local composer quirk (PHP 8.4+):** the system's `php-symfony-console` may spam deprecation notices under `composer run dev`. The repo vendors `composer.phar` at root (gitignored) as the workaround — if it's missing, redownload per `AGENTS.md`.

## Architecture

### Multi-tenancy (core concept — read before touching any business model)

Every business table has `organization_id` (never `user_id` for ownership).

- **`BelongsToOrganization` trait** (`app/Models/Concerns/`): applies a global Eloquent scope and auto-fills `organization_id` on `creating`. Business models use this trait — controllers do **not** filter by tenant manually; they rely on the global scope + Policy checks (`$user->belongsToOrganization($model->organization_id)`).
- **Resolution:** `TenantMiddleware` → `UserCurrentOrganizationFinder` (`app/Multitenancy/`) — resolves the tenant from the authenticated user's `current_organization_id`, falling back to their first active/trial org. Single application domain — no subdomain-based routing.
- **Singleton:** `TenantManager::setCurrentTenant($organization)` / `getCurrentTenant()` / `clearCurrentTenant()`.
- **Users ↔ organizations:** many-to-many via `organization_user` pivot with a `role` column (`admin`, `attendant`).
- **Exception:** `created_by`, `opened_by`, `closed_by` columns hold a `user_id` (who acted), not tenant identity — don't confuse these with tenant scoping.
- **Tests:** `TestCase::setUp()` creates a default org and sets it as the current tenant; `UserFactory` auto-attaches new users to the current org.
- Requests without a resolvable tenant get HTTP 403.

### Billing / subscriptions

`app/Services/Billing/` implements a `BillingProvider` interface with `ManualBillingProvider` (MVP/manual ops) and provider integrations `AsaasBillingProvider` / `StripeBillingProvider` (stub), selected via `BillingProviderResolver`. Asaas API access itself lives in `app/Services/Asaas/` (`AsaasClient` + DTOs in `Services/Asaas/Dto/`), with typed exceptions in `app/Exceptions/Asaas/` (auth/not-found/server) and business-rule exceptions in `app/Exceptions/Billing/` (plan limits, archived plans, suspended orgs, no active subscription). Plan defaults and entitlement/cap logic: `app/Support/Billing/PlanDefaults.php`, `Services/Billing/PlanEntitlement.php`, `Services/Billing/CapDecision.php`. Webhooks land in `app/Http/Controllers/Webhooks/` (routed via `routes/webhooks.php`).

Integration tests against the live Asaas sandbox (`tests/Integration/AsaasSandboxTest.php`, `#[Group('asaas-sandbox')]`) are strictly read-only (GET only, never mutates sandbox data) and auto-skip unless `ASAAS_API_KEY`/`ASAAS_SANDBOX` are configured.

### Super-admin console

Cross-tenant console at `/admin/*` for the founder, fully separate from tenant-scoped app routes:

- Flag: `users.is_super_admin`. Gate: `access-admin`. Middleware alias `super-admin` → `EnsureSuperAdmin`, which calls `TenantManager::clearCurrentTenant()` so queries run without the `BelongsToOrganization` scope.
- Promotion is CLI-only: `php artisan make:super-admin {email}`. No super-admin is ever seeded in production (by design — see ADRs in `docs/technical/SUPER_ADMIN_SETUP.md`).
- Impersonation: signed route, 15-minute expiry, single-use SHA-256 DB token. `POST /admin/impersonation/exit` is the only way out.
- Every state-changing admin action writes to `audit_logs` with a mandatory `reason`.
- Routes: `routes/admin.php` (Inertia pages) and `routes/api-admin.php` (JSON), both super-admin only. Controllers in `app/Http/Controllers/Admin/`, requests in `app/Http/Requests/Admin/`, services in `app/Services/Admin/`.
- Full setup/commands/routes/smoke test: `docs/technical/SUPER_ADMIN_SETUP.md`.

### Critical business rules

1. The cash register (`caixa`) must be open to record paid entries/transactions.
2. Commission = `amount × professional's %`, persisted at time of entry, not recomputed later.
3. Profit = Revenue − Commissions − Expenses.
4. Transactions automatically affect the cash register's `expected_amount`.
5. Closing a cash register is irreversible.
6. Soft deletes on all business entities.

### Directory map

```
app/
├── Http/Controllers/Api/    # Tenant-scoped RESTful controllers
├── Http/Controllers/Admin/  # Super-admin controllers
├── Http/Controllers/Webhooks/
├── Http/Requests/           # Form Requests (validation), .../Admin/ for admin console
├── Http/Middleware/         # TenantMiddleware, EnsureSuperAdmin
├── Models/                  # Eloquent models
├── Models/Concerns/         # BelongsToOrganization
├── Multitenancy/            # Tenant finders + TenantManager
├── Policies/                # Authorization (organization_id checks)
├── Services/                # TenantManager singleton, Admin/, Asaas/, Billing/
├── Support/Billing/         # Plan defaults
└── Exceptions/Asaas/, Exceptions/Billing/

database/
├── factories/                # Test factories
├── migrations/
└── seeders/                  # ProductionSeeder (re-seeding in prod)

resources/js/
├── Pages/                    # Inertia Vue pages          → alias @/Pages/
├── Layouts/                  # Inertia layouts            → alias @/Layouts/
├── Components/               # Jetstream/app components   → alias @/Components/
├── components/ui/            # shadcn/vue UI primitives   → alias @/components/ui/
├── composables/              # useApi, useMask             → alias @/composables/
└── lib/                      # utils                       → alias @/lib/

routes/
├── web.php          # Inertia pages (tenant app)
├── api.php           # Tenant-scoped REST API
├── admin.php         # Super-admin Inertia console
├── api-admin.php     # Super-admin JSON API
└── webhooks.php       # External webhooks (e.g. Asaas)

tests/
├── Unit/                     # Policies, Multitenancy, Models, Services, Support, Exceptions
├── Feature/                  # Api, Admin, Console, Database, Mail, Webhooks, Jobs, Http, Smoke
└── Integration/               # Live sandbox tests (gated, see above)
```

### Key API endpoints

```
POST   /login, /register, /logout
GET    /api/dashboard
GET    /api/customers, /api/services, /api/professionals, /api/appointments
GET    /api/daily-service-entries
GET    /api/cash-registers, GET /api/cash-registers/open, POST/PUT /api/cash-registers
GET    /api/cash-transactions, POST/PUT/DELETE /api/cash-transactions
GET    /api/monthly-expenses, POST/PUT/DELETE /api/monthly-expenses, GET /api/monthly-expenses/summary/totals
GET    /api/reports?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD
```

## Conventions

- Controllers: `PascalCaseController`. Models: `PascalCase` singular. Vue pages: `PascalCase.vue`. Tests: `PascalCaseTest.php`. Migrations: `YYYY_MM_DD_HHMMSS_create_table_name_table.php`.
- **Vue import casing is load-bearing on Linux** (case-sensitive filesystem): always use `@/Layouts/`, `@/Components/`, `@/Pages/` (PascalCase) and `@/components/ui/` (lowercase) exactly — never `@/layouts/` or `@/components/` for the PascalCase folders. Run `npm run check:imports` before committing frontend changes.
- Feature/API test pattern: `actingAs($user)->getJson('/api/endpoint')`.
- Lint: Laravel Pint with the `laravel` preset (`.styleci.yml`), `no_unused_imports` disabled.

## Known gaps (not yet implemented)

- Real-time updates via Laravel Reverb (no `Broadcast::`/`ShouldBroadcast` usage anywhere yet; `BROADCAST_CONNECTION` defaults to `log`)

Transactional email (Resend) and PDF reports are **implemented**, not gaps — see `app/Mail/` (appointment confirmation/status-change fire via event listeners, reminders and monthly reports are scheduled in `routes/console.php`) and `ReportsController::pdf()` (`GET /reports/pdf`, `barryvdh/laravel-dompdf`). This list was stale as of 2026-08-01; verify against the code before trusting it further, same as everything else in this file.
