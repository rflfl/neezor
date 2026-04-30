# AGENTS.md — Contexto para Agentes de IA

> Este arquivo fornece contexto rápido sobre o estado atual do projeto Nezor para agentes de IA que forem trabalhar neste código.

---

## Visão Geral

**Nezor** é um SaaS de gestão para salão de beleza. Foco em operação diária: agenda, caixa, clientes, serviços, comissões e visão financeira.

- **Stack:** Laravel 13 + Vue 3 + Inertia + Tailwind CSS + SQLite (dev/test) / MySQL (prod)
- **Autenticação:** Laravel Jetstream + Sanctum
- **Deploy:** Laravel Cloud (https://nezor-main-3kvt0t.free.laravel.cloud)
- **Branch ativa:** `develop`

---

## Status Atual (v0.2.0)

### ✅ Funcionalidades Implementadas

| Módulo | Status | Detalhes |
|--------|--------|----------|
| Autenticação | ✅ | Login, registro, 2FA, recuperação de senha |
| Dashboard | ✅ | KPIs do dia e mês, gráfico de tendência |
| Agenda | ✅ | Calendário diário/semanal/mensal, CRUD de agendamentos |
| Clientes | ✅ | CRUD, busca por nome/telefone, histórico |
| Serviços | ✅ | Catálogo com preço e percentuais de comissão |
| Profissionais | ✅ | CRUD, percentual padrão de comissão |
| Lançamentos Diários | ✅ | Registro rápido de atendimentos, cálculo automático de comissão |
| Caixa | ✅ | Abertura/fechamento, saldo esperado vs. contado |
| **Transações de Caixa** | ✅ **(novo)** | Entradas, saídas, sangrias, suprimentos |
| **Despesas Mensais** | ✅ **(novo)** | 12 categorias, cálculo real de lucro |
| **Relatórios** | ✅ **(novo)** | Filtro por período, lucro = Faturamento - Comissões - Despesas |
| Configurações | ✅ | Perfil, senha, sessões, exclusão de conta |
| Suporte | ✅ | Documentação completa em Markdown |

### ❌ Funcionalidades Pendentes (baixa prioridade)

- [ ] Real-time (Laravel Reverb)
- [ ] E-mails transacionais (Resend)
- [ ] Relatórios em PDF
- [ ] Controle de estoque
- [ ] Programa de fidelidade
- [ ] Emissão fiscal

---

## Estrutura do Projeto

```
nezor/
├── app/
│   ├── Http/Controllers/Api/    # Controllers da API (RESTful)
│   ├── Http/Requests/           # Form Requests (validação)
│   ├── Models/                  # Models Eloquent
│   ├── Policies/                # Policies de autorização
│   └── Providers/               # Service Providers
├── database/
│   ├── factories/               # Factories para testes
│   ├── migrations/              # Migrations
│   └── seeders/                 # Seeders (ProductionSeeder)
├── resources/
│   ├── js/
│   │   ├── Pages/               # Páginas Vue (Inertia)
│   │   ├── Layouts/             # Layouts (AppLayout.vue)
│   │   ├── Components/          # Componentes reutilizáveis
│   │   └── composables/         # Composables (useApi, useMask)
│   └── markdown/
│       └── support.md           # Documentação de suporte
├── docs/technical/
│   └── CHANGELOG.md             # Histórico técnico detalhado
├── routes/
│   ├── web.php                  # Rotas Inertia (páginas Vue)
│   └── api.php                  # Rotas da API
├── tests/Feature/Api/           # Testes de API
└── AGENTS.md                    # Este arquivo
```

---

## Convenções Importantes

### Multi-tenancy
- Todas as tabelas de negócio têm `user_id` (não `organization_id` — decisão de simplificação para MVP)
- Policies verificam `$user->id === $model->user_id`
- Controllers filtram por `$request->user()->id`

### Nomenclatura
- **Controllers:** `PascalCaseController` (`CustomerController.php`)
- **Models:** `PascalCase` singular (`Customer.php`)
- **Migrations:** `YYYY_MM_DD_HHMMSS_create_table_name_table.php`
- **Vue pages:** `PascalCase.vue` (`Customers.vue`)
- **Tests:** `PascalCaseTest.php` (`CustomerApiTest.php`)

### Testes
- Framework: PHPUnit
- Trait: `RefreshDatabase` (SQLite in-memory)
- Factory: `User::factory()->create()` para usuário de teste
- Padrão: `actingAs($user)->getJson('/api/endpoint')`

---

## API Endpoints Principais

```
# Autenticação
POST   /login
POST   /register
POST   /logout

# Dashboard
GET    /api/dashboard

# Core
GET    /api/customers
GET    /api/services
GET    /api/professionals
GET    /api/appointments
GET    /api/daily-service-entries

# Caixa
GET    /api/cash-registers
GET    /api/cash-registers/open
POST   /api/cash-registers
PUT    /api/cash-registers/{id}

# Transações de Caixa (v0.2.0)
GET    /api/cash-transactions
POST   /api/cash-transactions
PUT    /api/cash-transactions/{id}
DELETE /api/cash-transactions/{id}

# Despesas (v0.2.0)
GET    /api/monthly-expenses
POST   /api/monthly-expenses
PUT    /api/monthly-expenses/{id}
DELETE /api/monthly-expenses/{id}
GET    /api/monthly-expenses/summary/totals

# Relatórios (v0.2.0)
GET    /api/reports?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD
```

---

## Regras de Negócio Críticas

1. **Caixa precisa estar aberto** para registrar lançamentos pagos e transações
2. **Comissão** = `valor do serviço × % profissional` (persistido no banco, não calculado on-the-fly)
3. **Lucro** = `Faturamento - Comissões - Despesas` (v0.2.0+)
4. **Transações** afetam `expected_amount` do caixa automaticamente
5. **Fechamento de caixa** é irreversível (lançamentos ficam bloqueados)
6. **Soft delete** em todas as entidades de negócio

---

## Como Rodar Localmente

```bash
# Instalar dependências
composer install
npm install

# Configurar ambiente
cp .env.example .env
php artisan key:generate

# Banco de dados (SQLite para dev/test)
php artisan migrate
php artisan db:seed --class=ProductionSeeder

# Build do frontend
npm run build

# Testes
php artisan test

# Servidor de desenvolvimento
php artisan serve
npm run dev
```

---

## Deploy

- **Plataforma:** Laravel Cloud
- **Banco:** MySQL Hostinger (externo)
- **Build command:** `npm install && npm run build`
- **Deploy command:** `php artisan migrate --force && php artisan db:seed --class=ProductionSeeder --force`

Para deploy: push para `main`, Laravel Cloud faz deploy automático.

---

## Documentação do Usuário

Disponível em `/suporte` (após login) ou em `resources/markdown/support.md`.

---

## Próximos Passos (Roadmap)

### Curto prazo
- [ ] Deploy das migrations v0.2.0 em produção
- [ ] Testes manuais pós-deploy
- [ ] Ajustes de UX com base em feedback

### Médio prazo
- [ ] CI/CD com GitHub Actions
- [ ] Real-time (Laravel Reverb)
- [ ] E-mails transacionais (Resend)
- [ ] Relatórios em PDF

### Longo prazo
- [ ] Estoque
- [ ] Fidelidade/cashback
- [ ] Emissão fiscal
- [ ] App mobile

---

## Quando este arquivo foi atualizado?

**Última atualização:** 29/04/2025 (v0.2.0)  
**Próxima revisão recomendada:** após implementação de novas funcionalidades

---

> **Dica para agentes:** antes de começar a trabalhar, leia `docs/technical/CHANGELOG.md` para entender o histórico completo e as decisões arquiteturais. Consulte `resources/markdown/support.md` para entender o fluxo do usuário.
