# Histórico Técnico — Nezor

> Controle interno de atualizações, alterações e decisões arquiteturais do projeto.
> **Lido por agentes de IA:** este documento resume o estado atual do projeto para facilitar o contexto.

---

## [0.2.0] — 2025-04-29

### Commit principal
Sessão de desenvolvimento — implementação das funcionalidades de alta prioridade pós-deploy MVP.

### Status do Projeto
**Fase:** MVP Operacional em Produção (Laravel Cloud)
**URL:** https://nezor-main-3kvt0t.free.laravel.cloud
**Branch:** `develop` (trabalho atual)
**Testes:** 97 passando (231 assertions)

---

### Funcionalidades Implementadas Nesta Versão

#### 1. CashTransactions (Transações de Caixa)
| Aspecto | Detalhe |
|---------|---------|
| **Problema** | Caixa só registrava recebimentos de atendimentos. Não havia como registrar saídas, sangrias ou suprimentos |
| **Solução** | Sistema completo de transações de caixa com 4 tipos |
| **Backend** | Model, Migration, Controller, Policy, 2 Form Requests, 14 testes |
| **Frontend** | Submenu no sidebar (desktop), botões mobile, página de listagem por tipo |
| **Regra de negócio** | `expected_amount` do caixa é atualizado automaticamente: income/supply (+), expense/withdrawal (-) |
| **Validação** | Transações só com caixa aberto |

#### 2. MonthlyExpenses (Despesas Mensais)
| Aspecto | Detalhe |
|---------|---------|
| **Problema** | Relatórios não consideravam despesas; lucro estava inflado |
| **Solução** | Cadastro de despesas com 12 categorias + cálculo real do lucro |
| **Backend** | Model, Migration, Controller, Policy, 2 Form Requests, 12 testes |
| **Frontend** | Aba "Despesas" dentro da página Relatórios com CRUD completo |
| **Regra de negócio** | `Lucro = Faturamento - Comissões - Despesas` |
| **Categorias** | Água, Luz, Aluguel, Internet, Produtos, Materiais, Salário, Pró-labore, Marketing, Manutenção, Impostos, Outros |

#### 3. ReportsController (Relatórios com Date Range)
| Aspecto | Detalhe |
|---------|---------|
| **Problema** | Dashboard fixo em "mês atual", não permitia análise por período |
| **Solução** | Endpoint `/api/reports` com filtros `start_date` e `end_date` |
| **Dados retornados** | KPIs (revenue, commission, expenses, profit), rankings, gráfico de tendência, breakdown de despesas |
| **Frontend** | Date picker funcional na página Reports + abas Resumo/Despesas |

#### 4. Ajustes no Caixa
| Aspecto | Detalhe |
|---------|---------|
| **Relação** | `CashRegister` agora carrega `cashTransactions` no endpoint show |
| **Resumo** | Página do caixa mostra total por tipo de transação |
| **Mobile** | 4 botões de ação rápida: +Entrada, +Saída, +Sangria, +Suprimento |

---

### Arquivos Criados

**Backend (17 arquivos):**
- `database/migrations/2026_04_29_203909_create_cash_transactions_table.php`
- `database/migrations/2026_04_29_204000_create_monthly_expenses_table.php`
- `app/Models/CashTransaction.php`
- `app/Models/MonthlyExpense.php`
- `app/Http/Controllers/Api/CashTransactionController.php`
- `app/Http/Controllers/Api/MonthlyExpenseController.php`
- `app/Http/Controllers/Api/ReportsController.php`
- `app/Policies/CashTransactionPolicy.php`
- `app/Policies/MonthlyExpensePolicy.php`
- `app/Http/Requests/StoreCashTransactionRequest.php`
- `app/Http/Requests/UpdateCashTransactionRequest.php`
- `app/Http/Requests/StoreMonthlyExpenseRequest.php`
- `app/Http/Requests/UpdateMonthlyExpenseRequest.php`
- `database/factories/CashTransactionFactory.php`
- `database/factories/MonthlyExpenseFactory.php`
- `tests/Feature/Api/CashTransactionTest.php` (14 testes)
- `tests/Feature/Api/MonthlyExpenseTest.php` (12 testes)

**Frontend (1 arquivo novo, 3 modificados):**
- `resources/js/Pages/CashTransactions.vue` (novo)
- `resources/js/Layouts/AppLayout.vue` (submenu caixa)
- `resources/js/Pages/CashRegister.vue` (botões mobile + transactions)
- `resources/js/Pages/Reports.vue` (abas + despesas + date range)

**Documentação:**
- `resources/markdown/support.md` (atualizado com transações e despesas)

---

### Arquivos Modificados

