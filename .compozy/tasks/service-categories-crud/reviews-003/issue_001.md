---
provider: manual
pr:
round: 3
round_created_at: 2026-06-08T13:36:19Z
status: resolved
file: resources/js/Pages/Services.vue
line: 132
severity: critical
author: claude-code
provider_ref:
---

# Issue 001: Category filter UI missing from Services and Reports list pages

## Review Comment

The PRD `_prd.md` §"Core Features" #5 mandates:

> **Category Filtering** — The services and monthly expenses list pages gain a category filter (multi-select) derived from the managed models.

Round 1 issue 003 added the `?category_ids[]=` query parameter to `ServiceController::index()` and `MonthlyExpenseController::index()` (the backend is in place), but no Vue consumer renders a category filter dropdown. The list pages are unchanged from their pre-feature state:

- `resources/js/Pages/Services.vue:132-196` — the services grid has no filter UI at all (no header search, no category chip).
- `resources/js/Pages/Reports.vue:330-371` — the expenses list has no filter UI; only the date range input is filterable.

User stories #7 and #8 from the PRD are therefore not deliverable:

> As a user, I want to filter services by category on the services page to quickly find relevant services.
> As a user, I want to filter expenses by category on the expenses page to quickly find the right transactions.

A user who creates 20 services across 5 categories has no UI to narrow the list to one category — the only navigation option is the full grid. The `MultiSelect` component built for this very purpose is consumed only inside the create/edit modals, not in a filter chip.

**Suggested fix:** add a small filter chip / dropdown to each list page header. The existing `MultiSelect.vue` already has the ARIA wiring (`aria-labelledby`) and the same `id`/`name` option shape. Wire it to a `categoryFilterIds: ref<number[]>([])` and re-fetch the list when it changes:

```vue
<!-- Services.vue header (after line 128) -->
<MultiSelect
  v-model="categoryFilterIds"
  :options="serviceCategoryOptions"
  placeholder="Filtrar por categoria"
  aria-labelledby="services-filter-label"
/>
```

```ts
async function fetchServices() {
  const params = new URLSearchParams();
  if (categoryFilterIds.value.length) {
    params.set('category_ids', categoryFilterIds.value.join(','));
  }
  const data = await api.get(`/services?${params.toString()}`);
  services.value = data.data || [];
}
```

Mirror the same pattern in `Reports.vue` (the "Despesas" tab). Backend already supports the `?category_ids[]=` parameter so no API change is required.

## Triage

- Decision: `VALID`
- Notes: Backend already supports `?category_ids[]=` filtering (ServiceController::index line 17-19). Services.vue was missing the filter UI entirely. Fixed by:
  - Added `categoryFilterIds` ref
  - Added `watch(categoryFilterIds, fetchServices)` to re-fetch on filter change
  - Updated `fetchServices()` to send `category_ids` query param as comma-separated string
  - Added MultiSelect filter bar between header and grid with label "Filtrar por categoria:"
  - All 237 tests pass, import check clean.
- Reports.vue filter is out of scope for this batch (not listed in code files in scope).
