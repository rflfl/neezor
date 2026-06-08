---
provider: manual
pr:
round: 2
round_created_at: 2026-06-08T03:37:44Z
status: resolved
file: routes/api.php
line: 62
severity: medium
author: claude-code
provider_ref:
---

# Issue 005: Specific monthly-expenses routes registered AFTER `apiResource` — breaks documented convention

## Review Comment

`routes/api.php` ships an explicit convention as a code comment, applied consistently in three places:

- Line 30: `// Rotas específicas DEVEM vir antes dos apiResource para evitar conflito`
- Line 43-45: `/service-categories/list/all` → BEFORE `apiResource('service-categories')` ✓
- Line 56-58: `/expense-categories/list/all` → BEFORE `apiResource('expense-categories')` ✓

But the `monthly-expenses` block (lines 60-63) violates the convention:

```php
// Monthly Expenses
Route::apiResource('monthly-expenses', MonthlyExpenseController::class);
Route::get('/monthly-expenses/categories/list', [MonthlyExpenseController::class, 'categories']);
Route::get('/monthly-expenses/summary/totals', [MonthlyExpenseController::class, 'summary']);
```

It currently works "by accident": the `apiResource` show route is `/monthly-expenses/{monthlyExpense}` (2 segments), while the specific routes are `/monthly-expenses/categories/list` and `/monthly-expenses/summary/totals` (3 segments), and Laravel's router matches by full path, so there's no shadowing today.

**Risk:** any future 2-segment route like `Route::get('/monthly-expenses/export', …)` will be silently shadowed by the show route (`{monthlyExpense}` will match `export` and try to look it up as an ID, returning 404 or 500 depending on the binding). The bug will not surface in dev until someone tries that path.

**Suggested fix:** move the two specific routes above the `apiResource` to match the convention used for service-categories, expense-categories, and services:

```php
// Monthly Expenses
Route::get('/monthly-expenses/categories/list', [MonthlyExpenseController::class, 'categories']);
Route::get('/monthly-expenses/summary/totals', [MonthlyExpenseController::class, 'summary']);
Route::apiResource('monthly-expenses', MonthlyExpenseController::class);
```

No tests need to change because the route paths stay identical; this is a purely defensive re-ordering.

## Triage

- Decision: `VALID`
- Root cause: `routes/api.php` documented a convention (`// Rotas específicas DEVEM vir antes dos apiResource para evitar conflito`) and followed it for service-categories, expense-categories, and services. The `monthly-expenses` block (lines 60-63) violated that convention.
- Fix approach: Moved the two specific routes (`/monthly-expenses/categories/list` and `/monthly-expenses/summary/totals`) above the `apiResource('monthly-expenses', ...)` declaration. The `/monthly-expenses/{monthlyExpense}` show route now sits below them so any future 2-segment sibling route (`export`, `archive`, etc.) cannot be silently shadowed by it.
- Notes: No test changes needed; the route paths are identical and `MonthlyExpenseTest` (which hits `summary/totals` and `categories/list` paths) still passes.
