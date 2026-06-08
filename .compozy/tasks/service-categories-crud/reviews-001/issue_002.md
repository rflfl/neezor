---
provider: manual
pr:
round: 1
round_created_at: 2026-06-08T02:59:32Z
status: resolved
file: app/Http/Controllers/Api/MonthlyExpenseController.php
line: 93
severity: critical
author: claude-code
provider_ref:
---

# Issue 002: Expense summary groups by legacy null `category` column

## Review Comment

`MonthlyExpenseController::summary()` groups `by_category` by the legacy `category` string column:

```php
$byCategory = MonthlyExpense::query()
    ->selectRaw('category, SUM(amount) as total')
    ->groupBy('category')
    ->orderByDesc('total')
    ->get();
```

After `2026_06_08_022000_migrate_legacy_categories_to_pivots.php` runs, every `monthly_expenses.category` row is `NULL`. The query returns a single group with `category: null` and the total of all expenses — which is the same value the `total` field already reports. The per-category breakdown (the only useful output of the endpoint) is destroyed.

This is a regression caused by the migration. The Reports page (`Reports.vue` Resumo tab) reads `report.period?.expenses` which is sourced via `ReportsController`, not this endpoint — so the immediate UI is not affected, but the public API contract is broken. Any client consuming `GET /api/monthly-expenses/summary/totals` will see degraded output.

**Suggested fix:** join through the pivot to group by the managed category name:

```php
$byCategory = DB::table('expense_category_monthly_expense as ecme')
    ->join('expense_categories as ec', 'ec.id', '=', 'ecme.expense_category_id')
    ->join('monthly_expenses as me', 'me.id', '=', 'ecme.monthly_expense_id')
    ->where('me.organization_id', TenantManager::getTenantId())
    ->when($startDate && $endDate, fn ($q) => $q->whereBetween('me.expense_date', [$startDate, $endDate]))
    ->groupBy('ec.id', 'ec.name')
    ->selectRaw('ec.id as id, ec.name as category, SUM(me.amount) as total')
    ->orderByDesc('total')
    ->get();
```

Add a test in `MonthlyExpenseTest` that asserts a `by_category` entry has the `name` of a managed `ExpenseCategory` after migration.

## Triage

- Decision: `VALID`
- Root cause: After the migration nullifies `monthly_expenses.category`, `MonthlyExpenseController::summary()` still groups the breakdown by that column. The query produces a single `{ category: null, total: <full sum> }` row, breaking the documented `by_category` contract.
- Fix approach:
  - Replace the `selectRaw('category, SUM(amount)…')->groupBy('category')` block with an aggregation over the managed pivot. Group by `expense_categories.id` / `name`, optionally filter by date range against `monthly_expenses.expense_date`, and order by total descending.
  - Use `TenantManager::getTenantId()` to scope the join explicitly (the raw query bypasses global scopes). Use Laravel's query builder to keep behavior consistent with the rest of the controller.
  - Add a test in `MonthlyExpenseTest::test_returns_summary` (or a new sibling) that creates expenses linked to managed `ExpenseCategory` records via the pivot and verifies `by_category` reflects the category `name`.
- Notes: `ReportsController::__invoke` has the same anti-pattern in its `expenses_by_category` block. That file is out of the originally-scoped issue files, but the fix here is small enough to also patch as part of the user-visible regression captured in issue 001; without it the Reports `expenses.by_category` payload remains broken even after issue 001's UI fix.
