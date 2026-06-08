---
provider: manual
pr:
round: 1
round_created_at: 2026-06-08T02:59:32Z
status: resolved
file: resources/js/Pages/Reports.vue
line: 344
severity: critical
author: claude-code
provider_ref:
---

# Issue 001: UI renders null `category` after migration nulls legacy column

## Review Comment

The data migration in `2026_06_08_022000_migrate_legacy_categories_to_pivots.php` sets `monthly_expenses.category` and `services.category` to `NULL` after linking rows to the new `expense_categories` / `service_categories` models. The frontend still renders the legacy string column:

- `resources/js/Pages/Reports.vue:344` — `<span class="...">{{ expense.category }}</span>` displays an empty span for every expense after migration.
- `resources/js/Pages/Services.vue:142` — `<span v-if="service.category" class="text-xs text-muted">{{ service.category }}</span>` renders the legacy column (which is now null), so users lose visibility of the categorization they just performed.

**Impact:** users who paid a bill and assigned it to "Água" will see an empty category chip in the expense list and an empty category label on the service card. This breaks a primary PRD goal ("Enable reliable filtering and reporting by category").

**Suggested fix:** render the `categories` relation (which the API now returns via `$service->load('categories')` and `$expense->load('categories')`):

```vue
<!-- Reports.vue:344 -->
<span class="px-2 py-0.5 bg-secondary/50 rounded-full text-xs">
  {{ expense.categories?.map(c => c.name).join(', ') || '—' }}
</span>

<!-- Services.vue:142 -->
<div v-if="service.categories?.length" class="flex flex-wrap gap-1">
  <span v-for="c in service.categories" :key="c.id"
        class="px-2 py-0.5 bg-secondary/50 rounded-full text-xs">{{ c.name }}</span>
</div>
```

## Triage

- Decision: `VALID`
- Root cause: After migration `2026_06_08_022000_migrate_legacy_categories_to_pivots.php` nullifies `services.category` and `monthly_expenses.category`, but `Reports.vue:344` and `Services.vue:142` still render the legacy column directly. Compounding the problem, `ServiceController::index()` and `MonthlyExpenseController::index()` do not eager-load the `categories` relation, so even after switching the template to `service.categories`, the array would not be present on the list payloads.
- Fix approach:
  - Eager-load `categories` in both controllers' `index()` queries with `->with('categories:id,name')`-equivalent eager-loading (basic `with('categories')` since the model only has `id`/`name`).
  - Update `resources/js/Pages/Services.vue:142` to render `service.categories` as a wrap of small chips when the array has items.
  - Update `resources/js/Pages/Reports.vue:344` to render `expense.categories` joined by comma, falling back to `—` when empty (the legacy column shows nothing now).
- Notes: Tests already exercise list endpoints; we will add minimal assertions to verify the new `categories` payload shape is returned by `GET /api/services` and `GET /api/monthly-expenses`.
