# Roadmap

> Features planejadas, priorizadas e com status. Roadmap macro; o plano detalhado de cada feature vive em `.specs/features/<feature>/tasks.md`.

## Status legend
- 🔵 **Planned** — spec escrita, ainda não implementada
- 🟡 **In Progress** — implementação em curso
- 🟢 **Shipped** — mergeada e em produção
- ⚫ **Cancelled** — substituída por outra abordagem

---

## v0.3.0 — Multi-tenancy & Super-admin 🟢

Já em produção. Detalhes em `docs/technical/SUPER_ADMIN_SETUP.md`.

## v0.4.0 — Multi-Session Appointments 🟢

Shipped. Refatoração do módulo de Pacotes concluída — verificado 2026-07-20 (T01–T19 do
`.specs/features/multi-session-appointments/tasks.md` todos completos: `composer run test` 100%
verde, zero resíduo de `ServicePackage*` fora das migrations históricas). Ver spec em
`.specs/features/multi-session-appointments/spec.md`.

- Removido `ServicePackage*` (3 models, 3 controllers, 4 requests, 2 policies, 1 service, 1 page Vue)
- Sessões múltiplas nativas em `appointments.series_id`
- Pré-agendamento a 7 dias de diferença
- Indicador `2/4` na agenda
- Apenas 1ª sessão gera lançamento, com valor total

## v0.5.0 — Asaas Billing (Pix Automático) 🟢

Shipped em 2026-07-01. Provider Asaas, webhooks, reconciliação, console super-admin. Ver `docs/technical/CHANGELOG.md` [0.5.0].

## v0.5.1 — Asaas payment methods (Cartão + Boleto) 🟢

Shipped — verificado 2026-07-20. Ver `.specs/features/asaas-payment-methods/{spec,design,tasks}.md`
(spec com nota de correção: PAY-002 originalmente assumia tokenização via Asaas JS SDK, que não
existe — ver `B-001`/`STATE.md`; implementação real envia dados de cartão diretamente ao backend).

- Estende `BillingProvider::subscribe` com enum `PaymentMethod` (`pix_automatico|cartao|boleto`)
- Cartão recorrente: dados enviados diretamente ao backend Laravel (sem SDK client-side — Asaas não
  oferece tokenização client-side, ver B-001)
- Boleto recorrente com vencimento
- Compat 100% com Pix Automático (v0.5.0); Manual tenant continua 422
- Testes: `SubscribeCardFlowTest`, `SubscribeBoletoFlowTest`,
  `AsaasBillingProviderSubscribeCardTest`, `AsaasBillingProviderSubscribeBoletoTest`
- Smoke test do fluxo Cartão em sandbox: feito 2026-07-20 na camada backend/Asaas API — encontrou e
  corrigiu um bug real (`AsaasClient` enviava `credit_card`/`credit_card_holder_info` em snake_case;
  Asaas exige camelCase, rejeitando toda subscription de cartão real com 422). Ver AD-003 em
  `STATE.md`. Ainda falta exercitar `SubscribeModal.vue` visualmente num browser.
- Pendente: revisão PCI/SAQ-D formal (ver Deferred Ideas em `STATE.md`)

## v0.5.2 — Asaas integration hardening 🟢

Shipped em 2026-07-20. Fechou 8 gaps encontrados em revisão da integração Asaas: cobertura de
sandbox para fluxos de escrita, drift de preço em `changePlan()`, `resume()` com cartão, matriz de
idempotência do webhook, teste de rate-limit, confirmação do mecanismo de auth do webhook, e
remoção do SDK JS de cartão fictício (a Asaas nunca teve tokenização client-side — ver
`.specs/project/STATE.md` B-001). Ver `.specs/features/asaas-integration-hardening/{spec,tasks}.md`
e `docs/technical/CHANGELOG.md` [0.5.2].

## v0.5.3 — Remove Cash Register Session 🟢

