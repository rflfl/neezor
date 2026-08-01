# Agendamento Público — Spec

> Terceiro e último item da sequência priorizada na análise de PO desta sessão: convite/gestão de
> usuários (feito, AD-011) → disponibilidade do profissional (feito, AD-012) → agendamento
> público. A feature de disponibilidade foi construída explicitamente como pré-requisito técnico
> desta: `App\Services\AvailabilityChecker` já existe e é usado hoje só de forma consultiva
> (`outside_availability`, nunca bloqueia) na agenda interna — aqui ele passa a ser usado como
> **bloqueio rígido**.

- **Branch**: `feature/public-booking` (de `develop`)

## Achados de pesquisa (2026-08-01)

- `organizations.slug` já existe, é único, normalizado (`OrganizationSlugService`) e seguro pra
  URL — identificador natural pro link público (`/agendar/{slug}`).
- `AppointmentPolicy::create()` exige um `User` autenticado pertencente ao tenant — **não pode ser
  reaproveitada** para o fluxo público (que nunca tem usuário logado). O controller público
  resolve a organização pelo slug e chama `TenantManager::setCurrentTenant($organization)`
  manualmente antes de qualquer query — diferente do padrão de
  `OrganizationInvitationAcceptController` (que deliberadamente NÃO seta tenant, pois busca por
  token entre organizações; aqui a organização já é conhecida pelo slug).
- `Customer.phone` **não tem constraint de unicidade** — só índice. "Achar o cliente pelo
  telefone" pode ser ambíguo.
- `ConsentLog` está atrelado a `user_id` (`NOT NULL`, `cascadeOnDelete`) — não serve para capturar
  consentimento de um `Customer` sem conta. Precisa de um registro novo e separado.
- Não existe nenhuma associação profissional↔serviço no banco (`Appointment` só referencia
  `professional_id` + `service_id` independentemente) — qualquer profissional ativo pode, em
  tese, realizar qualquer serviço ativo; não há filtro a aplicar aqui.
- `Appointment` já dispara o evento `AppointmentCreated` na criação, com **dois listeners já
  existentes**: `SendAppointmentConfirmation` (e-mail pro cliente) e `NotifyAdminsOfNewAppointment`
  (notificação in-app pros admins). Criar o agendamento pelo fluxo público os aciona
  automaticamente, sem trabalho extra.

## Decisões do usuário (capturadas na conversa de Specify, 2026-08-01)

1. **Cliente escolhe o profissional específico** — não há alocação automática. Reusa
   `AvailabilityChecker` por profissional individual, exatamente como já foi desenhado.
2. **Busca o `Customer` existente pelo telefone antes de criar um novo** — se houver mais de um
   `Customer` com o mesmo telefone (schema não impede), usa o mais recente
   (`orderByDesc('created_at')->first()`) sem tentar resolver a ambiguidade agora.
3. **Consentimento LGPD formal e persistido** — novo registro (não é o `ConsentLog` existente,
   que é atrelado a `User`), com IP, user agent e timestamp, exigido antes de criar o agendamento.
4. **Agendamento confirmado na hora** — sem etapa de aprovação manual. Justamente porque o
   `AvailabilityChecker` vira bloqueio rígido aqui, não há risco de conflito a mitigar com uma
   revisão humana.

## Problem Statement

Hoje só a equipe interna consegue criar um agendamento (via `/agenda`, autenticado). Um cliente
que quer marcar um horário precisa ligar ou mandar mensagem — não há como se auto-agendar. A
feature de disponibilidade (AD-012) já entrega o serviço que calcula disponibilidade real; falta
a superfície pública que o consome como bloqueio de verdade.

## Goals

- [ ] **G1** — Link público por organização (`GET /agendar/{slug}`), mostrando nome/logo do salão,
      sem exigir login
- [ ] **G2** — Cliente escolhe um serviço ativo e um profissional ativo entre os cadastrados na
      organização
- [ ] **G3** — Sistema calcula e mostra só horários realmente disponíveis (grade de funcionamento
      + bloqueios pontuais + agendamentos existentes, via `AvailabilityChecker`) para o
      profissional/serviço/data escolhidos — nunca oferece um horário indisponível