- `app/Providers/AppServiceProvider.php` — registro das novas policies
- `app/Models/CashRegister.php` — relação `cashTransactions()`
- `app/Http/Controllers/Api/CashRegisterController.php` — show carrega transactions
- `routes/api.php` — 6 novas rotas
- `routes/web.php` — rota `/caixa/transacoes/{type}`

---

### API Endpoints (Novos)

```
GET    /api/cash-transactions           # Listar transações (filtros: type, cash_register_id)
POST   /api/cash-transactions           # Criar transação
GET    /api/cash-transactions/{id}      # Mostrar transação
PUT    /api/cash-transactions/{id}      # Atualizar transação
DELETE /api/cash-transactions/{id}      # Excluir transação

GET    /api/monthly-expenses            # Listar despesas (filtros: start_date, end_date, category)
POST   /api/monthly-expenses            # Criar despesa
GET    /api/monthly-expenses/{id}       # Mostrar despesa
PUT    /api/monthly-expenses/{id}       # Atualizar despesa
DELETE /api/monthly-expenses/{id}       # Excluir despesa
GET    /api/monthly-expenses/categories/list  # Listar categorias únicas
GET    /api/monthly-expenses/summary/totals   # Resumo por categoria

GET    /api/reports                     # Relatório completo (filtros: start_date, end_date)
```

---

### Testes

| Suite | Testes | Status |
|-------|--------|--------|
| CashTransactionTest | 14 | ✅ Passando |
| MonthlyExpenseTest | 12 | ✅ Passando |
| Suites existentes | 71 | ✅ Passando |
| **Total** | **97** | **✅ 231 assertions** |

---

### Decisões Técnicas da Versão 0.2.0

1. **CashTransactions vinculadas ao CashRegister**  
   Em vez de criar transações genéricas, optou-se por vincular ao `cash_register_id` para manter o histórico por dia de caixa e facilitar auditoria futura.

2. **MonthlyExpenses separado de CashTransactions**  
   Despesas operacionais (aluguel, luz) não são transações de caixa — são custos fixos/recorrentes. Manter separado permite análise financeira mais rica (despesa vs. fluxo de caixa).

3. **Aba de despesas dentro de Reports**  
   Em vez de nova página no menu, despesas ficam na aba "Despesas" da tela de Relatórios. Isso reduz complexidade de navegação e contextualiza despesas com os números financeiros.

4. **Submenu no sidebar para desktop, botões na página para mobile**  
   Desktop ganha navegação rápida via submenu. Mobile mantém UX simples com botões de ação na página do caixa.

5. **ReportsController em vez de modificar DashboardController**  
   Criado novo controller para não quebrar compatibilidade com o dashboard existente. O dashboard continua mostrando o mês atual; reports permite períodos customizados.

---

## [0.1.0] — 2025-04-25

### Commit principal
`ad1d1959` — feat: first commit  
`d5c422e1` — chore: remove workflows from codebase

### Resumo
Primeira versão funcional do sistema Nezor com base no Laravel 13 + Vue 3, migrada do template padrão `laravel/laravel` para a estrutura de negócio do salão de beleza.

### Infraestrutura & Configuração

| Alteração | Descrição |
|-----------|-----------|
| Laravel Jetstream (Livewire/Inertia) | Adicionado para autenticação, organizações (multi-tenancy) e gerenciamento de tokens de API. |
| Laravel Fortify | Provider de autenticação backend com suporte a 2FA, recuperação de senha e verificação de e-mail. |
| Sanctum | Instalado para autenticação de SPA e tokens de API. |
| Tailwind CSS + PostCSS | Configurado com paleta de cores customizada conforme design system (primary `#01696F`, accent `#D19900`, etc.). |
| Vite | Build tool mantido; aliases `@` e `ziggy` configurados. |

### Banco de Dados

| Tabela | Objetivo |
|--------|----------|
| `organizations` | Tenant raiz; cada salão é uma organização. |
| `users` | Usuários do sistema com `current_organization_id` e campos de 2FA. |
| `organization_user` | Relação N:N entre usuários e organizações com papel (`role`). |
| `professionals` | Profissionais do salão com percentual padrão de comissão. |
| `customers` | Clientes com telefone único por organização. |
| `services` | Catálogo de serviços com preço e percentuais de divisão (profissional/salão). |
| `appointments` | Agendamentos com status (`scheduled`, `confirmed`, `in_progress`, `completed`, `cancelled`, `no_show`). |
| `cash_registers` | Caixa diário com abertura, fechamento e cálculo de diferença. |
| `daily_service_entries` | Lançamentos rápidos de atendimentos do dia (encaixes e walk-ins). |

**Nota:** as tabelas `cash_transactions` e `monthly_expenses` foram adicionadas na versão 0.2.0.

### Backend — API & Regras

