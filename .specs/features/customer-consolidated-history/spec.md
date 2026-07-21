# Customer Consolidated History Specification

## Problem Statement

`Customer.vue` already shows a customer's Agendamentos and Lançamentos Diários, but: (1) both
lists come from `CustomerController::show()` eager-loading the full unbounded relation — no
pagination, so a long-time customer's history grows the payload forever; (2) there is no
aggregate view (total gasto, ticket médio, serviço/profissional favorito) — an admin has to
eyeball the raw list; (3) the Agendamentos table reads fields that don't exist on `Appointment`
(`apt.scheduled_at`, `apt.total_price` — actual columns are `appointment_date`+`starts_at` and
`service_price`) and the Lançamentos table reads `entry.price` (actual column is `gross_amount`),
so both currently render `Invalid Date` / `R$ 0,00` silently. This feature adds the consolidated
history section and fixes the field-mismatch bugs in the same page it touches.

## Goals

- [x] Nova seção "Histórico" na página do cliente (`Customer.vue`) com cards de resumo: total
      gasto, ticket médio, serviço favorito, profissional favorito
- [x] Agendamentos e Atendimentos (lançamentos pagos) do cliente passam a ser paginados, reaproveitando
      os endpoints REST já existentes (`GET /api/appointments`, `GET /api/daily-service-entries`)
      com um novo filtro `customer_id`
- [x] Corrige os campos incorretos (`scheduled_at`/`total_price`/`price`) na mesma página

## Out of Scope

| Feature                                          | Reason                                                              |
| --------------------------------------------------- | ------------------------------------------------------------------ |
| Exportar histórico em PDF                            | Fora do pedido atual; v0.5.4 já cobre PDF de relatório geral        |
| Filtro de período no histórico do cliente             | Nice-to-have não pedido — mostra tudo, paginado, mais simples para o MVP |
| Edição inline de agendamentos/lançamentos a partir do histórico | Já existem telas dedicadas (`/agenda`, `/lancamentos`) para isso     |

---

## User Stories

### P1: Ver resumo consolidado do cliente ⭐ MVP

**User Story**: Como admin/attendant, quero ver quanto um cliente já gastou, seu ticket médio, e
qual serviço/profissional ele mais usa, para personalizar o atendimento.

**Why P1**: É o valor novo real — sem os totais, é só a lista que já existia (ainda que quebrada).

**Acceptance Criteria**:

1. WHEN a página do cliente carrega THEN o sistema SHALL mostrar total gasto (soma de
   `gross_amount` de `DailyServiceEntry` com `payment_status = 'paid'`), ticket médio, serviço mais
   realizado (nome + contagem) e profissional mais visitado (nome + contagem)
2. WHEN o cliente não tem nenhum atendimento pago THEN o sistema SHALL mostrar os cards zerados
   ("Nenhum atendimento ainda"), sem erro

**Independent Test**: Criar cliente com 3 `DailyServiceEntry` pagos (2 do mesmo serviço); abrir a
página; conferir que o total, ticket médio e serviço favorito batem com a soma manual.

---

### P2: Ver histórico paginado de agendamentos e atendimentos

**User Story**: Como admin, quero rolar pelo histórico completo de agendamentos e atendimentos do
cliente sem que a página fique lenta ou trave com clientes antigos.

**Why P2**: Sem paginação o problema de payload ilimitado continua existindo; é o que motivou a
descoberta desta feature, mas o resumo (P1) já entrega valor sozinho.

**Acceptance Criteria**:

1. WHEN a aba "Histórico" é aberta THEN o sistema SHALL listar os agendamentos do cliente
   (`GET /api/appointments?customer_id={id}&page=N`), paginados, ordenados do mais recente
2. WHEN a aba "Histórico" é aberta THEN o sistema SHALL listar os atendimentos do cliente
   (`GET /api/daily-service-entries?customer_id={id}&page=N`), paginados, ordenados do mais recente
3. WHEN o usuário troca de página THEN o sistema SHALL buscar a página seguinte sem recarregar a
   página inteira (mesmo padrão de paginação de `Customers.vue`)

**Independent Test**: Criar 60 agendamentos para um cliente; abrir Histórico; confirmar que a
primeira página mostra 50 e que a paginação avança para os 10 restantes.

---

### P3: Corrigir campos incorretos de Agendamentos/Lançamentos

**User Story**: Como usuário, quero ver a data e o valor corretos nos agendamentos e lançamentos do
cliente, não `Invalid Date`/`R$ 0,00`.

**Why P3**: Bug pré-existente na mesma seção — corrigido junto por decisão do usuário, mas não é o
motivador principal desta feature.

**Acceptance Criteria**:

1. WHEN um agendamento é exibido THEN a data SHALL vir de `appointment_date`/`starts_at` (não
   `scheduled_at`, que não existe) e o valor SHALL vir de `service_price` (não `total_price`)
2. WHEN um lançamento é exibido THEN o valor SHALL vir de `gross_amount` (não `price`, que não
   existe)

**Independent Test**: Criar 1 agendamento e 1 lançamento com valores conhecidos; conferir que a UI
mostra a data e o valor corretos, não `Invalid Date`/`R$ 0,00`.

---

## Edge Cases

- WHEN o cliente não tem nenhum agendamento nem atendimento THEN a aba Histórico SHALL mostrar um
  estado vazio único ("Nenhum histórico ainda"), sem erro
- WHEN há empate no serviço/profissional favorito (mesma contagem) THEN o sistema SHALL retornar o
  primeiro por ordem alfabética (critério determinístico, sem exigir desempate manual)
- WHEN `customer_id` no filtro pertence a outra organização THEN o resultado SHALL vir vazio
  (garantido pelo escopo `BelongsToOrganization` já existente em `Appointment`/`DailyServiceEntry`,
  sem necessidade de validação extra)

---

## Requirement Traceability

| Requirement ID | Story                                         | Phase        | Status  |
| --------------- | ------------------------------------------------ | ------------ | ------- |
| HIST-01         | P1: Cards de resumo (gasto, ticket, favoritos)    | Implementing | Verified |
| HIST-02         | P1: Cards zerados sem erro quando sem dados        | Implementing | Verified |
| HIST-03         | P2: Filtro `customer_id` em `/api/appointments`    | Implementing | Verified |
| HIST-04         | P2: Filtro `customer_id` em `/api/daily-service-entries` | Implementing | Verified |
| HIST-05         | P2: Paginação no frontend                          | Implementing | Verified |
| HIST-06         | P3: Corrigir campos de data/valor de Agendamentos  | Implementing | Verified |
| HIST-07         | P3: Corrigir campo de valor de Lançamentos         | Implementing | Verified |

**Coverage:** 7 total, 7 mapped to inline execution plan, 0 unmapped.

**Status:** Shipped 2026-07-21. `composer run test` (1433 passed, 8 skipped), `npm run check:imports`, `npm run build` all green. Pendente: exercitar a seção "Histórico" visualmente num browser (sem ferramenta de browser disponível nesta sessão).

---

## Success Criteria

- [x] Cards de resumo batem com soma manual dos dados de teste
- [x] Agendamentos e Lançamentos do cliente paginam corretamente (50 por página, mesmo padrão de
      `DailyServiceEntryController`/`AppointmentController` já existente)
- [x] Datas e valores exibidos batem com os campos reais do banco (fim do `Invalid Date`/`R$ 0,00`)
- [x] `npm run check:imports`, `npm run build`, e `composer run test` verdes