- [ ] **G4** — Cliente preenche nome, telefone, e-mail (opcional) e aceita consentimento LGPD
      explícito antes de confirmar
- [ ] **G5** — Ao confirmar: busca `Customer` existente por telefone (reusa) ou cria um novo,
      **revalida disponibilidade no momento da criação** (condição de corrida entre a consulta de
      horários e o envio do formulário — bloqueio rígido de verdade, não só na listagem), cria o
      `Appointment` já com status `scheduled`, registra o consentimento
- [ ] **G6** — Reaproveita `AppointmentCreated` — confirmação por e-mail pro cliente e notificação
      in-app pros admins disparam automaticamente, sem código novo

## Out of Scope

| Item | Motivo |
| --- | --- |
| Alocação automática de profissional | Decisão do usuário: cliente sempre escolhe |
| Agendamento de série/múltiplas sessões (`sessions_count`) no fluxo público | Só agendamento avulso nesta fase |
| Aprovação manual da equipe antes de confirmar | Decisão do usuário: confirmado na hora |
| Cliente cancelar/reagendar depois de criado (portal do cliente) | Fora de escopo — esta feature é só criação |
| Grade de horário individual por profissional / múltiplos turnos no dia | Já era Out of Scope da feature de disponibilidade (AD-012), herdado aqui |
| Resolver ambiguidade de telefone duplicado entre `Customer`s | Decisão do usuário: usa o mais recente, sem merge/dedup |
| Pagamento/depósito no ato do agendamento | Não solicitado |

---

## User Stories

### P1: Ver serviços e profissionais disponíveis para agendar ⭐ MVP

**User Story**: Como cliente, quero abrir o link do salão e ver quais serviços e profissionais
estão disponíveis, para escolher o que eu quero agendar.

**Why P1**: É o ponto de entrada — sem isso não há fluxo.

**Acceptance Criteria**:

1. WHEN alguém acessa `GET /agendar/{slug}` com um slug de organização ativa/trial THEN o sistema
   SHALL mostrar o nome/logo do salão e a lista de serviços ativos (nome, preço, duração)
2. WHEN o slug não existe, ou a organização está suspensa THEN o sistema SHALL retornar 404, sem
   detalhes de por que (mesma decisão de não vazar informação já usada no aceite de convite)
3. WHEN um serviço é escolhido THEN o sistema SHALL mostrar a lista de profissionais ativos da
   organização (sem filtro por serviço — não existe associação profissional↔serviço no banco)

**Independent Test**: Acessar `/agendar/{slug}` de uma organização com 2 serviços ativos e 1
inativo deve listar só os 2 ativos; um slug inexistente deve retornar 404.

---

### P1: Ver horários realmente disponíveis ⭐ MVP

**User Story**: Como cliente, quero ver só os horários em que o profissional escolhido realmente
está disponível, para não perder tempo escolhendo um horário que vai ser recusado.

**Why P1**: É o núcleo técnico da feature — sem isso, "agendamento público" é só um formulário sem
garantia nenhuma.

**Acceptance Criteria**:

1. WHEN o cliente escolhe profissional + serviço + data THEN o sistema SHALL gerar candidatos de
   horário dentro da grade de funcionamento do dia (passo = `duration_minutes` do serviço
   escolhido, começando em `opens_at`) e retornar só os que `AvailabilityChecker::isAvailable()`
   confirma disponíveis
2. WHEN o dia está fechado na grade de funcionamento THEN o sistema SHALL retornar lista vazia,
   sem erro
3. WHEN a data escolhida é no passado THEN o sistema SHALL retornar 422

**Independent Test**: Salão aberto 9h-11h numa terça, serviço de 60min, profissional sem nenhum
agendamento/bloqueio: a lista de horários deve ser exatamente `["09:00", "10:00"]`. Criar um
agendamento existente às 09:00 deve fazer esse horário sumir da lista.

---

### P1: Confirmar o agendamento ⭐ MVP

**User Story**: Como cliente, quero informar meu nome e telefone, aceitar o uso dos meus dados, e
confirmar o horário escolhido, para garantir minha vaga sem precisar ligar pro salão.

