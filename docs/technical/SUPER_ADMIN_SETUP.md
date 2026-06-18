# Super-Admin Dashboard — Setup & Testing Guide

> Console de administração global do Neezor — dá ao founder visibilidade e controle sobre todo o ambiente multi-tenant.
> Acessível em `/admin/*` (Inertia) e `/api/admin/*` (JSON).

---

## Visão geral

| Aspecto | Detalhe |
|---------|---------|
| **Rota Inertia** | `/admin` (dashboard) + `/admin/{tenants,users,audit-log,billing/*,help}` |
| **Rota API** | `/api/admin/*` (prefixo: rotas Inertia em `routes/admin.php`, API em `routes/api-admin.php`) |
| **Middleware** | `super-admin` (alias) → `EnsureSuperAdmin` + auth |
| **Gate** | `access-admin` (definido em `AppServiceProvider`, lê `is_super_admin` no `User`) |
| **Flag** | `users.is_super_admin` (boolean, default `false`) |
| **Promoção** | **Apenas via CLI** — `php artisan make:super-admin {email}` |
| **Sem-tenant** | `EnsureSuperAdmin` chama `TenantManager::clearCurrentTenant()` — queries rodam cross-tenant |
| **Auditoria** | Toda ação state-changing grava em `audit_logs` (F7) com `actor_id`, `action`, `metadata.reason` |

---

## 1. Setup do banco (primeira vez)

A feature depende de tabelas adicionais (`plans`, `subscriptions`, `audit_logs`, `impersonation_tokens`) e da coluna `is_super_admin` em `users`. Rode:

```bash
# Migrations + seed (inclui PlanSeeder com 3 planos de lançamento)
php artisan migrate:fresh --seed

# Ou incrementalmente se já existir dados:
php artisan migrate
php artisan db:seed --class=PlanSeeder
```

Sem o `PlanSeeder`, novos cadastros falham — `CreateNewUser` agora delega a `BillingProvider::startTrial` que busca o plano `slug='basic'`.

---

## 2. Criar um super-admin

A única forma de promoção é via comando artisan (`app/Console/Commands/MakeSuperAdmin.php`). A promoção é registrada em `audit_logs` com `action='super_admin.grant'` (ou `super_admin.revoke`).

```bash
# 2.1. Garantir que o usuário existe (criar via registro / factory / seeder)
# Via tinker:
php artisan tinker
> \App\Models\User::factory()->create([
    'email' => 'founder@neezor.com',
    'password' => bcrypt('change-me-now'),
    'name' => 'Founder',
])

# 2.2. Promover a super-admin
php artisan make:super-admin founder@neezor.com

# Output esperado:
# User 'founder@neezor.com' is now a super-admin.

# 2.3. Revogar (se precisar)
php artisan make:super-admin founder@neezor.com --revoke
```

**Restrição de produção:** `ProductionSeeder` **não** cria super-admin. O fluxo acima é o único caminho (por design — ADR-001).

---

## 3. Acessar o dashboard

1. Inicie o servidor de dev: `composer run dev`
2. Faça login em `http://localhost/login` com o email promovido
3. Acesse `http://localhost/admin` — você verá o dashboard com KPIs, gráficos, tabela de tenants
4. O link **"Admin Console"** aparece automaticamente no top-bar do `AppLayout.vue` para super-admins

### Páginas disponíveis em `/admin/*`

| URL | Função |
|-----|--------|
| `/admin` | Dashboard (KPIs, MRR donut, aquisição 30/90d, tenants menos ativos) |
| `/admin/tenants` | Lista paginada/filtrável de tenants (cross-tenant) |
| `/admin/tenants/{id}` | Detalhe + ações: suspend, reactivate, change plan, change status, extend trial |
| `/admin/users` | Diretório cross-tenant de usuários |
| `/admin/users/{id}` | Detalhe + ações: impersonate, force password reset |
| `/admin/audit-log` | Audit log com filtros + export CSV |
| `/admin/billing/plans` | CRUD do catálogo de planos |
| `/admin/billing/subscriptions` | Lista de assinaturas |
| `/admin/billing/invoices` | Eventos de fatura |
| `/admin/help` | Página de ajuda estática |

### API JSON

