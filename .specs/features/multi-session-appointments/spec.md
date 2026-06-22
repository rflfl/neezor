# Multi-Session Appointments — Spec

> Refatoração: substituir o módulo "Pacotes" por sessões múltiplas nativas em Appointments.

## Problem Statement

O módulo de Pacotes (`ServicePackageTemplate`, `ServicePackagePurchase`, `ServicePackageUsage`)
foi introduzido para suportar tratamentos com múltiplas sessões (ex.: depilação a laser, 4 sessões).
A abstração criou atrito operacional: o utilizador precisa primeiro **vender** um pacote (com fluxo
de caixa à parte) e depois **agendar** as sessões, com dois conceitos paralelos. O requisito real do
salão é mais simples: ao **agendar um serviço**, definir quantas sessões e o sistema pré-agenda
todas. A cobrança fica no fluxo normal de lançamentos.

Decidido: **substituir** (não coexistir) o módulo de Pacotes pela versão nativa em Appointments.
Os dados existentes de pacotes serão apagados (destructive migration).

## Goals

- [ ] **G1** — Ao agendar um serviço, o utilizador pode definir o número de sessões (N ≥ 1)
- [ ] **G2** — O sistema cria N agendamentos com intervalo de 7 dias, mesmo cliente, mesmo profissional, mesmo horário
- [ ] **G3** — Cada agendamento da série exibe o número da sessão (ex.: `2/4`) na agenda
- [ ] **G4** — Apenas o **1º agendamento** da série gera lançamento (daily_service_entry), com o **valor total** (N × preço) marcado como pago
- [ ] **G5** — Detecção de conflitos (mesmo profissional, mesma data/hora) sinaliza todas as sessões conflitantes sem bloquear a criação
- [ ] **G6** — Módulo "Pacotes" completamente removido (API, UI, models, migrations, testes, navegação)

## Out of Scope

| Feature                              | Reason                                                                          |
| ------------------------------------ | ------------------------------------------------------------------------------- |
| Intervalo configurável (≠ 7 dias)    | Requisito explícito do utilizador é 7 dias; configurabilidade é YAGNI           |
| Profissionais diferentes por sessão  | Não é o caso de uso real; complica comissão e snapshot de preço                |
| Cascata em reagendamento             | Cada sessão é editável independentemente; alerta quando quebra intervalo        |
| Alterar N após criar                 | Cria-se nova série se necessário; evita reordenação de IDs / referências        |
| Migração de dados de pacotes         | Hard delete (decisão de produto)                                                |
| Pacotes sem data fixa (avulsos)      | Já existe o fluxo de lançamento avulso sem agendamento prévio                   |
| Templates de pacote reutilizáveis    | Substituídos pelo próprio `Service` (cada serviço tem o seu preço)              |
| Venda de pacote como receita distinta | Toda receita entra via lançamentos (daily_service_entries)                      |

---

## User Stories

### P1: Agendar N sessões de um serviço ⭐ MVP

**User Story**: Como atendente, ao criar um agendamento, quero definir o número de sessões para que o sistema pré-agende todas as sessões a 7 dias de intervalo, sem precisar vender um pacote antes.

**Why P1**: É o requisito principal. Sem isso, a feature não entrega valor.

**Acceptance Criteria**:

1. WHEN o utilizador cria um agendamento com `sessions_count = 4` THEN o sistema SHALL criar 4 agendamentos em datas `D`, `D+7`, `D+14`, `D+21` dias, mesmo cliente/profissional/serviço/horário
2. WHEN o utilizador cria um agendamento com `sessions_count = 1` THEN o sistema SHALL criar apenas 1 agendamento (mesmo comportamento atual)
3. WHEN uma sessão da série tem conflito (mesmo profissional, mesma data+hora) THEN o sistema SHALL criar todas as N sessões e sinalizar os índices em conflito na resposta
4. WHEN o utilizador cria a série THEN todos os agendamentos SHALL ter o mesmo `series_id` (UUID)
5. WHEN o utilizador visualiza a agenda THEN cada agendamento da série SHALL exibir badge `N/M` (ex.: `2/4`)
6. WHEN o utilizador edita um agendamento da série THEN SHALL permitir editar data/horário/cliente/profissional individualmente SEM cascata
7. WHEN o utilizador exclui um agendamento do meio da série THEN o sistema SHALL excluir apenas aquele, mantendo o `series_id` nos restantes (gap na numeração é aceitável)

**Independent Test**: Criar agendamento com `sessions_count = 3`, data `2026-07-01`, horário `10:00`, profissional X, serviço Y. Verificar via API que existem 3 appointments com `series_id` comum, datas `2026-07-01`, `2026-07-08`, `2026-07-15`, mesmo `starts_at`, e que cada um tem `session_number` 1, 2, 3 respetivamente.