Shipped em 2026-07-20 na branch `refactor/remove-cash-register-session` (T01–T20 completos,
`composer run test` 100% verde — 1401 passed, `npm run check:imports`/`npm run build` limpos, zero
resíduo de `CashRegister`/`cash_register_id`/`useCashRegisterStatus` fora de migrations históricas).
Substituiu o item "Sangria/Suprimento no caixa (melhorar UX)" — durante o Specify ficou claro que o
problema real era o próprio conceito de sessão de caixa (abrir/fechar, `expected_amount`),
burocracia sem função (o salão nunca confere dinheiro físico). Ver
`.specs/features/remove-cash-register-session/{spec,design,tasks}.md`.

- Removido `CashRegister` (model, controller, policy, eventos, e-mails de abertura/fechamento,
  migration destrutiva) — mesmo precedente do refactor de Pacotes
- `CashTransaction`/`DailyServiceEntry` deixaram de exigir "caixa aberto" para lançar
- `/api/reports` passou a incluir bloco `cash_transactions` (entrada/saída/sangria/suprimento) nos
  totais do período — informativo, não entra na fórmula de lucro
- Aba "Transações" em `/relatorios` substitui `/caixa` e `/caixa/transacoes/{type}` (decisão revisada
  na fase Design: reaproveita `Reports.vue` em vez de página `/financeiro` nova)
- Pendente: exercitar a aba "Transações" visualmente num browser (sem ferramenta de browser
  disponível nesta sessão — mesmo padrão do B-001/Cartão)

## v0.5.4 — Reports PDF Export 🟢

Shipped em 2026-07-20 na branch `feature/reports-pdf-export`. Botão "Exportar PDF" na aba Resumo de
`/relatorios`, baixa um PDF do resumo financeiro do período filtrado (KPIs, top 5 serviços, top 5
profissionais, stats). `GET /api/reports/pdf` via `barryvdh/laravel-dompdf`, reaproveita
`ReportsController::buildSummary()` — mesma fonte de dados do `/api/reports` JSON, sem lógica de
cálculo duplicada. Ver `.specs/features/reports-pdf-export/spec.md`.

- Pendente: exercitar o botão "Exportar PDF" visualmente num browser (sem ferramenta de browser
  disponível nesta sessão — mesmo padrão do B-001/Cartão e da aba Transações do v0.5.3)

## v0.5.5 — Professional Performance Dashboard 🟢

Shipped em 2026-07-20. Nova aba "Desempenho" em `/relatorios` lista todos os profissionais ativos
(faturamento, comissão, nº de atendimentos, ticket médio) ordenados por faturamento, reaproveitando
o filtro de período já existente. Cada linha expande para mostrar o ranking de até 5 serviços mais
realizados por aquele profissional no período. Ver
`.specs/features/professional-performance-dashboard/spec.md`.

- `GET /api/reports/professionals-performance` — filtra `payment_status = 'paid'` (consistente com
  o resto de `ReportsController`, ao contrário do `top_professionals` pré-existente que não filtrava)
- Sem vínculo `Professional`↔`User` no schema atual — permissão de acesso ao dashboard é a mesma do
  resto de `/relatorios` (não há filtro "só vejo meus dados"); ver Deferred Ideas em `STATE.md`
- Pendente: exercitar a aba "Desempenho" visualmente num browser (sem ferramenta de browser
  disponível nesta sessão — mesmo padrão do B-001/Cartão, da aba Transações e do botão Exportar PDF)

## v0.5.6 — Professional↔User Linking 🟢

Shipped em 2026-07-21. Resolve a limitação do v0.5.5: `professionals.user_id` (nullable, único por
organização) permite ao admin vincular um profissional a um usuário existente da equipe. Ver
`.specs/features/professional-user-linking/{spec,tasks}.md`.

- `GET /api/organization/users` — lista usuários da organização atual com papel (admin/attendant)
- `ProfessionalController::store/update` validam `user_id` (pertence à organização, não duplicado)
- Dropdown "Usuário vinculado" no formulário de `Professionals.vue`
- `GET /api/reports/professionals-performance` agora filtra por papel: admin vê todos, attendant
  vinculado vê só o próprio, attendant sem vínculo vê lista vazia