**Why P1**: É o que efetivamente entrega o valor da feature — sem isso, é só uma vitrine de
horários.

**Acceptance Criteria**:

1. WHEN o cliente confirma com `service_id`, `professional_id`, `date`, `starts_at`, `name`,
   `phone`, `email` (opcional) e `consent = true` THEN o sistema SHALL revalidar disponibilidade
   naquele exato instante (não confia na consulta anterior — condição de corrida) e, se ainda
   disponível, criar o agendamento
2. WHEN já existe um `Customer` com aquele telefone na organização THEN o sistema SHALL reusá-lo
   (atualizando nome/e-mail se vieram diferentes é OPCIONAL, não obrigatório nesta versão); WHEN
   não existe THEN SHALL criar um novo
3. WHEN o agendamento é criado THEN o sistema SHALL registrar o consentimento (novo registro,
   IP + user agent + timestamp) e disparar `AppointmentCreated` (e-mail de confirmação +
   notificação de admin já vêm de graça)
4. WHEN `consent` não é `true` THEN o sistema SHALL retornar 422 sem criar nada
5. WHEN o horário deixou de estar disponível entre a consulta e a confirmação (outro cliente
   marcou primeiro, ou a equipe bloqueou o profissional) THEN o sistema SHALL retornar 422 com uma
   mensagem clara, sem criar o agendamento
6. WHEN `name` ou `phone` estão ausentes, ou `phone` é inválido THEN o sistema SHALL retornar 422

**Independent Test**: Confirmar um horário disponível deve retornar 201 e o `Appointment` deve
existir com `status = scheduled`; tentar confirmar o mesmo horário exato uma segunda vez (mesmo
profissional) deve retornar 422 na segunda tentativa.

---

## Edge Cases

- Organização com grade de funcionamento nunca configurada (todos os dias fechados, comportamento
  padrão de `business_hours` vazio) → lista de horários sempre vazia, cliente não consegue
  agendar nada até o admin configurar — comportamento esperado, não é bug
- Dois clientes tentando confirmar o mesmo horário ao mesmo tempo (corrida real) → a revalidação
  de disponibilidade na criação (G5, AC1/AC5) garante que só o primeiro sucede; o segundo recebe
  422. Não há lock explícito adicional — a checagem faz uma query fresca no momento da escrita,
  mesma garantia que o resto do app já tem para conflitos de agendamento
- Telefone já usado por mais de um `Customer` (schema não impede) → usa o mais recente (decisão
  do usuário), sem merge
- Serviço/profissional desativado entre a consulta da lista e o envio do formulário → 422 (mesma
  revalidação de G5 cobre isso, já que a query de disponibilidade já filtra implicitamente por
  registros ainda existentes/ativos)

---

## Requirement Traceability

| Requirement ID | Story | Fase | Status |
| --- | --- | --- | --- |
| BOOK-01 | P1: Ver serviços e profissionais | Execute (T4, T5) | Verified |
| BOOK-02 | P1: Ver horários disponíveis | Execute (T3, T4, T5) | Verified |
| BOOK-03 | P1: Confirmar agendamento | Execute (T1, T2, T4, T5) | Verified |

**Coverage:** 3 total, 3 implementados e verificados, 0 não mapeados. Tasks T1-T6 concluídas na
branch `feature/public-booking`.

---

## Success Criteria

- [x] `composer run test` 100% verde, incluindo testes cobrindo geração de horários, revalidação
      na criação (condição de corrida), busca/criação de `Customer`, e registro de consentimento —
      1573 passed, 8 skipped
- [x] Nenhum horário fora da disponibilidade real é oferecido nem aceito — bloqueio rígido testado
      explicitamente (diferente do comportamento consultivo da agenda interna)
- [x] `npm run check:imports` e `npm run build` passam
- [ ] Smoke test manual: abrir o link público, escolher serviço/profissional/horário, confirmar
      com consentimento, checar que o agendamento aparece na agenda interna e que o e-mail de
      confirmação foi enfileirado

**Pendente:** exercitar o fluxo completo visualmente num browser (mesma limitação recorrente já
registrada em AD-009/AD-010/AD-011/AD-012 — sem ferramenta de browser disponível nesta sessão).
