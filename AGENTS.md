# AGENTS.md — Contexto para Agentes de IA

> Contexto rápido sobre o projeto Neezor (SaaS gestão para salão de beleza).
> Leia também: `docs/technical/CHANGELOG.md` para histórico arquitetural detalhado.
> Para o console de super-admin: `docs/technical/SUPER_ADMIN_SETUP.md`.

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

**Testes:** PHPUnit, SQLite in-memory, `RefreshDatabase`, ~800 passando (~2.500 assertions) — inclui suítes Admin (TenantManagement, UserManagement, Impersonation, AuditLog, BillingPages, etc.).

**Composer local (PHP 8.4+):** O pacote `php-symfony-console` do sistema (v5.4.4) gera dezenas de `Deprecation Notice: ... Implicitly marking parameter as nullable` ao rodar `composer run dev` no PHP 8.4+. Solução: o projeto inclui `composer.phar` na raiz (v2.10.1, ignorado pelo git). Se o composer do sistema estiver sendo chamado, instale o phar local com:

```bash
curl -fsSL -o composer.phar https://getcomposer.org/download/latest-stable/composer.phar
chmod +x composer.phar
```

---

## Multi-tenancy (v0.3.0) — O que você PRECISA saber

Todas as tabelas de negócio têm `organization_id` (NÃO `user_id`). Isso afeta tudo:

- **Trait:** `BelongsToOrganization` aplica Global Scope automático + auto-preenche `organization_id` no `creating`
- **Relação:** `users` ↔ `organizations` via `organization_user` pivot com `role` (`admin`, `attendant`)
- **Resolution:** `TenantMiddleware` → `UserCurrentOrganizationFinder` — via `current_organization_id` do usuário autenticado (fallback: primeira org ativa/trial). Domínio único, sem roteamento por subdomínio.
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
├── api.php                   # API RESTful
├── admin.php                 # Console super-admin (Inertia) — só super-admins
└── api-admin.php             # Console super-admin (JSON) — só super-admins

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

## Super-Admin (Console global)

Console cross-tenant em `/admin/*` para o founder. **Promoção apenas via CLI** — `php artisan make:super-admin {email}`. Nenhum super-admin é seedado em produção por design (ADR-001).

- **Flag:** `users.is_super_admin` | **Gate:** `access-admin` | **Middleware:** `super-admin` (alias) → `EnsureSuperAdmin`
- **Sem-tenant:** `EnsureSuperAdmin` chama `TenantManager::clearCurrentTenant()` — queries rodam sem `BelongsToOrganization` scope (ADR-002)
- **Impersonação:** signed route 15min + token DB single-use SHA-256 (ADR-003) | `POST /admin/impersonation/exit` é a única saída
- **Billing:** `BillingProvider` interface + `ManualBillingProvider` (MVP); stubs Asaas/Stripe (ADR-004)
- **Audit:** toda ação state-changing grava em `audit_logs` com `reason` obrigatória
- **Setup, comandos, rotas, smoke test:** ver `docs/technical/SUPER_ADMIN_SETUP.md`

---

## Pendências conhecidas

- Real-time (Laravel Reverb) — não implementado (sem `Broadcast::`/`ShouldBroadcast` no código; `BROADCAST_CONNECTION` default é `log`)

E-mails transacionais (Resend) e relatórios em PDF **já estão implementados** — não são mais
pendências. Ver `app/Mail/` (confirmação/status de agendamento disparam via listener de evento,
lembretes e relatório mensal são agendados em `routes/console.php`) e
`ReportsController::pdf()` (`GET /reports/pdf`, via `barryvdh/laravel-dompdf`). Esta lista estava
desatualizada até 2026-08-01 — confirme no código antes de confiar cegamente nela.