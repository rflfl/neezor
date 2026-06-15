# Task Memory: task_09.md

Keep only task-local execution context here. Do not duplicate facts that are obvious from the repository, task file, PRD documents, or git history.

## Objective Snapshot

Add "Pagamentos" tab on `Reports.vue` — third tab with table (method, count, total, %) + ApexCharts donut + drill-down row click + empty state.

## Important Decisions

- Used `window.ApexCharts` (global) per ADR-004 imperative pattern matching Dashboard.vue — no new import needed
- Used `onBeforeUnmount` cleanup (destroy chart) — no separate resize listener (ApexCharts handles resize internally)
- Donut shows only when `activeTab === 'pagamentos' && report?.payment_methods?.length` — watch handles destroy on tab switch
- Drill-down uses `router.visit('/lancamentos?...')` from `@inertiajs/vue3`
- `PAYMENT_METHOD_LABELS` imported defensively per spec even though server sends labels
- Added `paymentsGrandTotal` and `paymentsGrandCount` computed properties for grand total row
- Empty state shows `PhCreditCard` icon + "Nenhum lançamento pago no período"

## Learnings

- The donut watch uses `async` + `await nextTick()` to ensure the DOM element exists before `new ApexCharts()`
- Tab buttons use `v-else-if` chain order: loading → resumo → despesas → pagamentos
- Pagamentos panel uses `v-else-if="activeTab === 'pagamentos'"` (no `report` guard) to stay consistent with despesas pattern
- `router.visit` from `@inertiajs/vue3` is the correct programmatic navigation pattern

## Files / Surfaces

- `resources/js/Pages/Reports.vue` — modified: added imports, activeTab union, chart watch, onBeforeUnmount, goToMethodEntries, computed properties, tab button, tab panel
- `resources/js/lib/paymentMethod.ts` — imported (defensive, already created in task 02)

## Errors / Corrections

None.

## Ready for Next Run

Yes. Task 09 implementation complete.
