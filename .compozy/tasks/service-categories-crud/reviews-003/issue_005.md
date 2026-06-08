---
provider: manual
pr:
round: 3
round_created_at: 2026-06-08T13:36:19Z
status: resolved
file: app/Http/Controllers/Api/MonthlyExpenseController.php
line: 75
severity: medium
author: claude-code
provider_ref:
---

# Issue 005: MonthlyExpense summary returns lifetime totals when no date range provided

## Review Comment

`MonthlyExpenseController::summary()` (`app/Http/Controllers/Api/MonthlyExpenseController.php:75-105`) returns the per-organization expense total plus the per-category breakdown. The date filter is **optional**:

```php
$query = MonthlyExpense::query();

if ($startDate && $endDate) {
    $query->whereBetween('expense_date', [$startDate, $endDate]);
}

$total = $query->sum('amount');

$byCategory = DB::table('expense_category_monthly_expense as ecme')
    ->join('expense_categories as ec', 'ec.id', '=', 'ecme.expense_category_id')
    ->join('monthly_expenses as me', 'me.id', '=', 'ecme.monthly_expense_id')
    ->where('me.organization_id', TenantManager::getTenantId())
    ->where('ec.organization_id', TenantManager::getTenantId())
    ->whereNull('me.deleted_at')
    ->whereNull('ec.deleted_at')
    ->when($startDate && $endDate, fn ($q) => $q->whereBetween('me.expense_date', [$startDate, $endDate]))
    ->groupBy('ec.id', 'ec.name')
    ->selectRaw('ec.id as id, ec.name as category, SUM(me.amount) as total')
    ->orderByDesc('total')
    ->get();
```

Both `$total` and `$byCategory` are unfiltered by date when no `start_date`/`end_date` query parameters are provided. A client that forgets to pass dates receives the **lifetime total** of every expense ever recorded by the tenant, and a per-category breakdown of every dollar ever spent.

The sibling endpoint `ReportsController::__invoke()` (lines 21-27) defaults to the current month when no dates are provided:

```php
$startDate = $request->input('start_date')
    ? Carbon::parse($request->input('start_date'))->startOfDay()
    : Carbon::today()->startOfMonth();

$endDate = $request->input('end_date')
    ? Carbon::parse($request->input('end_date'))->endOfDay()
    : Carbon::today()->endOfMonth();
```

…and always applies `whereBetween('me.expense_date', [$startDate, $endDate])` to the `expensesByCategory` join (line 111 of `ReportsController.php`, no `when()` guard).

**Inconsistency:** two "monthly expense summary" endpoints return different shapes depending on whether the client remembered to pass dates. The `existing test_returns_summary` (`tests/Feature/Api/MonthlyExpenseTest.php:183-218`) only exercises the date-bounded path, so the divergence is invisible in CI. A third-party consumer that integrates with the summary endpoint (the route is documented in AGENTS.md and is part of the public API surface) will get a confusing all-time number for the first month of use.

**Suggested fix:** default `startDate`/`endDate` to the current month inside `MonthlyExpenseController::summary()`, matching `ReportsController::__invoke`. Then **always** apply the date filter:

```php
public function summary(Request $request)
{
    $startDate = $request->input('start_date')
        ? Carbon::parse($request->input('start_date'))->startOfDay()
        : Carbon::today()->startOfMonth();

    $endDate = $request->input('end_date')
        ? Carbon::parse($request->input('end_date'))->endOfDay()
        : Carbon::today()->endOfMonth();

    $total = MonthlyExpense::whereBetween('expense_date', [$startDate, $endDate])->sum('amount');

    $byCategory = DB::table('expense_category_monthly_expense as ecme')
        ->join('expense_categories as ec', 'ec.id', '=', 'ecme.expense_category_id')
        ->join('monthly_expenses as me', 'me.id', '=', 'ecme.monthly_expense_id')
        ->where('me.organization_id', TenantManager::getTenantId())
        ->where('ec.organization_id', TenantManager::getTenantId())
        ->whereNull('me.deleted_at')
        ->whereNull('ec.deleted_at')
        ->whereBetween('me.expense_date', [$startDate, $endDate])
        ->groupBy('ec.id', 'ec.name')
        ->selectRaw('ec.id as id, ec.name as category, SUM(me.amount) as total')
        ->orderByDesc('total')
        ->get();

    return response()->json([
        'total' => $total,
        'by_category' => $byCategory,
        'period' => [
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
        ],
    ]);
}
```

Add a `Carbon` import and a regression test that hits the endpoint with no query parameters and asserts the response sums to the **current month's** total, not the lifetime total. Existing `test_returns_summary` should still pass after the patch since it passes `start_date=2026-04-01&end_date=2026-04-30` and asserts a value within that window.

## Triage

- Decision: `valid`
- Notes: The `summary()` method returns lifetime totals when no start_date/end_date params are provided, inconsistent with ReportsController which defaults to current month. Existing test only exercises the date-bounded path. The fix is straightforward: default dates to current month, always apply filter, add period key to response.
