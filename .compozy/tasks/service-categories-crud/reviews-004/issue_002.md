---
provider: manual
pr:
round: 4
round_created_at: 2026-06-08T14:07:50Z
status: resolved
file: resources/js/Pages/Reports.vue
line: 312
severity: critical
author: claude-code
provider_ref:
---

# Issue 002: Category filter UI missing from Reports.vue (Despesas tab)

## Review Comment

Commit `911cccfc` (`fix(services): add category filter UI with MultiSelect to Services page`) added a category filter to `resources/js/Pages/Services.vue` (lines 142-152):

```vue
<div class="flex flex-col sm:flex-row items-start sm:items-center gap-3">
  <label id="services-filter-label" class="text-sm font-medium text-text whitespace-nowrap">Filtrar por categoria:</label>
  <MultiSelect
    v-model="categoryFilterIds"
    :options="serviceCategoryOptions"
    placeholder="Todas as categorias"
    aria-labelledby="services-filter-label"
    class="w-full sm:w-72"
  />
</div>
```

…but the matching change was NOT applied to `resources/js/Pages/Reports.vue` for the Despesas tab.

The PRD `_prd.md` §"Core Features" #5 mandates:

> **Category Filtering** — The services **and monthly expenses list pages** gain a category filter (multi-select) derived from the managed models.

User story #8 from the PRD:

> As a user, I want to filter expenses by category on the expenses page to quickly find the right transactions.

Currently, the Despesas tab (lines 312-372) has no filter UI. The backend already supports `?category_ids[]=` on `GET /api/monthly-expenses` (`MonthlyExpenseController::index()` lines 24-28), so this is purely a missing consumer. The Vue page already fetches the expense category options (line 29) but never wires them to a filter.

The `expenseCategoryOptions` ref (line 29), the `fetchExpenseCategoryOptions` function (line 62), and the backend filter endpoint are all in place — only the filter UI and the `watch()`/fetch wiring are missing.

**Suggested fix:** mirror the Services.vue pattern in Reports.vue. Add the filter UI in the Despesas tab header (around line 313) and a watcher in the script:

```ts
// In <script setup>
const expenseCategoryFilterIds = ref<number[]>([]);

watch(expenseCategoryFilterIds, () => {
  fetchExpenses();
});

async function fetchExpenses() {
  try {
    const params = new URLSearchParams();
    params.set('start_date', startDate.value);
    params.set('end_date', endDate.value);
    if (expenseCategoryFilterIds.value.length) {
      params.set('category_ids', expenseCategoryFilterIds.value.join(','));
    }
    const data = await api.get(`/monthly-expenses?${params.toString()}`);
    expenses.value = data.data || [];
  } catch (e) {
    console.error('Erro ao carregar despesas:', e);
  }
}
```

```vue
<!-- In the Despesas tab header (around line 313) -->
<div class="flex flex-col sm:flex-row items-start sm:items-center gap-3 mb-4">
  <label id="expenses-filter-label" class="text-sm font-medium text-muted whitespace-nowrap">Filtrar por categoria:</label>
  <MultiSelect
    v-model="expenseCategoryFilterIds"
    :options="expenseCategoryOptions"
    placeholder="Todas as categorias"
    aria-labelledby="expenses-filter-label"
    class="w-full sm:w-72"
  />
</div>
```

This closes the gap left open by the round 3 issue 001 partial fix. The existing `test_filter_by_category_ids` in `MonthlyExpenseTest` (line 326) already proves the backend works — only the consumer is missing.

## Triage

- Decision: `VALID`
- Root cause: Reports.vue Despesas tab had no category filter UI. The `expenseCategoryOptions` ref, `fetchExpenseCategoryOptions` function, and backend filter (`MonthlyExpenseController::index()` supporting `?category_ids[]=`) were all in place — only the consumer UI and fetch wiring were missing.
- Fix: Added `watch` import, `expenseCategoryFilterIds` ref, watcher triggering `fetchExpenses()`, updated `fetchExpenses()` to pass `category_ids` param, and added `MultiSelect` filter UI in the Despesas tab header.
- Verification: All 554 tests pass (4 skipped, pre-existing).