---

### P1: 1ª sessão gera lançamento com valor total ⭐ MVP

**User Story**: Como atendente, ao finalizar a 1ª sessão de um tratamento, quero que o sistema gere automaticamente o lançamento com o valor total do tratamento (N × preço do serviço), para que o cliente pague tudo de uma vez.

**Why P1**: Atende ao requisito "valor normalmente pago na 1ª sessão" e simplifica o caixa (1 transação por tratamento).

**Acceptance Criteria**:

1. WHEN o utilizador finaliza (status = `completed`) o 1º agendamento de uma série (`session_number = 1`) THEN o sistema SHALL permitir criar 1 `daily_service_entry` com `gross_amount = N × service_price`
2. WHEN o utilizador tenta criar lançamento a partir de uma sessão com `session_number > 1` THEN o sistema SHALL retornar 422 com mensagem "Apenas a primeira sessão gera lançamento"
3. WHEN o 1º agendamento já tem lançamento THEN tentativas de criar 2º SHALL retornar 422 com mensagem "Já existe lançamento para este agendamento"
4. WHEN o lançamento é criado a partir da 1ª sessão THEN `professional_amount` SHALL ser `gross_amount × professional_percentage / 100` (igual ao cálculo atual)
5. WHEN o 2º/3º/N-ésimo agendamento é finalizado THEN o sistema SHALL permitir alterar status normalmente mas NÃO SHALL oferecer a ação "Finalizar e Cobrar" (já não há cobrança a fazer)

**Independent Test**: Criar série de 3 sessões, finalizar a 1ª, criar lançamento via `POST /api/daily-service-entries` com `appointment_id = id_1st`. Verificar que o entry tem `gross_amount = 3 × service.price`, `original_appointment_price = service.price`. Tentar criar 2º lançamento com `appointment_id = id_2nd` deve retornar 422.

---

### P1: Módulo Pacotes removido completamente ⭐ MVP

**User Story**: Como developer, quero que toda a superfície de Pacotes seja removida (código, UI, rotas, migrations, testes) para que o sistema tenha uma única fonte de verdade para sessões múltiplas.

**Why P1**: Sem remoção, manteríamos dead code + UI órfã + migrations desnecessárias.

**Acceptance Criteria**:

1. WHEN aceder a `GET /pacotes` THEN a rota SHALL retornar 404 (ou redirect)
2. WHEN aceder a `GET /api/service-package-templates` THEN SHALL retornar 404
3. WHEN aceder a `GET /api/service-package-purchases` THEN SHALL retornar 404
4. WHEN aceder a `GET /api/customers/{id}/packages` THEN SHALL retornar 404
5. WHEN aceder a `POST /api/customers/{id}/use-package` THEN SHALL retornar 404
6. WHEN aceder ao menu lateral THEN "Pacotes" SHALL NÃO aparecer
7. WHEN corre `php artisan migrate:fresh` THEN as tabelas `service_package_*` SHALL NÃO existir e a coluna `series_id` SHALL existir em `appointments`

**Independent Test**: Após deploy, nenhuma das URLs acima responde 200. Migration `2026_05_28_000001_create_service_package_tables` é revertida e substituída. Coluna `appointments.package_purchase_id` não existe. Coluna `appointments.series_id` existe como UUID nullable.

---

### P2: Preview de séries antes de criar

**User Story**: Como atendente, antes de confirmar a criação de N agendamentos, quero ver um preview das datas e conflitos, para decidir se ajusto algo.

**Why P2**: Melhora a confiança do utilizador, mas o sistema funciona sem isso (cria e devolve conflitos).

**Acceptance Criteria**:

1. WHEN o utilizador marca "Múltiplas sessões" e preenche data THEN o sistema SHALL mostrar preview em tempo real com as N datas geradas
2. WHEN há conflito com agendamento existente THEN o preview SHALL marcar visualmente as datas em vermelho
3. WHEN `sessions_count = 1` THEN o preview SHALL ficar oculto

**Independent Test**: Abrir modal de novo agendamento, marcar multi-sessão, escolher data que conflita, ver badge vermelha na sessão afetada no preview.

---

### P2: Alerta ao reagendar quebrando intervalo

**User Story**: Como atendente, ao reagendar uma sessão para uma data que quebra o intervalo de 7 dias, quero ver um aviso, para que a quebra seja intencional.

**Why P2**: Já existe no código atual (`seriesRescheduleWarning`); manter comportamento.

**Acceptance Criteria**:

1. WHEN o utilizador edita um agendamento com `series_id` e move a data para fora do intervalo de 7 dias das outras sessões THEN o sistema SHALL exibir aviso "Reagendamentos não cascateiam: a sessão X/Y está em Z (N dia(s) de diferença)"
2. WHEN o utilizador edita e mantém o intervalo THEN o aviso SHALL NÃO aparecer