- Escopo mínimo por decisão do usuário: vínculo é feito só editando um Professional existente (sem
  fluxo de convite combinado); só restringe o Dashboard de Desempenho, nenhuma outra tela
- Pendente: exercitar o dropdown visualmente num browser (mesmo padrão dos itens anteriores)

## v0.6.0 — Customer Consolidated History 🟢

Shipped em 2026-07-21. Nova seção "Histórico" em `Customer.vue` com cards de resumo (total gasto,
ticket médio, serviço/profissional favorito) e paginação real para Agendamentos e Lançamentos, via
o novo filtro `customer_id` em `/api/appointments` e `/api/daily-service-entries`. Ver
`.specs/features/customer-consolidated-history/spec.md`.

- `GET /api/customers/{id}` agora retorna `stats` (total_spent, avg_ticket, total_visits,
  favorite_service, favorite_professional), computado só de `DailyServiceEntry` pagos, com
  desempate alfabético
- Corrigido bug pré-existente: a tabela de Agendamentos lia `scheduled_at`/`total_price` (campos
  inexistentes) e a de Lançamentos lia `price` (idem) — ambas renderizavam silenciosamente
  `Invalid Date`/R$ 0,00; agora usam `appointment_date`+`starts_at`, `service_price` e
  `gross_amount`
- Removido o eager-load ilimitado de `appointments`/`dailyServiceEntries` em `show()` — histórico
  agora pagina 50 por página, mesmo padrão de `AppointmentController`/`DailyServiceEntryController`
- Pendente: exercitar a seção "Histórico" visualmente num browser (mesmo padrão dos itens
  anteriores)

## v0.6.1 — Remove Subdomain-Based Tenancy 🟢

Shipped em 2026-07-21. Aplicação passa a rodar em domínio único — tenant resolvido só via
`current_organization_id`/`UserCurrentOrganizationFinder`, sem mais `salao-x.neezor.com.br`. Ver
`.specs/features/remove-subdomain-tenancy/{spec,design,tasks}.md` e AD-008 em `STATE.md`.

- `TenantMiddleware`/`HandleInertiaRequests` colapsados para uma única implementação de resolução
  de tenant (corrigido de brinde um drift: `HandleInertiaRequests` ignorava orgs em `trial`)
- `LoginResponse`/`RegisterResponse` simplificados — sem mais redirect cross-host nem o
  `409`/`X-Inertia-Location` que existia só pra sobreviver à troca de subdomínio
- Removidos `SubdomainTenantFinder`, `SubdomainUrlBuilder`, `config/multitenancy.php` e testes;
  rodapé "Seu endereço" removido de `AppLayout.vue`; `SESSION_DOMAIN`/CORS/`APP_PARENT_DOMAIN`
  simplificados
- **Escopo revisado em execução**: `organizations.slug` e `OrganizationSlugService` foram
  **mantidos** — descoberto que `slug` é usado ativamente no console de super-admin (busca de
  tenants, 3 páginas Vue em `Admin/`), não só em roteamento por subdomínio. Ver AD-008.

## v0.7.0 — Programa de Fidelidade (Pontos) 🟢

Shipped em 2026-07-21. Clientes acumulam pontos a cada atendimento pago e podem resgatá-los como
desconto em R$ num atendimento futuro. Ver
`.specs/features/loyalty-points/{spec,design,tasks}.md` e AD-009 em `STATE.md`.

- `organizations.loyalty_enabled`/`loyalty_points_per_currency_unit` — cada salão ativa e define a
  própria razão de pontos por R$ gasto (`GET/PUT /api/organization/loyalty-settings`, aba em
  `Settings.vue`)
- `LoyaltyPointService` centraliza acúmulo/resgate/reversão/ajuste, escrevendo num ledger
  append-only (`loyalty_point_transactions`) — saldo sempre computado via `SUM`, nunca
  desnormalizado
- **Decisão técnica chave**: `daily_service_entries.gross_amount` passa a representar o valor
  **líquido** (já com desconto de pontos aplicado) — mantém `revenue`/`profit` corretos em todo o
  `ReportsController` sem tocar em nenhuma query existente. `original_amount` guarda o valor cheio
  só para o cálculo de comissão (comissão do profissional não é afetada pelo desconto)
