# Remove Cash Register Session — Spec

> Substitui o item de backlog "v0.5.3 — Sangria/Suprimento no caixa (melhorar UX)" do
> `.specs/project/ROADMAP.md`. Durante a conversa de Specify ficou claro que o problema real não é
> UX de um formulário — é o próprio conceito de "caixa" (sessão abrir/fechar com
> `expected_amount`/`counted_amount`) que não corresponde à forma como o salão opera hoje: ninguém
> confere dinheiro físico, então abrir/fechar caixa é burocracia pura que bloqueia lançamentos sem
> nenhum benefício de reconciliação real. Ver decisões do usuário abaixo.

- **Branch**: `refactor/remove-cash-register-session` (de `develop`)
- **Versão-alvo**: substitui `v0.5.3` no ROADMAP

## Decisões do usuário (capturadas na conversa de Specify, 2026-07-20)

1. **Sem conferência de dinheiro físico** — nunca foi usada; abrir/fechar caixa é só burocracia.
2. **Migração destrutiva permitida** — pode recomeçar do zero, mesmo precedente do refactor de
   Pacotes (`multi-session-appointments`, MSESS-ADR-005).
3. **Mantém os 4 tipos de transação** (`income`/`expense`/`withdrawal`/`supply` — entrada/saída/
   sangria/suprimento) como categorias, só sem exigir sessão de caixa aberta para lançar.
4. **Sem consolidação/fechamento formal** — o relatório financeiro é sempre dinâmico, calculado
   sobre um intervalo de datas (como `/api/reports` já faz), sem nenhum "fechar o dia".
5. **E-mails de abertura/fechamento removidos completamente** — sem sessão de caixa, não há mais
   evento para notificar; nenhuma substituição (resumo periódico é feature separada, fora de
   escopo).
6. **Nova aba "Transações" dentro de `/relatorios`** substitui `/caixa` — decisão revisada na fase
   Design (2026-07-20): em vez de uma página `/financeiro` nova, reaproveita `Reports.vue`
   (já tem abas + CRUD inline de despesas no mesmo padrão), adicionando uma 4ª aba com botões
   rápidos para lançar entrada/saída/sangria/suprimento num modal, sem navegação para páginas
   separadas por tipo. Ver `design.md` para o racional completo.

## Problem Statement

O módulo de Caixa (`CashRegister`) exige que o usuário abra uma "sessão" antes de poder registrar
qualquer lançamento pago ou transação avulsa (sangria/suprimento/entrada/saída), e fecha essa
sessão reconciliando `expected_amount` (calculado) vs `counted_amount` (contado manualmente). Na
prática, o salão nunca confere dinheiro físico — abrir/fechar caixa é um passo burocrático que só
bloqueia o fluxo de trabalho, sem função real de controle. Pior: o relatório financeiro atual
(`/api/reports`) nem inclui as transações de caixa (`CashTransaction`) nos totais — só
`DailyServiceEntry` (serviços) e `MonthlyExpense` (despesas mensais) — então sangria/suprimento
hoje vivem num silo desconectado da visão financeira real do negócio.

## Goals

- [ ] **G1** — Remover completamente o conceito de sessão de caixa (`CashRegister` model,
      controller, policy, eventos de abertura/fechamento, e-mails, migrations relacionadas)
- [ ] **G2** — Lançamentos pagos (`DailyServiceEntry`) e transações (`CashTransaction`) deixam de
      exigir qualquer estado de "caixa aberto" — podem ser criados a qualquer momento
- [ ] **G3** — `CashTransaction` mantém os 4 tipos (income/expense/withdrawal/supply), perde o
      vínculo `cash_register_id`, passa a existir como registro solto com `organization_id` +
      `created_by` + timestamp
- [ ] **G4** — `/api/reports` passa a incluir `CashTransaction` (entrada/saída/sangria/suprimento)
      nos totais do período, junto com `DailyServiceEntry` e `MonthlyExpense` — fechando o gap
      atual
- [ ] **G5** — Nova aba "Transações" em `/relatorios` substitui `/caixa` e `/caixa/transacoes/{type}`: relatório
      contínuo + modais rápidos de lançamento, sem navegação entre páginas por tipo
- [ ] **G6** — Toda a UI de sessão de caixa é removida (banners de status/stale, modal de
      fechamento, composable `useCashRegisterStatus`, bloqueios de "Pago" no checkout)
- [ ] **G7** — Notificações por e-mail de abertura/fechamento de caixa são removidas

## Out of Scope