**Independent Test**: Criar série de 3 sessões (datas 1, 8, 15). Editar sessão 2 para data 9. Verificar aviso exibido. Mover de volta para 8. Aviso some.

---

### P3: Badges e UI affordance consistentes

**User Story**: Como developer, quero que todos os pontos onde uma série é exibida (agenda, calendário mensal, detalhe do cliente) mostrem a info de sessão de forma consistente.

**Why P3**: Polish, não bloqueia.

**Acceptance Criteria**:

1. WHEN o utilizador visualiza o detalhe do cliente (`/clientes/{id}`) THEN SHALL listar os agendamentos futuros agrupados por `series_id` com label "Tratamento: N sessões, M restantes"

---

## Edge Cases

- WHEN `sessions_count = 0` no request THEN SHALL retornar 422 ("sessions_count must be at least 1")
- WHEN `sessions_count > 52` (1 ano de sessões semanais) THEN SHALL retornar 422 com mensagem clara
- WHEN a 1ª sessão de uma série é cancelada (`status = cancelled`) THEN a 2ª sessão SHALL tornar-se "efetivamente a 1ª" para fins de geração de lançamento? **Decisão pendente** (ver context.md §Edge case)
- WHEN um agendamento da série é alterado de serviço THEN os outros SHALL manter o serviço original (snapshot por appointment)
- WHEN um agendamento da série é excluído THEN os outros SHALL manter `series_id` (não ficam órfãos)
- WHEN existe um agendamento `series_id = null` (sessão única) THEN o badge de sessão SHALL NÃO aparecer
- WHEN o utilizador cria a série e algumas datas caem em feriados/passados THEN SHALL criar mesmo assim (regra de negócio: validação de horário de funcionamento é separada)
- WHEN o serviço tem `duration_minutes = 0` THEN o `ends_at` SHALL ser igual a `starts_at` (não deve quebrar)

---

## Requirement Traceability

| Requirement ID | Story                                            | Phase  | Status  |
| -------------- | ------------------------------------------------ | ------ | ------- |
| MSESS-01       | P1: Agendar N sessões (criação de série)         | Design | Pending |
| MSESS-02       | P1: Agendar N sessões (intervalo 7 dias)         | Design | Pending |
| MSESS-03       | P1: Agendar N sessões (mesmo prof/cliente/serviço)| Design | Pending |
| MSESS-04       | P1: Agendar N sessões (sinalização de conflitos) | Design | Pending |
| MSESS-05       | P1: Agendar N sessões (UUID series_id)           | Design | Pending |
| MSESS-06       | P1: Badge `N/M` na agenda                        | Design | Pending |
| MSESS-07       | P1: Edição individual sem cascata                | Design | Pending |
| MSESS-08       | P1: Exclusão individual mantém series_id         | Design | Pending |
| MSESS-09       | P1: 1ª sessão gera lançamento com valor total    | Design | Pending |
| MSESS-10       | P1: 2ª+ sessão NÃO gera lançamento (422)         | Design | Pending |
| MSESS-11       | P1: Bloqueio de 2º lançamento p/ mesmo appt      | Design | Pending |
| MSESS-12       | P1: Cálculo de comissão no lançamento            | Design | Pending |
| MSESS-13       | P1: Remoção de rotas de Packages                 | Design | Pending |
| MSESS-14       | P1: Remoção de UI de Packages                    | Design | Pending |
| MSESS-15       | P1: Remoção de models/migrations de Packages     | Design | Pending |
| MSESS-16       | P1: Remoção de testes de Packages                | Design | Pending |
| MSESS-17       | P2: Preview de séries                            | Design | Pending |
| MSESS-18       | P2: Aviso de quebra de intervalo                 | Design | Pending |
| MSESS-19       | P3: Badge de série no detalhe do cliente         | Backlog| Pending |

**Coverage**: 19 total, 0 mapped to tasks, 19 unmapped ⚠️ (próximo passo: design → tasks)

---

## Success Criteria

- [ ] Criar agendamento com 4 sessões resulta em 4 appointments + 1 entry (após finalizar 1ª) com valor total
- [ ] `php artisan migrate:fresh` + `composer run test` passam 100% (após remoção dos testes de Packages e adição dos novos)
- [ ] Nenhuma referência a `package_purchase_id` / `ServicePackage*` / `packageSession` no código (verificado por grep)
- [ ] UI do menu lateral não mostra "Pacotes"
- [ ] Bundle JS do frontend reduzido (Pages/Packages.vue removido)
- [ ] 0 regressões: smoke test manual cobre criar agendamento simples, criar série, finalizar 1ª sessão, gerar lançamento, ver badge na agenda
