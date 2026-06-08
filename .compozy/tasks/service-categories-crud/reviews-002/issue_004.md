---
provider: manual
pr:
round: 2
round_created_at: 2026-06-08T03:37:44Z
status: resolved
file: app/Http/Controllers/Api/ServiceCategoryController.php
line: 32
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: Category `show()` methods skip `$this->authorize('view', …)` — break audit log

## Review Comment

Both new category controllers omit the per-instance authorize call on `show()`:

- `app/Http/Controllers/Api/ServiceCategoryController.php:31-34`
- `app/Http/Controllers/Api/ExpenseCategoryController.php:31-34`

```php
public function show(ServiceCategory $serviceCategory)
{
    return $serviceCategory;
}
```

Compare to every other show-style endpoint in the codebase:

- `MonthlyExpenseController::show` (line 47): `$this->authorize('view', $monthlyExpense);`
- `ServiceController::show` (line 65): `$this->authorize('view', $service);`
- `CashRegisterController::show`, `AppointmentController::show`, `DailyServiceEntryController::show`: all call `authorize('view', …)`.

**Two consequences:**

1. **`AppServiceProvider::registerSecurityAuditLogging()`** (lines 67-86) attaches a `Gate::after` hook that logs every denied authorization to the `security` channel. Skipping `authorize` means failed cross-tenant access attempts to these endpoints are NOT recorded. The audit-log infrastructure was built precisely to catch reconnaissance attempts; the new endpoints bypass it.
2. Tenant isolation is enforced indirectly via the `BelongsToOrganization` global scope (which produces a 404 on cross-tenant access). The 404 is correct behavior, but the policy's `view()` method (which has explicit `organization_id` defensiveness) never runs — meaning the defense-in-depth check at the policy layer is dead code.

**Suggested fix:** add the call in both controllers' `show()`:

```php
public function show(ServiceCategory $serviceCategory)
{
    $this->authorize('view', $serviceCategory);
    return $serviceCategory;
}
```

(Same for `ExpenseCategoryController::show`.)

While there, consider eager-loading the relevant relation for parity with `store()`/`update()` (which return `->load('categories')` on the parent entities):

```php
return $serviceCategory->loadCount('services');
```

The `loadCount` keeps the show payload consistent with `index` (which already uses `withCount('services')` per round 1 / issue 004).

## Triage

- Decision: `VALID`
- Root cause: `ServiceCategoryController::show` and `ExpenseCategoryController::show` returned the model without calling `$this->authorize('view', $category)`. Cross-tenant reads returned 404 (correct) via the global scope but never hit the policy, so the `Gate::after` audit hook never logged the attempt and the policy's defensive `organization_id` check was dead code.
- Fix approach:
  1. Added `$this->authorize('view', $serviceCategory);` to `ServiceCategoryController::show` and `$this->authorize('view', $expenseCategory);` to `ExpenseCategoryController::show`.
  2. Eager-loaded the relevant count for parity with `index()` — `loadCount('services')` and `loadCount('monthlyExpenses')`.
  3. Added tests asserting the `*_count` payload and that the attendant (who passes `view` per policy) is allowed.
- Notes: The `test_show_returns_404_for_other_org` test still passes because the global scope produces 404 before the policy runs (Laravel route model binding 404s on the scoped query). The audit log improvement is now in place for any future surface that bypasses the global scope.
