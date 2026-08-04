# Disponibilidade do Profissional — Spec

> Segundo item da sequência priorizada na análise de PO desta sessão: convite/gestão de usuários
> (feito, ver AD-011) → disponibilidade do profissional → agendamento público. Pré-requisito
> técnico do próximo item: sem noção de horário de funcionamento, um cliente se auto-agendando
> poderia marcar em cima de um horário em que o salão está fechado ou o profissional não trabalha.

- **Branch**: `feature/professional-availability` (de `develop`)

## Achado de pesquisa (2026-08-01)

Hoje não existe **nenhum** conceito de horário de funcionamento ou disponibilidade no código —
nem por salão, nem por profissional. `Appointment::computeHasConflict()` é o único mecanismo
relacionado, e ele só compara `starts_at` **idêntico** entre agendamentos do mesmo profissional
(não detecta sobreposição real de intervalo — um agendamento das 10h-11h e outro das 10h30-11h30
não são flagados), e mesmo esse conflito é puramente informativo: um badge (`has_conflict`) exibido
na UI, que **nunca bloqueia** a criação do agendamento em `AppointmentController::store()`.

## Decisões do usuário (capturadas na conversa de Specify, 2026-08-01)

1. **Escopo: horário de funcionamento do salão (grade semanal global) + folgas/bloqueios pontuais
   por profissional** — não é uma grade semanal individual completa por profissional. Cobre o caso
   de uso mais comum (salão com horário único, profissionais tendo folgas específicas) sem a
   superfície de dados/UI de uma grade por-profissional completa.
2. **Enforcement dividido**: o cálculo de disponibilidade é um serviço reutilizável
   (`AvailabilityChecker` ou equivalente); a agenda interna (`AppointmentController`) o usa como
   **aviso não-bloqueante** (mesmo espírito do badge `has_conflict` atual — a equipe consegue
   fazer encaixe fora do horário padrão, que é uma realidade operacional real); o agendamento
   público (próximo item da fila) vai reusar o mesmo serviço como **bloqueio rígido**. Esta feature
   não constrói o agendamento público — só entrega o serviço de disponibilidade pronto para ele.
3. **Corrigir junto o bug de conflito existente** — `computeHasConflict()` passa a comparar
   sobreposição real de intervalo (`starts_at`/`ends_at`), não mais igualdade exata de `starts_at`.

## Decisões adicionais (resolvidas durante a pesquisa de código, sem nova pergunta ao usuário)

- **Autorização dividida por precedente já existente no código**: horário de funcionamento do
  salão é uma configuração organizacional — segue o padrão admin-only de
  `OrganizationController::update()` (`abort_if(!$user->isAdmin(...))`). Folgas/bloqueios de
  profissional são dado operacional do dia a dia — seguem o padrão mais aberto de
  `ProfessionalPolicy::update()` (qualquer membro da organização pode registrar/editar/remover),
  não o padrão admin-only usado em `organization-user-management`.
- **Um único intervalo por dia da semana (sem múltiplos turnos)**: a grade de horário de
  funcionamento tem um `opens_at`/`closes_at` por dia (ou `is_closed`), sem suportar intervalo de
  almoço/múltiplos turnos no mesmo dia. Ver Out of Scope.

## Problem Statement

Não há como o sistema saber quando o salão está aberto ou quando um profissional está disponível —
toda a lógica de agendamento (interna e, futuramente, pública) opera sem essa informação. Isso é
inofensivo hoje porque só a equipe interna agenda (e ela já sabe o horário de cor), mas bloqueia
completamente o agendamento público: um cliente externo não tem como saber, nem o sistema tem como
impedir, uma marcação fora do horário viável.

## Goals

- [ ] **G1** — Admin configura a grade semanal de funcionamento do salão (por dia da semana:
      aberto com `opens_at`/`closes_at`, ou fechado)
- [ ] **G2** — Qualquer membro da organização registra um bloqueio pontual de disponibilidade para
      um profissional (dia inteiro ou um intervalo de horário específico num dia), com motivo
      opcional
- [ ] **G3** — Serviço reutilizável de disponibilidade (`AvailabilityChecker`) que responde "esse
      profissional está disponível nesse dia/horário?" considerando: (a) grade de funcionamento do
      salão para o dia da semana, (b) bloqueios pontuais do profissional para a data, (c)
      sobreposição real de horário com outros agendamentos do mesmo profissional
- [ ] **G4** — `Appointment::computeHasConflict()` passa a detectar sobreposição real de intervalo
      (`starts_at`/`ends_at`), não mais igualdade exata de `starts_at`
- [ ] **G5** — `AppointmentController` (create/update) expõe disponibilidade como informação
      não-bloqueante (mesmo padrão do `has_conflict` atual) — nunca impede salvar
- [ ] **G6** — UI: configuração de horário de funcionamento (seção nova, provavelmente em
      `/empresa`, mesmo padrão de seção empilhada usado para "Equipe"); bloqueios pontuais
      gerenciáveis a partir da tela de Profissionais

## Out of Scope