- `DailyServiceEntryController` credita pontos ao pagar, reverte ao cancelar/despagar, ajusta por
  delta ao editar valor, e aplica resgate (`loyalty_points_redeemed`) antes de calcular comissão
- `GET /api/customers/{id}` retorna `stats.loyalty_balance`; novo
  `GET /api/customers/{id}/loyalty-history` paginado (mesmo padrão de `AD-007`)
- `POST /api/customers/{id}/loyalty-adjustments` — ajuste manual admin-only, motivo obrigatório,
  saldo nunca fica negativo
- UI: aba de configuração em `Settings.vue`, saldo/histórico/ajuste em `Customer.vue`, input de
  resgate em `DailyEntries.vue`
- Pendente: exercitar o fluxo completo visualmente num browser (mesmo padrão dos itens anteriores
  sem ferramenta de browser disponível)

## v0.7.1 — Cash Reconciliation 🟢

Shipped em 2026-08-01 (branch `feature/cash-reconciliation`, mergeada em `develop`).
Reintroduz a "conferência de faturamento" pedida pelo cliente após a remoção do módulo de Caixa
(v0.5.3) — sem reviver a sessão abrir/fechar que travava lançamentos. Ver
`.specs/features/cash-reconciliation/spec.md` e AD-010 em `STATE.md`.

- `cash_reconciliations`: registro imutável (`expected_amount` calculado + `counted_amount`
  informado + `difference_amount`), sem rota de update/delete — mesmo padrão de
  `loyalty_point_transactions`
- `POST/GET /api/cash-reconciliations` — qualquer membro da organização cria/vê
- Nova aba "Conferência" em `/relatorios`
- Garantia testada explicitamente: criar uma conferência nunca bloqueia, e nunca é bloqueada por,
  lançamentos de `CashTransaction`/`DailyServiceEntry`

## v0.7.2 — Organization User Management 🟢

Shipped em 2026-08-01 (branch `feature/organization-user-management`, mergeada em
`develop`). Primeiro item da sequência priorizada da análise de PO desta sessão. `OrganizationUserController`
era só-leitura — agora o admin convida por e-mail, promove/rebaixa e remove membros, e usuários com
mais de uma organização podem trocar de contexto ativo. Ver
`.specs/features/organization-user-management/{spec,design,tasks}.md` e AD-011 em `STATE.md`.

- `organization_invitations`: token opaco (hash sha256, expira em 7 dias), aceite cobre os 3
  cenários (conta nova / conta existente logada / conta existente deslogada)
- `PUT/DELETE /api/organization/users/{id}` — troca de role e remoção, com guarda de último-admin
- Achado corrigido no processo: `UserCurrentOrganizationFinder` checava só o status da organização,
  não se o usuário ainda pertencia a ela — inofensivo até esta feature tornar remoção alcançável;
  corrigido junto (limpa `current_organization_id` na remoção)
- Seletor de organização no header (`POST /api/organization/switch`) — adicionado depois do escopo
  original a pedido do usuário, por ser a primeira feature a tornar multi-organização alcançável
- **Correções de documentação encontradas no processo**: o scheduler de lembretes de agendamento já
  estava ligado (`routes/console.php`), e e-mail transacional já funciona (`AppointmentConfirmation`,
  `MonthlyReport`) — o item "E-mails transacionais (Resend)" abaixo estava desatualizado, removido daqui

## v0.8.0 — Professional Availability 🟢

Shipped em 2026-08-01 (branch `feature/professional-availability`, mergeada em
`develop`). Segundo item da sequência priorizada de PO (invite/gestão de usuários → disponibilidade
do profissional → agendamento público). Ver
`.specs/features/professional-availability/{spec,design,tasks}.md` e AD-012 em `STATE.md`.

- `business_hours` (grade semanal do salão, admin-only) + `professional_time_blocks` (folgas
  pontuais, qualquer membro pode gerenciar)
