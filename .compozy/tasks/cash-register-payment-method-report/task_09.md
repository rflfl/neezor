---
status: completed
title: 'Add "Pagamentos" tab on `Reports.vue`'
type: frontend
complexity: high
dependencies:
    - task_02
    - task_08
---

# Task 09: Add "Pagamentos" tab on `Reports.vue`

## Overview
Adds a third tab — "Pagamentos" — to the existing `Reports.vue` page, sitting next to "Resumo" and "Despesas". The tab renders a compact table (method, count, total, percentage, grand total row) and an ApexCharts donut chart sourced from the new `payment_methods` response key. Row click drills into the daily-entries listing with the date range and the chosen method pre-applied. Implements ADR-001, ADR-004, and the front-end half of ADR-006.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add a third tab in `resources/js/Pages/Reports.vue` between "Resumo" and "Despesas" (or at the end of the tab list, depending on visual order — keep the existing order otherwise)
- MUST extend the `activeTab` typed string union from `'resumo' | 'despesas'` to `'resumo' | 'despesas' | 'pagamentos'`
- MUST render the table from `report.value.payment_methods` with columns: method label, transaction count, total amount, % of total revenue, and a grand total row
- MUST render the donut chart using the global `window.ApexCharts` (already loaded in `resources/js/app.js:11`) with the same imperative pattern as `Dashboard.vue:70-120`
- MUST mount the chart only when `activeTab.value === 'pagamentos' && report.value?.payment_methods` is truthy (the tab's `<div>` may be hidden via `v-else-if`)
- MUST destroy the chart instance and remove the resize listener in `onUnmounted` / `onBeforeUnmount` to avoid leaks
- MUST handle the empty state ("Nenhum lançamento pago no período") when the date range contains no paid entries
- MUST keep the table as the source of truth — each row carries method, count, total, percentage, and is fully readable without the chart
- MUST keep the existing date-range filter (no new filter controls in v1)
- MUST keep the existing two tabs ("Resumo", "Despesas") unchanged in behaviour, layout, and data
- MUST use the TS mirror `PAYMENT_METHOD_LABELS` from `resources/js/lib/paymentMethod` for any label lookups on the client (defensive, even though the server already sends the label per row)
- MUST NOT add a Vue test runner (project has none; verification is via `npm run check:imports` and manual smoke)
- MUST pass `npm run check:imports` and `composer run test` (the back-end response contract is covered by task 08's tests)
- The drill-down link (row click) is part of this task's UI work but the target wiring is in task 10; the link MUST be present even if the target is not yet implemented
</requirements>

## Subtasks
- [ ] 9.1 Add a third tab button in `Reports.vue` (around L185–208) with the label "Pagamentos" and an appropriate icon (e.g., `PhCreditCard` or similar Phosphor icon)
- [ ] 9.2 Extend the `activeTab` typed union (L16) to include `'pagamentos'`
- [ ] 9.3 Add a `<section v-else-if="activeTab === 'pagamentos' && report">` panel (after the Despesas block) with the table, the donut placeholder, and the empty state
- [ ] 9.4 Add `import { PAYMENT_METHOD_LABELS } from '@/lib/paymentMethod';` and use it for any client-side label lookups
- [ ] 9.5 Add `const paymentsChart = shallowRef<any>(null);` and a `watch([activeTab, () => report.value?.payment_methods], ...)` that mounts the chart when the tab is active and data is present
- [ ] 9.6 Add `onBeforeUnmount(() => { if (paymentsChart.value) { paymentsChart.value.destroy(); paymentsChart.value = null; window.removeEventListener('resize', ...); } });`
- [ ] 9.7 Add a row click handler that builds a URL to the daily-entries page with `?payment_method=…&start_date=…&end_date=…` and uses `Inertia` / `router.visit` to navigate
- [ ] 9.8 Run `npm run check:imports` and `composer run test` to confirm no regressions

## Implementation Details
See TechSpec "Component Overview" and ADR-001 / ADR-004. The donut tooltip should show the method name, the absolute total, and the percentage (e.g., `Cartão de Crédito — R$ 1.450,00 — 38%`). The chart is fully encapsulated in `Reports.vue`; no new file in `components/`. The drill-down target (task 10) may not exist yet when this task lands; the row click MUST be present and route correctly, but the target page may render the unfiltered list until task 10 ships. Coordinate the two deploys.

### Relevant Files
- `resources/js/Pages/Reports.vue` — modify; add tab, panel, table, donut lifecycle, drill-down handler
- `resources/js/lib/paymentMethod.ts` — imported (created in task 02; provides `PAYMENT_METHOD_LABELS`)
- `resources/js/Pages/Dashboard.vue:70-120` — reference for the ApexCharts imperative pattern

### Dependent Files
- `app/Http/Controllers/Api/ReportsController.php` (task 08) — provides the `payment_methods` response key
- `resources/js/Pages/DailyEntries.vue` (task 10) — drill-down target; the click handler in this task navigates there with query params
- `resources/js/composables/useApi.ts` — `useApi()` is the existing data-fetching pattern; the new tab reuses it via the existing `fetchReport()`

### Related ADRs
- [ADR-001: Add a dedicated "Pagamentos" tab on the Reports page](../adrs/adr-001.md) — direct implementation; defines the tab, the table columns, and the drill-down behaviour
- [ADR-004: Reuse the global `apexcharts` library](../adrs/adr-004.md) — direct implementation; defines the chart lifecycle
- [ADR-006: Server-computed `payment_methods` response](../adrs/adr-006.md) — front-end consumer

## Deliverables
- `resources/js/Pages/Reports.vue` updated with the third tab, the table, the donut, and the drill-down handler
- 0 changes to the existing Resumo or Despesas tabs
- Verification: `npm run check:imports` passes **(REQUIRED)**
- Verification: `composer run test` still green (106 tests) **(REQUIRED)**
- Manual smoke check: open `/relatorios` in dev, switch to "Pagamentos", verify the donut renders and the table reconciles with the donut grand total

## Tests
- Unit tests:
  - [ ] TypeScript compile passes — `activeTab` union includes `'pagamentos'`; `PAYMENT_METHOD_LABELS` is imported correctly
  - [ ] `npm run check:imports` passes — all imports resolve (case-sensitive)
  - [ ] No `vue3-apexcharts` import added (the imperative pattern is the only ApexCharts entry point)
  - [ ] `onBeforeUnmount` calls `chart.destroy()` (visual code review; project has no front-end test runner)
- Integration tests:
  - [ ] `composer run test` — 106 back-end tests pass (the new ReportsTest from task 08 exercises the response contract this tab consumes)
- Test coverage target: >=80% (back-end integration tests cover the data contract; front-end coverage is structural)
- All tests must pass

## Success Criteria
- "Pagamentos" tab appears next to "Resumo" and "Despesas"
- Tab renders the table with 5 rows (one per payment method), a grand total row, and the donut
- Donut slices reconcile exactly with the table row totals
- Empty state renders when the date range has no paid entries
- Tab is keyboard-accessible (focus order: date filter → tabs → table → drill-down link)
- `npm run check:imports` passes
- `composer run test` passes (106 tests)
- No new npm dependency
