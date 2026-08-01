# Conferência de Caixa (Cash Reconciliation) — Spec

> Reintroduz a capacidade de "conferir" o faturamento de um período, removida junto com o módulo de
> Caixa em `.specs/features/remove-cash-register-session/` (PR #55, 2026-07-20). Daquela vez, o
> motivo da remoção foi que o salão nunca conferia dinheiro físico e o gate de "caixa aberto"
> bloqueava lançamentos sem nenhum benefício real. O cliente agora pediu de volta a capacidade de
> conferência — mas manter lançamentos livres (sem sessão, sem bloqueio) é requisito não-negociável.
> Ver decisões do usuário abaixo.

- **Branch**: `feature/cash-reconciliation` (de `develop`)
- **Precede**: v1.0.0 no ROADMAP (a confirmar posição exata na próxima atualização do roadmap)

## Decisões do usuário (capturadas na conversa de Specify, 2026-08-01)

1. **Escopo = faturamento total, todos os métodos de pagamento** — não é conferência de dinheiro
   físico (cash). `valor esperado` soma `DailyServiceEntry` pagos + `CashTransaction` do período,
   independente de `payment_method`.
2. **Qualquer usuário da organização pode criar e ver** — mesma política de autorização já usada em
   `CashTransactionPolicy` (checa só `organization_id`, sem distinção de `role`).
3. **Registro imutável** — uma conferência criada nunca é editada nem excluída. Mesmo padrão de
   `loyalty_point_transactions` e `audit_logs` (ambos ledgers append-only, nenhum dos dois usa
   soft delete). Se o usuário contou errado, cria uma nova conferência corrigida.
4. **UI: nova aba "Conferência" em `/relatorios`** — segue o precedente já estabelecido pela aba
   "Transações" (que substituiu a página `/caixa` antiga), reaproveitando os filtros de data e o
   padrão de layout que já existem em `Reports.vue`.

## Problem Statement

Hoje não existe nenhuma forma de comparar "quanto o sistema calcula que entrou" com "quanto o
usuário efetivamente apurou" para um período — o módulo de Caixa que fazia isso foi removido porque
a mecânica de sessão (abrir/fechar) travava lançamentos sem necessidade. O cliente sente falta
especificamente da conferência (auditoria do faturamento), não da sessão. Falta uma forma de
registrar esse comparativo sem reintroduzir qualquer bloqueio de escrita.

## Goals

- [ ] **G1** — Permitir registrar uma conferência (valor esperado calculado × valor contado
      informado) para um intervalo de datas livre, a qualquer momento
- [ ] **G2** — `valor esperado` é calculado a partir de `DailyServiceEntry` pagos +
      `CashTransaction` do período (mesma agregação que já existe em `ReportsController`), e
      **persistido no momento da criação** — não é recalculado depois, mesmo que lançamentos do
      período mudem posteriormente (mesmo precedente de `professional_amount`/`salon_amount`
      persistidos em `DailyServiceEntry`, regra de negócio #2 do `CLAUDE.md`)
- [ ] **G3** — Nenhuma escrita em `CashTransaction`/`DailyServiceEntry` é bloqueada antes, durante
      ou depois de criar uma conferência — requisito não-negociável, é o motivo desta feature
      existir em vez de reviver o módulo antigo
- [ ] **G4** — Histórico de conferências consultável (lista paginada), com autoria (`created_by`)
- [ ] **G5** — Nova aba "Conferência" em `/relatorios`, seguindo o padrão visual/estrutural das
      abas existentes (`resumo`, `despesas`, `pagamentos`, `transacoes`, `desempenho`)

## Out of Scope

Explicitamente excluído. Documentado para prevenir scope creep.

| Item | Motivo |
| --- | --- |
| Editar ou excluir uma conferência já criada | Decisão do usuário: registro imutável, tipo ledger |
| Bloqueio de lançamentos por conferência pendente/feita | Requisito não-negociável desta feature — não pode reintroduzir gate, é a razão da remoção anterior |
| Restringir criação/visualização a `role = admin` | Decisão do usuário: qualquer membro da organização pode criar/ver |
| Conferência restrita a `payment_method = cash` | Decisão do usuário: escopo é faturamento total, todos os métodos |
| Notificação/e-mail ao registrar conferência | Resumo periódico por e-mail já foi definido como feature separada e fora de escopo na spec de remoção do caixa |
| Exportação/CSV do histórico de conferências | Não solicitado; candidato a backlog futuro |
| Fechamento formal de período / bloqueio de edição de lançamentos passados | Mesma decisão da remoção do caixa: relatório sempre dinâmico, sem "fechar o dia" |
| Impedir conferências duplicadas/sobrepostas no mesmo intervalo | Não solicitado — múltiplas conferências para o mesmo período são permitidas (ex.: recontar depois de um erro), sem constraint de unicidade |

---

## User Stories

### P1: Registrar conferência de faturamento para um período ⭐ MVP

**User Story**: Como atendente ou admin, quero registrar uma conferência comparando o valor
calculado pelo sistema com o valor que apurei manualmente para um intervalo de datas, a qualquer
momento, sem precisar abrir ou fechar nenhuma sessão de caixa, para ter um registro de auditoria do
faturamento quando eu quiser conferir.

**Why P1**: É o requisito central — sem isso a feature não entrega o valor pedido pelo cliente.

**Acceptance Criteria**:

1. WHEN o usuário envia `POST /api/cash-reconciliations` com `start_date`, `end_date` e
   `counted_amount` THEN o sistema SHALL calcular `expected_amount` somando `DailyServiceEntry`
   com `payment_status = paid` e `service_date` no intervalo (`gross_amount`) mais
   `CashTransaction` no intervalo (`income` + `supply` − `expense` − `withdrawal`), e persistir
   `expected_amount`, `counted_amount` e `difference_amount` (`counted_amount − expected_amount`)
   no momento da criação
2. WHEN `start_date`/`end_date` estão ausentes, inválidos, ou `end_date < start_date` THEN o
   sistema SHALL retornar erro de validação 422 (mesmas regras de `App\Support\DateRange`)
3. WHEN `counted_amount` está ausente, não-numérico ou negativo THEN o sistema SHALL retornar erro
   de validação 422
4. WHEN não há nenhum lançamento no período THEN `expected_amount` SHALL ser `0`, e a criação da
   conferência SHALL ser permitida normalmente (mostrando a diferença total como `counted_amount`)
5. WHEN uma conferência é criada THEN o sistema SHALL persistir `created_by` (usuário autenticado)
   e `note` (observação opcional, nullable)
6. WHEN uma conferência é criada para um período que já teve outra conferência (mesmo intervalo ou
   sobreposto) THEN o sistema SHALL permitir normalmente, sem nenhuma validação de duplicidade

**Independent Test**: Numa organização com um `DailyServiceEntry` pago de R$100 e uma
`CashTransaction` tipo `supply` de R$20 dentro de um intervalo, `POST /api/cash-reconciliations`
com `counted_amount = 115` deve retornar 201 com `expected_amount = 120`,
`difference_amount = -5`. Logo em seguida, criar uma nova `CashTransaction` ou
`DailyServiceEntry` (pago ou não) deve funcionar normalmente, sem qualquer erro relacionado à
conferência criada.

---

### P1: Listar histórico de conferências ⭐ MVP

**User Story**: Como usuário da organização, quero ver a lista de conferências já registradas, com
valor esperado, contado, diferença e quem registrou, para acompanhar o histórico de auditoria do
faturamento.

**Why P1**: Sem visualização, o registro criado em P1 anterior não tem uso prático.

**Acceptance Criteria**:

1. WHEN o usuário chama `GET /api/cash-reconciliations` THEN o sistema SHALL retornar uma lista
   paginada das conferências da organização atual, ordenadas por `created_at` desc, incluindo
   `start_date`, `end_date`, `expected_amount`, `counted_amount`, `difference_amount`, `note` e o
   nome do autor (`creator`)
2. WHEN a organização não tem nenhuma conferência registrada THEN o sistema SHALL retornar lista
   vazia (não erro)
3. WHEN o usuário pertence a outra organização THEN o sistema SHALL NUNCA retornar conferências de
   organizações diferentes (via `BelongsToOrganization`, mesmo padrão de todo o resto do app)

**Independent Test**: Criar 2 conferências numa organização A e 1 numa organização B; `GET
/api/cash-reconciliations` autenticado como usuário de A deve retornar só as 2 de A.

---

### P2: Aba "Conferência" em `/relatorios`

**User Story**: Como usuário, quero registrar e visualizar conferências direto na tela de
Relatórios, sem navegar para uma página separada, para manter o fluxo de análise financeira num
único lugar.

**Why P2**: É a superfície visível da feature — sem isso, a conferência só existe via API.

**Acceptance Criteria**:

1. WHEN o usuário acessa `/relatorios` e clica na aba "Conferência" THEN o sistema SHALL exibir um
   formulário de registro (intervalo de datas, valor contado, observação opcional) e a lista
   histórica de conferências já criadas
2. WHEN o usuário submete o formulário THEN o sistema SHALL criar a conferência via
   `POST /api/cash-reconciliations`, exibir o resultado (`expected_amount` calculado e a
   diferença) e atualizar a lista, sem recarregar a página
3. WHEN `difference_amount` é negativo (faltou dinheiro) THEN a UI SHALL destacar visualmente de
   forma diferente de quando é positivo ou zero (mesmo padrão de cores usado em outras métricas da
   página, ex. lucro/prejuízo)
4. WHEN o usuário está em qualquer outra aba THEN nenhum aviso ou bloqueio relacionado a
   "conferência pendente" SHALL aparecer em nenhum outro lugar do app (reforça G3)

**Independent Test**: Na aba "Conferência", registrar uma conferência com diferença negativa e uma
com diferença positiva; confirmar que ambas aparecem na lista com destaque visual distinto, e que
nenhuma outra tela (Dashboard, Lançamentos, Transações) exibe qualquer referência a essas
conferências ou a estado de caixa.

---

## Edge Cases

- Conferência criada para um período e, depois, um lançamento daquele período é editado/excluído
  → `expected_amount`/`difference_amount` da conferência já criada SHALL permanecer inalterados
  (snapshot, não recalculado — ver G2)
- Intervalo de datas no futuro → permitido, sem validação especial (não é responsabilidade do
  sistema julgar se faz sentido conferir período futuro)
- `counted_amount = 0` com `expected_amount > 0` → permitido, `difference_amount` fica negativo
  igual a `-expected_amount`
- Duas conferências para o mesmo intervalo exato → permitido (ver Out of Scope), útil para
  recontagem após erro de digitação
- Usuário tenta `PUT`/`PATCH`/`DELETE` em `/api/cash-reconciliations/{id}` → rota SHALL NÃO
  existir (405/404), reforçando imutabilidade (G do registro imutável)

---

## Requirement Traceability

| Requirement ID | Story | Fase | Status |
| --- | --- | --- | --- |
| CREC-01 | P1: Registrar conferência | Execute | Verified |
| CREC-02 | P1: Listar histórico | Execute | Verified |
| CREC-03 | P2: Aba "Conferência" em /relatorios | Execute | Verified |

**Coverage:** 3 total, 3 implementados e verificados, 0 não mapeados. Escopo classificado como
Medium (auto-sizing) — Design/Tasks formais pulados, execução direta em 3 passos atômicos (ver
commits `dd0f6d36`, `1b21aad0`, `60d118f0` na branch `feature/cash-reconciliation`).

---

## Success Criteria

- [x] `composer run test` 100% verde, incluindo novos testes cobrindo `CashReconciliation`
      (cálculo de `expected_amount`, imutabilidade, tenant scoping) — 1472 passed, 8 skipped
- [x] `POST /api/cash-reconciliations` nunca depende de nenhum estado de caixa/sessão — criar uma
      conferência não bloqueia, e não é bloqueado por, nenhum lançamento de `CashTransaction` ou
      `DailyServiceEntry` antes/depois (coberto por teste dedicado)
- [x] Não existem rotas `PUT`/`PATCH`/`DELETE` para `cash-reconciliations` (registro imutável;
      `apiResource(...)->only(['index', 'store'])`)
- [x] Aba "Conferência" funcional em `/relatorios`, seguindo o padrão visual das abas existentes
- [x] `npm run check:imports` e `npm run build` passam

**Pendente:** exercitar o fluxo completo visualmente num browser (mesma limitação já registrada em
AD-009 — sem ferramenta de browser disponível nesta sessão).
