# Professional Performance Dashboard Specification

## Problem Statement

`/relatorios` today shows financial totals for the salon as a whole (KPIs, top 5 serviços, top 5
profissionais por comissão) but has no per-professional breakdown a manager can use to evaluate
individual performance — faturamento gerado, comissão acumulada, volume de atendimentos, e quais
serviços cada profissional mais realiza. `ReportsController::buildSummary()` already computes a
`top_professionals` block (commission + count, top 5), but it's commission-only, not filtered by
`payment_status = 'paid'` (inconsistent with every other aggregate in the same method), and has no
per-professional service ranking or drill-down.

## Goals

- [x] Nova aba "Desempenho" em `/relatorios` mostra todos os profissionais da organização (não só
      top 5) com faturamento, comissão, nº de atendimentos e ticket médio no período filtrado
- [x] Cada profissional pode ser expandido para ver seu ranking de serviços mais realizados
      (nome do serviço, contagem, faturamento) no mesmo período
- [x] Reaproveita o filtro de período (`start_date`/`end_date`) já existente em `Reports.vue`, sem
      duplicar lógica de data

## Out of Scope

| Feature                                              | Reason                                                                 |
| ----------------------------------------------------- | ----------------------------------------------------------------------- |
| Vínculo `professionals.user_id` / login por profissional | Não existe hoje; ver decisão abaixo — permissão fica igual pro resto do relatório |
| Filtro "só vejo meus próprios dados" (attendant)      | Depende do item acima — deferred idea, não nesta versão                |
| Gráficos/série temporal por profissional               | Nice-to-have não pedido; tabela é suficiente para o MVP                |
| Exportar PDF da aba Desempenho                         | v0.5.4 cobriu só a aba Resumo; extensão fica pra depois se pedido       |
| Comparação entre períodos (mês atual vs anterior)      | Fora do escopo — período único, como o resto de `/relatorios`          |

**Decisão de permissão:** sem vínculo `Professional`↔`User` no schema atual, esta feature usa a
mesma regra de acesso do resto de `/relatorios` (qualquer usuário autenticado da organização vê
todos os profissionais). Restringir por "profissional logado" fica como ideia adiada (ver
`STATE.md`).

---

## User Stories

### P1: Ver desempenho de todos os profissionais no período ⭐ MVP

**User Story**: Como admin/attendant do salão, quero ver faturamento, comissão e nº de atendimentos
de cada profissional no período filtrado, para identificar quem está performando bem ou precisa de
atenção.

**Why P1**: É o core da feature — sem essa tabela não há dashboard.

**Acceptance Criteria**:

1. WHEN o usuário abre a aba "Desempenho" em `/relatorios` THEN o sistema SHALL listar todos os
   profissionais `active` da organização com: nome, faturamento (soma `gross_amount`), comissão
   (soma `professional_amount`), nº de atendimentos (`COUNT`), ticket médio (`faturamento / nº
   atendimentos`), calculados sobre `DailyServiceEntry` com `payment_status = 'paid'` e
   `service_date` no intervalo `[start_date, end_date]`
2. WHEN o usuário muda o filtro de período (mesmo seletor já usado nas outras abas) THEN a tabela
   de Desempenho SHALL recalcular usando o novo intervalo
3. WHEN um profissional não tem nenhum atendimento pago no período THEN o sistema SHALL exibi-lo
   na lista com valores zerados (não omitir), para não esconder profissionais inativos no período
4. WHEN a tabela é exibida THEN o sistema SHALL ordenar por faturamento decrescente por padrão

**Independent Test**: Criar 3 profissionais com `DailyServiceEntry` pagos variados no período,
abrir a aba Desempenho, conferir que os totais batem com soma manual e que a ordenação está
correta.

---

### P2: Ranking de serviços por profissional

**User Story**: Como admin, quero expandir um profissional na tabela e ver quais serviços ele mais
realizou no período, para entender sua especialização e negociar comissões/metas.

**Why P2**: Enriquece a análise mas o MVP (P1) já entrega valor sozinho.

**Acceptance Criteria**:

1. WHEN o usuário expande a linha de um profissional THEN o sistema SHALL mostrar até 5 serviços
   mais realizados por ele no período (nome do serviço, contagem, faturamento), ordenados por
   contagem decrescente
2. WHEN o profissional não tem atendimentos no período THEN a expansão SHALL mostrar um estado
   vazio ("Nenhum atendimento no período"), sem erro

**Independent Test**: Profissional com 3 serviços distintos e contagens diferentes; expandir e
conferir ordem e valores.

---

## Edge Cases

- WHEN não há profissionais ativos na organização THEN a aba SHALL mostrar um estado vazio
  ("Nenhum profissional cadastrado"), sem erro 500
- WHEN o período filtrado não tem nenhum `DailyServiceEntry` pago THEN todos os profissionais
  aparecem com métricas zeradas (consistente com AC1.3)
- WHEN `professional.active = false` THEN o profissional SHALL ser omitido da listagem (mesmo
  comportamento de `stats.total_professionals` em `buildSummary()`)

---

## Requirement Traceability

| Requirement ID | Story                       | Phase       | Status  |
| --------------- | --------------------------- | ----------- | ------- |
| PERF-01         | P1: Tabela de desempenho     | Implementing | Verified |
| PERF-02         | P1: Filtro de período reaproveitado | Implementing | Verified |
| PERF-03         | P1: Profissional sem atendimento aparece zerado | Implementing | Verified |
| PERF-04         | P1: Ordenação por faturamento | Implementing | Verified |
| PERF-05         | P2: Ranking de serviços por profissional (expand) | Implementing | Verified |

**Coverage:** 5 total, 5 mapped to inline task list (Medium scope, no separate tasks.md), 0 unmapped.

**Status:** Shipped 2026-07-20. `composer run test` (1414 passed, 8 skipped), `npm run check:imports`, `npm run build` all green. Pendente: exercitar a aba "Desempenho" visualmente num browser (sem ferramenta de browser disponível nesta sessão).

---

## Success Criteria

- [x] Aba "Desempenho" carrega em `/relatorios` sem erro para organizações com e sem profissionais
- [x] Totais por profissional batem com soma manual dos `DailyServiceEntry` pagos no período (testado)
- [x] `npm run check:imports`, `npm run build`, e `composer run test` verdes
