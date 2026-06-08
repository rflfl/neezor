---
provider: manual
pr:
round: 2
round_created_at: 2026-06-08T03:37:44Z
status: resolved
file: app/Http/Controllers/Api/MonthlyExpenseController.php
line: 88
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: Summary join bypasses Eloquent scopes — leaks soft-deleted/cross-tenant categories

## Review Comment

`MonthlyExpenseController::summary()` (lines 88-97) and the matching block in `ReportsController::__invoke()` (lines 104-113, the `expensesByCategory` aggregation) build raw `DB::table()` joins. Because `DB::table()` bypasses Eloquent global scopes, the queries inherit no `BelongsToOrganization` or `SoftDeletingScope` behavior. Two filters are missing on `expense_categories`:

```php
$byCategory = DB::table('expense_category_monthly_expense as ecme')
    ->join('expense_categories as ec', 'ec.id', '=', 'ecme.expense_category_id')
    ->join('monthly_expenses as me', 'me.id', '=', 'ecme.monthly_expense_id')
    ->where('me.organization_id', TenantManager::getTenantId())
    ->whereNull('me.deleted_at')
    // ❌ no whereNull('ec.deleted_at')
    // ❌ no where('ec.organization_id', TenantManager::getTenantId())
    ->when($startDate && $endDate, fn ($q) => $q->whereBetween('me.expense_date', [$startDate, $endDate]))
    ->groupBy('ec.id', 'ec.name')
    ->selectRaw('ec.id as id, ec.name as category, SUM(me.amount) as total')
    ->orderByDesc('total')
    ->get();
```

**Impact:**

1. **Soft-deleted category leak.** If an admin soft-deletes "Aluguel" while expenses are still linked (possible via tinker or a future merge tool — the controller blocks it via the public API), the summary still returns "Aluguel" in `by_category`, exposing a category that should be hidden.
2. **Tenant-isolation defense-in-depth gap.** The pivot's `FK constrained()` (migration line 42-43) plus the global scope on writes enforces same-org pivot rows in normal operation. But the summary query trusts that invariant blindly. Any future code path that bypasses validation (data import, manual SQL fix, future cross-tenant pivot for shared categories) would silently leak totals across tenants.

**Suggested fix:** add both filters explicitly. Same change in both files:

```php
->where('me.organization_id', TenantManager::getTenantId())
->where('ec.organization_id', TenantManager::getTenantId())
->whereNull('me.deleted_at')
->whereNull('ec.deleted_at')
```

Add a test in `MonthlyExpenseTest` that:
- Creates an `ExpenseCategory`, links an expense to it, soft-deletes the category.
- Asserts the category does NOT appear in `GET /api/monthly-expenses/summary/totals`.

Also add a `ReportsControllerTest` covering the same expectation for `expenses.by_category`.

## Triage

- Decision: `VALID`
- Root cause: `MonthlyExpenseController::summary()` and `ReportsController::__invoke()` used raw `DB::table()` joins that bypass Eloquent global scopes, so `BelongsToOrganization` and `SoftDeletingScope` were silently absent on `expense_categories`.
- Fix approach:
  1. Added `where('ec.organization_id', TenantManager::getTenantId())` and `whereNull('ec.deleted_at')` in both `MonthlyExpenseController::summary` and `ReportsController::__invoke` `expensesByCategory` block.
  2. Added `test_summary_excludes_soft_deleted_categories` and `test_summary_excludes_other_tenant_categories` in `MonthlyExpenseTest`.
- Notes: Existing `test_summary_by_category_uses_managed_category_name` and `test_returns_summary` still pass. The fix mirrors the scope-bypassing fix into the same place where the project already trusts Eloquent (`monthly_expenses` table gets the org/deleted_at filters); the new `expense_categories` filters close the symmetric gap.