| Item | Motivo |
| --- | --- |
| Grade semanal individual completa por profissional | Decisão do usuário: só folgas pontuais, não uma segunda grade paralela à do salão |
| Múltiplos turnos/intervalo de almoço no mesmo dia | Decisão de escopo: um único intervalo aberto/fechado por dia nesta versão |
| Bloqueio rígido na agenda interna | Decisão do usuário: só aviso, o bloqueio rígido é do agendamento público (feature futura) |
| Construir o agendamento público em si | É o próximo item da fila, feature separada — esta entrega só o serviço de disponibilidade que ele vai consumir |
| Feriados/exceções de calendário nacional | Não solicitado; bloqueio pontual manual já cobre o caso ("salão fechado no feriado X") sem precisar de uma base de feriados |
| Notificação quando um profissional é bloqueado num horário com agendamento já marcado | Não solicitado; fica como aviso informativo (G5), não uma automação de conflito retroativo |

---

## User Stories

### P1: Configurar horário de funcionamento do salão ⭐ MVP

**User Story**: Como admin, quero definir os dias e horários em que o salão funciona, para que o
sistema saiba quando é possível agendar.

**Why P1**: É a base de tudo — sem isso não há "disponibilidade" para calcular.

**Acceptance Criteria**:

1. WHEN um admin envia `PUT /api/organization/business-hours` com um array de 7 entradas (uma por
   dia da semana, `day_of_week` 0-6, `is_closed` boolean, `opens_at`/`closes_at` obrigatórios
   quando `is_closed = false`) THEN o sistema SHALL salvar a grade completa da organização
2. WHEN `opens_at >= closes_at` num dia aberto THEN o sistema SHALL retornar erro de validação 422
3. WHEN um usuário sem `role = admin` tenta alterar THEN o sistema SHALL retornar 403
4. WHEN `GET /api/organization/business-hours` é chamado THEN o sistema SHALL retornar a grade
   atual (7 dias); se nunca configurada, todos os dias vêm como `is_closed = true` por padrão
   (organização nova não assume funcionamento nenhum até ser configurada)

**Independent Test**: Configurar segunda a sexta 9h-19h e sábado 9h-13h (domingo fechado);
`GET /api/organization/business-hours` deve retornar exatamente essa grade.

---

### P1: Registrar bloqueio pontual de disponibilidade do profissional ⭐ MVP

**User Story**: Como atendente ou admin, quero registrar que um profissional vai faltar ou sair
mais cedo num dia específico, para que isso fique refletido na disponibilidade dele.

**Why P1**: Sem isso, a disponibilidade calculada ignora completamente folgas/imprevistos —
metade do problema que esta feature resolve.

**Acceptance Criteria**:

1. WHEN um usuário envia `POST /api/professionals/{professional}/time-blocks` com `date` e,
   opcionalmente, `starts_at`/`ends_at` (ambos omitidos = bloqueio do dia inteiro) e `reason`
   opcional THEN o sistema SHALL criar o bloqueio
2. WHEN só um de `starts_at`/`ends_at` é enviado (sem o outro) THEN o sistema SHALL retornar 422
3. WHEN `starts_at >= ends_at` THEN o sistema SHALL retornar 422
4. WHEN `GET /api/professionals/{professional}/time-blocks` é chamado THEN o sistema SHALL listar
   os bloqueios (passados e futuros) desse profissional, ordenados por data
5. WHEN `DELETE /api/professionals/{professional}/time-blocks/{block}` é chamado THEN o sistema
   SHALL remover o bloqueio
6. WHEN o `{professional}` não pertence à organização atual THEN o sistema SHALL retornar 404

**Independent Test**: Criar um bloqueio de dia inteiro para uma data específica e um bloqueio
parcial (14h-16h) para outra data; `GET` deve listar os dois com os campos corretos; excluir um e
confirmar que só o outro permanece.

---

### P1: Serviço de disponibilidade reutilizável ⭐ MVP

**User Story**: Como sistema, preciso responder "esse profissional está disponível nesse
dia/horário?" de forma centralizada, para que a agenda interna e o futuro agendamento público usem
exatamente a mesma regra.

**Why P1**: É o que efetivamente entrega o objetivo da feature — sem isso, G1/G2 são só dados sem
uso.

**Acceptance Criteria**:

1. WHEN o serviço é chamado para um profissional + data + intervalo de horário THEN o sistema
   SHALL retornar indisponível se o dia da semana está fechado na grade de funcionamento do salão
2. WHEN o intervalo consultado cai fora do `opens_at`/`closes_at` do dia (mesmo com o salão aberto
   naquele dia) THEN o sistema SHALL retornar indisponível
3. WHEN existe um bloqueio pontual do profissional cobrindo total ou parcialmente o intervalo
   consultado (dia inteiro ou intervalo específico) THEN o sistema SHALL retornar indisponível
4. WHEN existe outro agendamento do mesmo profissional com sobreposição real de horário (não mais
   igualdade exata de `starts_at`) no intervalo consultado THEN o sistema SHALL retornar
   indisponível
5. WHEN nenhuma das condições acima se aplica THEN o sistema SHALL retornar disponível