| Controller | Responsabilidade |
|------------|------------------|
| `Api\DashboardController` | Consolidado de indicadores: faturamento do dia, faturamento do mês, comissões, lucro mensal e caixa aberto. |
| `Api\CustomerController` | CRUD de clientes com paginação e busca por nome/telefone. |
| `Api\ServiceController` | CRUD de serviços com validação customizada (soma dos percentuais deve ser 100%). |
| `Api\ProfessionalController` | CRUD de profissionais. |
| `Api\AppointmentController` | CRUD de agendamentos com cálculo automático de comissão por atendimento. |
| `Api\DailyServiceEntryController` | Lançamentos diários com vínculo opcional a caixa e agendamento. |
| `Api\CashRegisterController` | Abertura, fechamento e transações de caixa. |

**Nota:** os controllers `CashTransactionController`, `MonthlyExpenseController` e `ReportsController` foram adicionados na versão 0.2.0.

### Frontend — Vue 3 + Inertia

| Página/Componente | Função |
|-------------------|--------|
| `Dashboard.vue` | Cards de KPI (atendimentos do dia, caixa, faturamento, comissões, lucro estimado). |
| `Appointments.vue` | Calendário interativo com CRUD de agendamentos. |
| `Customers.vue` | Listagem e cadastro rápido de clientes. |
| `Services.vue` | Catálogo de serviços com cálculo de percentuais. |
| `Professionals.vue` | Gestão de profissionais e comissões padrão. |
| `DailyEntries.vue` | Lançamentos rápidos de atendimentos do dia. |
| `CashRegister.vue` | Controle de caixa (abertura, fechamento, transações). |
| `Reports.vue` | Relatórios financeiros por período com gráficos. |

**Nota:** a página `CashTransactions.vue` foi adicionada na versão 0.2.0.

### Testes (versão 0.1.0)

| Suite | Cobertura |
|-------|-----------|
| `tests/Feature/AuthenticationTest.php` | Login, registro, logout, 2FA. |
| `tests/Feature/EmailVerificationTest.php` | Verificação de e-mail. |
| `tests/Feature/PasswordResetTest.php` | Recuperação de senha. |
| `tests/Feature/ProfileInformationTest.php` | Atualização de perfil. |
| `tests/Feature/ApiTokenPermissionsTest.php` | Permissões de tokens Sanctum. |
| `tests/Feature/BrowserSessionsTest.php` | Encerramento de sessões ativas. |

### Decisões Técnicas da Versão 0.1.0

1. **Multi-tenancy por Scoped Queries**  
   Optou-se por Global Scope manual (`TenantScope`) + trait `BelongsToTenant` em vez de packages de terceiros.

2. **Daily Service Entries separado de Appointments**  
   Criou-se a tabela `daily_service_entries` além de `appointments` para atender o fluxo operacional real do balcão.

3. **Cálculo de comissão duplicado no banco**  
   Os campos `professional_amount` e `salon_amount` são persistidos (não calculados on-the-fly) para garantir auditoria histórica.

---

## Próximos Passos Planejados

### Curto prazo (alta prioridade)
- [x] CashTransactions (entradas, saídas, sangrias, suprimentos)
- [x] MonthlyExpenses (despesas operacionais)
- [x] Reports com date range e cálculo real de lucro
- [ ] Deploy das migrations em produção (Laravel Cloud)
- [ ] Testes manuais pós-deploy no ambiente de produção

### Médio prazo
- [ ] Configurar CI/CD real com GitHub Actions
- [ ] Implementar broadcasting real-time (Laravel Reverb) para agenda e caixa
- [ ] Adicionar envio de e-mails transacionais (Resend + Vue Email)
- [ ] Relatório detalhado por profissional (PDF)
- [ ] Gráfico de despesas por categoria

### Longo prazo
- [ ] Programa de fidelidade e cashback
- [ ] Controle de estoque de produtos
- [ ] Emissão fiscal (NFS-e)
- [ ] App mobile nativo

---

## Convenções do Projeto

### Nomenclatura de arquivos
- Controllers: `PascalCase` + `Controller` suffix (`CustomerController.php`)
- Models: `PascalCase` singular (`Customer.php`)
- Migrations: `YYYY_MM_DD_HHMMSS_create_table_name_table.php`
- Vue pages: `PascalCase.vue` (`Customers.vue`)
- Tests: `PascalCaseTest.php` (`CustomerApiTest.php`)

### Padrões de código
- **Backend:** PHP 8.3+, typed properties, return types, Laravel Pint
- **Frontend:** Vue 3 Composition API, TypeScript, Tailwind CSS
- **Testes:** PHPUnit, RefreshDatabase, factories, SQLite in-memory
- **API:** RESTful, JSON, HTTP status codes padrão

### Estrutura de branches
- `main` — produção (deploy automático via Laravel Cloud)
- `develop` — desenvolvimento ativo
- `feature/*` — funcionalidades isoladas

---

*Documento atualizado em 29/04/2025.*
