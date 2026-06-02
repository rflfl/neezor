# AGENTS.md — Contexto para Agentes de IA

> Contexto rápido sobre o projeto Neezor (SaaS gestão para salão de beleza).
> Leia também: `docs/technical/CHANGELOG.md` para histórico arquitetural detalhado.

---

## Stack & Setup

- **Stack:** Laravel 13 + Vue 3 + Inertia + Tailwind CSS + SQLite (dev/test) / MySQL (prod)
- **Auth:** Laravel Jetstream + Sanctum
- **Branch ativa:** `develop`

```bash
# Setup completo
composer run setup

# Dev (4 processos concurrently: server, queue, logs, vite)
composer run dev

# Testes
composer run test          # clear config + run
php artisan test           # equivalent

# Single test
php artisan test --filter=CustomerApiTest
```

**Testes:** PHPUnit, SQLite in-memory, `RefreshDatabase`, 97 passando (231 assertions).

---

## Multi-tenancy (v0.3.0) — O que você PRECISA saber

Todas as tabelas de negócio têm `organization_id` (NÃO `user_id`). Isso afeta tudo:

- **Trait:** `BelongsToOrganization` aplica Global Scope automático + auto-preenche `organization_id` no `creating`
- **Relação:** `users` ↔ `organizations` via `organization_user` pivot com `role` (`admin`, `attendant`)
- **Resolution:** `TenantMiddleware` → `SubdomainTenantFinder` → fallback `UserCurrentOrganizationFinder`
- **Singleton:** `TenantManager::setCurrentTenant($organization)` / `getCurrentTenant()`
- **Policies:** verificam `$user->belongsToOrganization($model->organization_id)`
- **Controllers:** NÃO filtram manualmente; confiam no Global Scope + Policy
- **Testes:** `TestCase::setUp()` cria org padrão e seta tenant; `UserFactory` auto-anexa usuário à org atual

**Atenção:** `created_by`, `opened_by`, `closed_by` são `user_id` (quem fez a ação, não tenant).

---

## Regras de Negócio Críticas

1. **Caixa precisa estar aberto** para registrar lançamentos pagos e transações
2. **Comissão** = `valor × % profissional` (persistido, não calculado on-the-fly)
3. **Lucro** = `Faturamento - Comissões - Despesas`
4. **Transações** afetam `expected_amount` do caixa automaticamente
5. **Fechamento de caixa** é irreversível
6. **Soft delete** em todas as entidades de negócio
7. **Tentativa de acesso sem tenant válido** → HTTP 403 (Security hardening mais recente)

---

## Estrutura do Projeto

```
app/
├── Http/Controllers/Api/    # Controllers RESTful
├── Http/Requests/            # Form Requests (validação)
├── Http/Middleware/          # TenantMiddleware
├── Models/                   # Eloquent models
├── Models/Concerns/          # BelongsToOrganization trait
├── Multitenancy/             # Tenant finders e TenantManager
├── Policies/                 # Authorization
└── Services/                 # TenantManager singleton

database/
├── factories/                # Factories para testes
├── migrations/               # Migrations
└── seeders/                  # ProductionSeeder (re-seeding em prod)

resources/js/
├── Pages/                    # Vue pages via Inertia (alias `@/Pages/`)
├── Layouts/                  # Layouts Inertia (`@/Layouts/`)
├── Components/               # Jetstream / app (`@/Components/`)
├── components/ui/            # UI primitives shadcn (`@/components/ui/`)
├── composables/              # useApi, useMask (`@/composables/`)
└── lib/                      # utils (`@/lib/`)

routes/
├── web.php                   # Inertia (páginas Vue)
└── api.php                   # API RESTful

tests/Feature/Api/            # Testes de API
```

---

## API Endpoints Principais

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

---

## Convenções

- **Controllers:** `PascalCaseController` | **Models:** `PascalCase` singular
- **Vue pages:** `PascalCase.vue` | **Tests:** `PascalCaseTest.php`
- **Migrations:** `YYYY_MM_DD_HHMMSS_create_table_name_table.php`
- **Imports Vue (Linux, case-sensitive):** use exatamente `@/Layouts/`, `@/Components/`, `@/Pages/` (PascalCase). UI em `@/components/ui/`. Nunca `@/layouts/` nem `@/components/` para pastas PascalCase. Rode `npm run check:imports` antes de commitar front-end.
- Test pattern: `actingAs($user)->getJson('/api/endpoint')`
- `composer run setup` não instala deps npm (flag `--ignore-scripts`) — rode `npm install` separadamente se precisar

---

## Pendências conhecidas

- Real-time (Laravel Reverb) — não implementado
- E-mails transacionais (Resend) — não implementado
- Relatórios em PDF — não implementado