| Item | Motivo |
| --- | --- |
| Resumo financeiro periódico por e-mail | Decisão do usuário: feature separada, não faz parte desta remoção |
| Relatórios em PDF | Já é item separado no backlog (`v1.0.0`) |
| Migração de dados históricos de `cash_registers`/vínculo `cash_register_id` | Destrutivo por decisão do usuário — mesmo precedente do refactor de Pacotes |
| Fechamento/consolidação formal de período | Decisão do usuário: relatório sempre dinâmico, sem "fechar o dia" |
| Alterar `MonthlyExpense` ou sua UI (`/despesas`) | Já funciona de forma independente do caixa; fora do escopo |
| Dashboard: card "Abrir/fechar caixa" | Repontado para `/relatorios` — tratado em G5, não é um item à parte |

---

## User Stories

### P1: Lançar entrada/saída/sangria/suprimento sem caixa aberto ⭐ MVP

**User Story**: Como atendente, quero registrar uma sangria, suprimento, entrada ou saída de caixa
a qualquer momento, sem precisar abrir uma sessão de caixa antes, para que o fluxo de trabalho não
seja bloqueado por uma etapa burocrática sem função real.

**Why P1**: É o requisito central — sem isso, a feature não entrega valor.

**Acceptance Criteria**:

1. WHEN o utilizador cria uma `CashTransaction` (qualquer um dos 4 tipos) THEN o sistema SHALL
   aceitar sem checar nenhum estado de "caixa aberto"
2. WHEN o utilizador finaliza um agendamento como "Pago" (`DailyServiceEntry`) THEN o sistema SHALL
   aceitar sem checar nenhum estado de "caixa aberto"
3. WHEN a `CashTransaction` é criada THEN o sistema SHALL persistir `organization_id` (via
   `BelongsToOrganization`) e `created_by` (ator autenticado), SEM `cash_register_id`
4. WHEN o utilizador edita ou exclui uma `CashTransaction` THEN o sistema SHALL permitir a operação
   baseado apenas em `organization_id` + policy (sem depender de "caixa atual aberto")

**Independent Test**: Criar uma organização nova (sem nenhum `CashRegister`), autenticar, e criar
uma `CashTransaction` do tipo `withdrawal` diretamente via `POST /api/cash-transactions` — deve
retornar 201, sem qualquer erro relacionado a caixa.

---

### P1: Relatório financeiro inclui transações de caixa ⭐ MVP

**User Story**: Como dono do salão, quero que o relatório financeiro (`/api/reports`) mostre
entrada/saída/sangria/suprimento junto com os lançamentos de serviço e despesas, para ter uma visão
financeira completa do período, não fragmentada.

**Why P1**: É o que efetivamente torna o "relatório financeiro" a fonte de verdade, substituindo a
função que a tela de Caixa tentava cumprir.

**Acceptance Criteria**:

1. WHEN `GET /api/reports?start_date=X&end_date=Y` é chamado THEN a resposta SHALL incluir um novo
   bloco `cash_transactions` (ou equivalente) com totais por tipo (`income`, `expense`,
   `withdrawal`, `supply`) no período
2. WHEN o cálculo de lucro do período é feito THEN o sistema SHALL manter a fórmula atual
   (`Profit = Revenue − Commissions − Expenses`, regra de negócio 3 do `CLAUDE.md`, baseada em
   `DailyServiceEntry`/`MonthlyExpense`) — decisão confirmada na fase Design (2026-07-20):
   `income`/`expense`/`withdrawal`/`supply` de `CashTransaction` são informativos, NÃO entram no
   cálculo de lucro
3. WHEN não há transações no período THEN o bloco SHALL retornar zeros, não erro/omissão

**Independent Test**: Criar uma `CashTransaction` do tipo `supply` de R$100 e outra `expense` de
R$50 dentro do intervalo de um `GET /api/reports`, verificar que os totais aparecem corretamente no
payload.

---

### P1: Aba "Transações" em `/relatorios` substitui "Caixa" ⭐ MVP

**User Story**: Como atendente, quero, dentro da página de Relatórios que já uso, uma aba onde vejo
o relatório do período e posso lançar entrada/saída/sangria/suprimento por modal, sem navegar entre
páginas separadas por tipo nem ver nenhuma referência a "abrir/fechar caixa".

**Why P1**: É a superfície visível da mudança — sem isso, o usuário ainda vê a UI antiga de caixa.

**Acceptance Criteria**:

1. WHEN o utilizador acessa `/relatorios` e seleciona a aba "Transações" THEN o sistema SHALL
   exibir os totais por tipo do período atual (reaproveitando `/api/reports`)
2. WHEN o utilizador clica em "Sangria"/"Suprimento"/"Entrada"/"Saída" THEN o sistema SHALL abrir
   um modal de lançamento rápido na própria página, sem navegação