- `AvailabilityChecker`: serviço reutilizável de disponibilidade — pensado desde já para o
  agendamento público (próximo item) reusar como bloqueio rígido; nesta feature é só informativo
  (`outside_availability` na agenda interna, nunca bloqueia)
- Corrigido de brinde um bug real: `has_conflict` só detectava `starts_at` idêntico, não
  sobreposição real de horário (`Appointment::computeHasConflict`)

## v0.9.0 — Public Booking 🟢

Shipped em 2026-08-01 (branch `feature/public-booking`, mergeada em `develop`). Terceiro
e último item da sequência priorizada de PO desta sessão (invite/gestão de usuários →
disponibilidade do profissional → agendamento público — sequência completa). Ver
`.specs/features/public-booking/{spec,design,tasks}.md` e AD-013 em `STATE.md`.

- `GET /agendar/{slug}` (link público por organização, sem login) — serviço → profissional →
  horário real disponível → dados do cliente + consentimento LGPD → confirmação
- `AvailabilityChecker` (AD-012) finalmente usado como **bloqueio rígido** — revalidado no momento
  da confirmação, não só na listagem, cobrindo condição de corrida
- `AppointmentCreated` reaproveitado de graça: e-mail de confirmação + notificação de admin já
  disparam sem código novo
- Refactor de brinde: `buildServiceSnapshot` (cálculo de comissão/`ends_at`) virou trait
  compartilhada entre a agenda interna e o agendamento público, evitando a fórmula divergir

## v0.10.0 — Dashboard Rebrand & Dark Mode 🟢

Shipped em 2026-08-26 (branch `refactor/pente-fino-specs-pendentes`, ainda não mergeada em
`develop`). Primeiro item de um "pente fino" de specs pendentes — fechou o TODO de
`docs/technical/LANDING_REBRAND.md` ("propagar o rebrand da LP pro app"), aberto desde a
reconstrução da landing page. Nota: `develop` acumulou ~15 commits entre v0.9.0 e este item
(rebrand da própria LP, SEO, hardening de registro, analytics, bugfixes) sem entrada de roadmap
própria — não retroativamente documentados aqui, ver `STATE.md`. Ver
`.specs/features/dashboard-rebrand/{spec,design,tasks}.md` e AD-014 em `STATE.md`.

- Paleta real do `Welcome.vue` (não os tokens `rebrand.*` obsoletos do doc original, que nunca
  bateram com o que foi de fato lançado) formalizada em `tailwind.config.js` — `primary`/`gold`/
  `teal` substituídos com a mesma nomenclatura (hex novo, escala 50-900 interpolada em HSL),
  `coral` e `rebrand.*` removidos
- `useTheme` (primeiro uso de `localStorage` no app) liga as 50 arquivos de classes `dark:`
  que já existiam mas nunca tinham mecanismo de ativação (`darkMode: 'class'` configurado, zero
  toggle) — botão no header do `AppLayout.vue`
- Achado real durante verificação visual: manter os *nomes* dos tokens fez a maioria das telas
  herdar a paleta nova sem nenhuma edição de código — `Button.vue` e o próprio toggle foram o
  grosso do trabalho real, não os 46 arquivos que pareciam precisar de migração
- Bug corrigido no processo: `primary.DEFAULT` apontando pro tom mais escuro quebrava todo
  `bg-primary/10` (tints translúcidos) no dark mode; restaurada a convenção de DEFAULT no tom
  médio da escala
- Verificado visualmente via Playwright MCP (login real, Dashboard/Agenda/Clientes/
  PrivacyPolicy nos dois temas, zero erros de console) — não é a mesma lacuna recorrente de "QA
  visual pendente" das features anteriores

## Backlog

### v0.6.0 — Customer engagement
- Notificações WhatsApp (lembrete 24h antes)

### v1.0.0 — Polish & scale
- Real-time (Laravel Reverb) para agenda partilhada
- API pública para integrações

## Cross-cutting

- **Segurança**: Hardening contínuo (CSP, rate limiting, audit log)
- **Performance**: N+1 queries, índices, cache
- **Acessibilidade**: A11y nas UIs Vue (ARIA, focus management)
- **LGPD**: Consentimento, export de dados, anonimização