**Independent Test**: Profissional com salão aberto 9h-19h numa terça; consultar 10h-11h retorna
disponível; consultar 8h-9h (fora do horário) retorna indisponível; criar um bloqueio pontual
10h-12h nessa terça e consultar 10h30-11h retorna indisponível; criar um agendamento existente
10h-11h e consultar 10h30-11h30 (sobreposição parcial, não igualdade exata) retorna indisponível.

---

### P2: Disponibilidade como aviso não-bloqueante na agenda interna

**User Story**: Como atendente, quero ver quando um agendamento que estou criando cai fora do
horário de funcionamento ou bate com uma folga do profissional, mas sem ser impedido de salvar
mesmo assim, porque encaixes acontecem na vida real.

**Why P2**: Consome o serviço de P1 anterior; é a superfície visível desta feature na agenda de
hoje — mas não é bloqueante, então tecnicamente a feature "funciona" sem isso (o serviço existe,
só não é mostrado ainda). Ainda assim é P2 (não P3) porque sem isso o serviço fica invisível para
quem usa a agenda no dia a dia.

**Acceptance Criteria**:

1. WHEN um agendamento é criado ou listado THEN a resposta SHALL incluir um indicador (ex.:
   `outside_availability: boolean`, mesmo padrão do `has_conflict` já existente) calculado via o
   serviço de disponibilidade
2. WHEN o indicador é `true` THEN o sistema SHALL permitir salvar/atualizar normalmente — nunca
   retorna 422 por causa disso
3. WHEN a UI exibe o card/linha do agendamento THEN ela SHALL mostrar um aviso visual quando
   `outside_availability` for `true`, no mesmo espírito do badge de conflito já usado hoje

**Independent Test**: Criar um agendamento fora do horário de funcionamento configurado; a resposta
da API deve incluir `outside_availability: true` e ainda assim retornar 201.

---

## Edge Cases

- Organização sem grade de horário configurada (todos os dias `is_closed = true` por padrão) →
  todo agendamento sai como indisponível (`outside_availability: true`) até o admin configurar —
  aceitável, é só aviso, não bloqueio (G5)
- Bloqueio pontual de profissional numa data em que o salão já está fechado pela grade semanal →
  redundante mas permitido, sem erro (o resultado final de disponibilidade já seria indisponível
  de qualquer forma)
- Dois bloqueios pontuais sobrepostos para o mesmo profissional/data → permitido, sem validação de
  duplicidade (mesmo espírito de "múltiplas conferências para o mesmo período" na feature de
  Conferência de Caixa — não vale a pena travar por causa disso)
- `Appointment::computeHasConflict()` corrigido (G4) muda o resultado de agendamentos já existentes
  que hoje não eram flagados (sobreposição parcial que não tinha `starts_at` idêntico) — é uma
  correção de bug, não uma migração de dados (o campo é sempre calculado on-the-fly, nunca
  persistido)

---

## Requirement Traceability

| Requirement ID | Story | Fase | Status |
| --- | --- | --- | --- |
| AVAIL-01 | P1: Horário de funcionamento do salão | Execute (T1, T6, T9) | Verified |
| AVAIL-02 | P1: Bloqueio pontual do profissional | Execute (T2, T7, T10) | Verified |
| AVAIL-03 | P1: Serviço de disponibilidade | Execute (T4, T5) | Verified |
| AVAIL-04 | P2: Aviso não-bloqueante na agenda interna | Execute (T8, T11) | Verified |

**Coverage:** 4 total, 4 implementados e verificados, 0 não mapeados. Tasks T1-T11 concluídas na
branch `feature/professional-availability`, mais uma tarefa não planejada (G4: correção do bug de
overlap em `computeHasConflict`) executada como T3.

---

## Success Criteria

- [x] `composer run test` 100% verde, incluindo novos testes cobrindo grade de horário, bloqueios
      pontuais, serviço de disponibilidade (todas as combinações da AC da história P1) e a correção
      do bug de conflito — 1554 passed, 8 skipped
- [x] Nenhum endpoint desta feature bloqueia a criação/atualização de agendamento — sempre 201/200,
      disponibilidade é só informativa nesta fase — coberto por teste dedicado
      (`AppointmentAvailabilityTest`)
- [x] `npm run check:imports` e `npm run build` passam
- [ ] Smoke test manual: configurar horário do salão, registrar uma folga pontual, criar um
      agendamento dentro e fora do horário, confirmar que ambos salvam mas o aviso aparece
      corretamente só no segundo caso

**Pendente:** exercitar o fluxo completo visualmente num browser (mesma limitação recorrente já
registrada em AD-009/AD-010/AD-011 — sem ferramenta de browser disponível nesta sessão).

**Achado durante Execute, fora do escopo original:** a correção do overlap (G4) revelou que o
macro `loadHasConflict` filtra candidatos pelo **próprio** status (`cancelled`/`no_show` excluído
da avaliação), separado do filtro de status do agendamento *concorrente* dentro de
`computeHasConflict()`. Um teste novo que não fixava `status` explicitamente em ambos os lados
ficou flaky (~40% de falha) até isso ser percebido e corrigido — ver commit `cd551c8a`.