| Endpoint | Função |
|----------|--------|
| `GET /api/admin/metrics?range=7d\|30d\|90d` | Métricas do dashboard (cache 60s) |
| `POST /api/admin/tenants/{org}/suspend` | Suspender (body: `reason`) |
| `POST /api/admin/tenants/{org}/reactivate` | Reativar |
| `POST /api/admin/tenants/{org}/change-plan` | Trocar plano |
| `POST /api/admin/tenants/{org}/change-status` | Trocar status |
| `POST /api/admin/tenants/{org}/extend-trial` | Estender trial |
| `POST /api/admin/users/{user}/impersonate` | Emitir magic link (body: `reason`) |
| `POST /api/admin/users/{user}/force-password-reset` | Forçar reset de senha |
| `POST /api/admin/billing/plans` | Criar plano |
| `PUT  /api/admin/billing/plans/{plan}` | Atualizar plano |
| `POST /api/admin/billing/plans/{plan}/archive` | Arquivar plano |
| `GET  /api/admin/audit-log/export.csv` | Exportar audit log |

---

## 4. Testes automatizados

A feature tem **~80 testes** organizados em `tests/Feature/Admin/` e `tests/Unit/`:

```bash
# Rodar todos os testes da feature
php artisan test --filter=Admin

# Suites específicas
php artisan test tests/Feature/Admin/SuperAdminAccessTest.php
php artisan test tests/Feature/Admin/DashboardMetricsTest.php
php artisan test tests/Feature/Admin/DashboardEmptyStateTest.php
php artisan test tests/Feature/Admin/TenantManagementTest.php   # 30 testes
php artisan test tests/Feature/Admin/UserManagementTest.php    # 12 testes
php artisan test tests/Feature/Admin/ImpersonationMagicLinkTest.php  # 33 testes
php artisan test tests/Feature/Admin/AuditLogTest.php          # 17 testes
php artisan test tests/Feature/Admin/BillingPagesTest.php
php artisan test tests/Feature/Admin/BillingPlanIntegrationTest.php
php artisan test tests/Feature/Console/MakeSuperAdminTest.php
php artisan test tests/Unit/Services/Admin/PlatformMetricsServiceTest.php
php artisan test tests/Unit/Services/Billing/ManualBillingProviderTest.php
php artisan test tests/Unit/Models/UserTest.php
```

**Convenção dos testes admin:** `AdminTestCase` (em `tests/Feature/Admin/AdminTestCase.php`) chama `TenantManager::clearCurrentTenant()` no `setUp()` e cria um super-admin automaticamente — não precisa setup manual.

---

## 5. Smoke test manual (5 min)

1. `php artisan migrate:fresh --seed`
2. Criar usuário: `php artisan tinker --execute='\App\Models\User::factory()->create(["email" => "me@test.com", "password" => bcrypt("password")])'`
3. Promover: `php artisan make:super-admin me@test.com`
4. `composer run dev`
5. Login em `http://localhost/login` com `me@test.com` / `password`
6. Verificar:
   - [ ] Link "Admin Console" aparece no top-bar
   - [ ] `/admin` retorna 200 com KPIs
   - [ ] `/admin/tenants` lista pelo menos 1 tenant (seed)
   - [ ] Suspender um tenant → registro aparece em `/admin/audit-log`
   - [ ] Impersonar um admin de tenant → banner persistente aparece → exit limpa sessão
   - [ ] Tentar `/admin` com usuário não-super-admin → HTTP 403

---

## 6. ADRs e referência

Decisões arquiteturais documentadas em `.compozy/tasks/super-admin-dashboard/adrs/`:

- **ADR-001** — Pluggable Platform Console em `/admin/*` (não subdomínio, não ferramenta terceira)
- **ADR-002** — No-tenant mode: `EnsureSuperAdmin` limpa tenant; `BelongsToOrganization` bypass automático via `if ($tenantId)` guard
- **ADR-003** — Impersonação two-layer: signed route (transporte) + token DB-backed (uso único, SHA-256)
- **ADR-004** — Billing pluggável: interface `BillingProvider` + `ManualBillingProvider` (MVP) + stubs Asaas/Stripe

PRD, TechSpec e task files em `.compozy/tasks/super-admin-dashboard/`.