3. WHEN o utilizador acessa `/caixa` ou `/caixa/transacoes/{type}` (rotas antigas) THEN o sistema
   SHALL retornar 404 (rotas removidas)
4. WHEN o utilizador finaliza um agendamento como "Pago" (`FinalizeAndChargeModal`) THEN a UI SHALL
   NÃO exibir nenhum bloqueio ou aviso relacionado a "caixa fechado"
5. WHEN o utilizador navega pelo menu lateral THEN o item "Caixa" (com submenu Visão Geral/
   Entradas/Saídas/Sangrias/Suprimentos) SHALL ser removido; "Relatórios" continua existindo e
   agora também cobre transações

**Independent Test**: Após deploy, `/caixa` responde 404; `/relatorios` carrega o relatório e a aba
"Transações" com todos os 4 modais de lançamento funcionando, sem nenhuma referência a estado de
caixa na tela.

---

### P2: Remoção completa de infraestrutura de caixa

**User Story**: Como developer, quero que toda a superfície de código do módulo de Caixa seja
removida (models, controllers, policies, eventos, e-mails, migrations, testes), para que não
sobre dead code nem um segundo caminho de verdade.

**Why P2**: Sem isso, ficam resíduos confusos — mas o sistema já funciona corretamente com P1
implementado; esta é a task de limpeza.

**Acceptance Criteria**:

1. WHEN se executa `php artisan migrate:fresh` THEN a tabela `cash_registers` SHALL NÃO existir, e
   `cash_transactions`/`daily_service_entries` SHALL NÃO ter coluna `cash_register_id`
2. WHEN se acessa `GET /api/cash-registers*` (qualquer rota antiga) THEN SHALL retornar 404
3. WHEN um `CashTransaction` é criado/editado/excluído THEN nenhum evento
   `CashRegisterOpened`/`CashRegisterClosed` SHALL disparar (porque não existem mais)
4. WHEN se busca por `CashRegister` no código (`grep -r "CashRegister" app/ resources/js/`) THEN
   SHALL retornar vazio, exceto histórico em migrations antigas (padrão já estabelecido no
   refactor de Pacotes)

**Independent Test**: `grep -rE "CashRegister|cash_register_id|useCashRegisterStatus" app/
resources/js/ --include="*.php" --include="*.vue" --include="*.ts" | grep -v migrations` retorna
vazio.

---

## Edge Cases

- `CashTransaction` sem `created_by` (ator não identificável) → não deveria acontecer
  (`auth()->user()` sempre presente em rotas autenticadas), mas se ocorrer, `created_by` fica
  `null` (nullable), sem bloquear a criação.
- Relatório com intervalo de datas muito grande (ex.: todo o histórico) → mesma paginação/limites
  que já existem hoje em `/api/reports` (sem mudança de comportamento aqui).
- Organizações com `CashRegister`/`CashTransaction`/`daily_service_entries.cash_register_id`
  históricos em produção → dados de `cash_registers` são perdidos (destrutivo, decisão do
  usuário); `cash_transactions` existentes precisam de uma migration que remova a coluna
  `cash_register_id` sem apagar as linhas (elas continuam válidas como transações soltas).
- Usuário com bookmark/link direto para `/caixa` → 404 (comportamento padrão de rota removida,
  mesmo precedente do refactor de Pacotes).

---

## Requirement Traceability

| Requirement ID | Story | Fase | Status |
| --- | --- | --- | --- |
| FIN-01 | Lançar sem caixa aberto | Tasks | Pending |
| FIN-02 | Relatório inclui transações | Tasks | Pending |
| FIN-03 | Aba Transações em /relatorios | Tasks | Pending |
| FIN-04 | Remoção de infraestrutura | Tasks | Pending |

**Coverage:** 4 total, 0 mapeados para tasks ainda, 4 não mapeados ⚠️ (aguardando fase Design/Tasks)

---

## Success Criteria

- [ ] `composer run test` 100% verde (após remoção dos testes de `CashRegister*` e adição dos
      novos cobrindo os 4 tipos de transação sem gate)
- [ ] `php artisan migrate:fresh` não recria `cash_registers`; `cash_transactions` e
      `daily_service_entries` não têm `cash_register_id`
- [ ] `grep -rE "CashRegister|cash_register_id" app/ resources/js/` (fora de migrations
      históricas) retorna vazio
- [ ] `/api/reports` inclui totais de `CashTransaction` por tipo no período
- [ ] `npm run check:imports` e `npm run build` passam
- [ ] Smoke test manual: criar sangria/suprimento/entrada/saída direto na aba "Transações" de
      `/relatorios` sem nenhuma referência a "caixa aberto/fechado"; finalizar um agendamento como
      Pago sem bloqueio
