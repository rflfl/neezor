# Reports PDF Export — Specification

**Branch**: `feature/reports-pdf-export` (de `develop`)
**Roadmap**: substitui o item "Relatórios PDF" em `v0.5.4+ — Cash flow polish`
**Status**: Implementado 2026-07-20 — `composer run test` 1406 passed (0 failed), `npm run
check:imports`/`npm run build` limpos. Endpoint `GET /api/reports/pdf` reaproveita
`ReportsController::buildSummary()` (mesma fonte de dados do `/api/reports` JSON). Smoke test
manual feito na camada backend (sem ferramenta de browser disponível nesta sessão — mesmo padrão
já usado no Cartão/B-001): chamada direta ao controller gerou um PDF válido (`%PDF-1.7`, contém
`/Catalog` e `/Page`) com os totais corretos do período. O botão "Exportar PDF" em `Reports.vue`
ainda não foi clicado visualmente num browser real.

## Decisões do usuário (Specify, 2026-07-20)

1. **Conteúdo**: apenas a aba "Resumo" de `/relatorios` — KPIs do período (faturamento, comissões,
   despesas, lucro), top 5 serviços, top 5 profissionais por comissão, stats (total de clientes/
   profissionais ativos/serviços ativos). Despesas, Pagamentos e Transações ficam fora desta
   primeira versão.
2. **Trigger**: botão "Exportar PDF" na página `/relatorios`, ao lado do filtro de data já
   existente. Respeita o `start_date`/`end_date` selecionados na tela. Clique gera e baixa o PDF
   diretamente (sem tela intermediária).
3. **Biblioteca**: `barryvdh/laravel-dompdf` — renderiza uma view Blade dedicada (HTML+CSS), não a
   página Vue. Server-side, sem dependência de Chromium/Node.

## Problem Statement

O salão não tem como levar o relatório financeiro para uma reunião com contador, sócio ou banco sem
tirar print da tela. `/relatorios` só existe como página web interativa — não há como gerar um
documento portátil e imprimível do período selecionado.

## Goals

- [ ] **G1** — Usuário consegue baixar um PDF do resumo financeiro do período selecionado em
      `/relatorios`, com um clique
- [ ] **G2** — O PDF reflete os mesmos números exibidos na aba "Resumo" da tela (mesma fonte de
      dados, `/api/reports`) — sem lógica de cálculo duplicada
- [ ] **G3** — O PDF é utilizável fora do sistema (nome de arquivo com data, layout legível impresso
      em papel A4)

## Out of Scope

| Item | Motivo |
| --- | --- |
| Exportar abas Despesas/Pagamentos/Transações | Fora do MVP — decisão do usuário; aba Resumo cobre o caso de uso principal (mostrar números para terceiros) |
| Agendamento de envio automático por e-mail | Requer feature de e-mails transacionais (Resend), que é gap conhecido separado (`v1.0.0`) |
| Customização de layout/marca pelo usuário (logo, cores) | Fora do MVP — layout fixo nesta primeira versão |
| Gráficos/donut de pagamentos no PDF | A aba Resumo não tem gráfico hoje (isso é só na aba Pagamentos, fora de escopo) |

---

## User Stories

### P1: Exportar resumo financeiro em PDF ⭐ MVP

**User Story**: Como dono do salão, quero baixar um PDF do resumo financeiro do período que estou
vendo em `/relatorios`, para poder compartilhar os números com meu contador ou sócio fora do
sistema.

**Why P1**: É o requisito central — sem isso a feature não entrega valor algum.

**Acceptance Criteria**:

1. WHEN o usuário clica em "Exportar PDF" na aba Resumo THEN o sistema SHALL gerar e iniciar o
   download de um arquivo PDF, sem navegar para outra página
2. WHEN o PDF é gerado THEN o sistema SHALL usar o mesmo `start_date`/`end_date` que está
   atualmente filtrado na tela
3. WHEN o PDF é gerado THEN o conteúdo SHALL incluir: faturamento, comissões, despesas, lucro do
   período; top 5 serviços mais realizados; top 5 profissionais por comissão; total de clientes,
   profissionais ativos e serviços ativos
4. WHEN o PDF é gerado THEN o nome do arquivo SHALL incluir o intervalo de datas (ex.:
   `relatorio-2026-07-01_2026-07-20.pdf`)
5. WHEN não há dados no período (zero faturamento, zero serviços) THEN o PDF SHALL renderizar
   normalmente mostrando zeros — sem erro

**Independent Test**: Acessar `/relatorios`, filtrar um período com dados, clicar "Exportar PDF" e
confirmar que o arquivo baixado abre e mostra os mesmos números da tela.

---

### P2: Autorização e isolamento multi-tenant do PDF

**User Story**: Como plataforma multi-tenant, preciso garantir que o PDF gerado só contenha dados da
organização do usuário autenticado.

**Why P2**: Requisito de segurança implícito em toda a plataforma (mesma regra de
`BelongsToOrganization` + Policy já aplicada em `/api/reports`) — não é um trabalho extra, é
"herdado" da rota autenticada, mas precisa ser explicitamente testado neste endpoint novo.

**Acceptance Criteria**:

1. WHEN um usuário não autenticado tenta acessar o endpoint de exportação THEN o sistema SHALL
   retornar 401/redirect para login (mesmo comportamento de `/api/reports` hoje)
2. WHEN o endpoint é chamado THEN os dados agregados SHALL vir exclusivamente da organização do
   tenant atual (reaproveita o mesmo escopo de `ReportsController`, sem query manual nova)

**Independent Test**: Chamar o endpoint sem sessão autenticada → 401/redirect. Chamar autenticado
em duas orgs diferentes → PDFs com números diferentes, cada um batendo com os dados da própria org.

---

## Edge Cases

- Período muito longo (ex.: todo o histórico, milhares de lançamentos) → PDF usa os mesmos totais
  agregados já calculados por `ReportsController` (SQL `SUM`/`COUNT`), não itera linha a linha —
  sem risco de PDF gigante ou timeout desproporcional ao endpoint JSON existente.
- `start_date`/`end_date` inválidos ou ausentes → mesmo comportamento de validação de
  `/api/reports` hoje (`DateRange::parseOrFail`, 422 com mensagem em pt-BR).
- Nomes de serviço/profissional muito longos → truncar com reticências no layout do PDF (detalhe de
  implementação, não bloqueia a spec).

---

## Requirement Traceability

| Requirement ID | Story | Fase | Status |
| --- | --- | --- | --- |
| PDF-01 | Exportar resumo em PDF | Tasks | Pending |
| PDF-02 | Trigger respeita filtro de data | Tasks | Pending |
| PDF-03 | Conteúdo do PDF (KPIs + tops + stats) | Tasks | Pending |
| PDF-04 | Nome de arquivo com intervalo de datas | Tasks | Pending |
| PDF-05 | Isolamento multi-tenant do endpoint | Tasks | Pending |

**Coverage:** 5 total, 0 mapeados para tasks ainda, 5 não mapeados ⚠️ (aguardando fase Tasks)

---

## Success Criteria

- [ ] `composer run test` 100% verde, incluindo testes novos para o endpoint de exportação
- [ ] `npm run check:imports` e `npm run build` passam
- [ ] Botão "Exportar PDF" funcional em `/relatorios`, baixando um PDF válido com os dados do
      período filtrado
- [ ] PDF gerado sem autenticação retorna 401/redirect (mesmo padrão de `/api/reports`)
