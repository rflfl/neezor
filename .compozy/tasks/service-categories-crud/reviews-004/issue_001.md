---
provider: manual
pr:
round: 4
round_created_at: 2026-06-08T14:07:50Z
status: resolved
file: app/Http/Controllers/Api/ExpenseCategoryController.php
line: 13
severity: high
author: claude-code
provider_ref:
---

# Issue 001: ExpenseCategoryController::index() missing `authorize('viewAny', …)` — bypass audit log

## Review Comment

Commit `49b410bc` (`fix(review-003): add authorize('viewAny') to ServiceCategoryController::index()`) closed the audit-log gap on `ServiceCategoryController::index()` (line 15) by adding `$this->authorize('viewAny', ServiceCategory::class)`. The matching change was NOT applied to the expense-side controller:

- `app/Http/Controllers/Api/ExpenseCategoryController.php:13-21` — `index()` runs the query and returns the paginated result without any `$this->authorize(...)` call.

The other endpoints on `ExpenseCategoryController` are properly guarded:

- `store` (line 25): `$this->authorize('create', ExpenseCategory::class)`
- `show` (line 34): `$this->authorize('view', $expenseCategory)`
- `update` (line 41): `$this->authorize('update', $expenseCategory)`
- `destroy` (line 50): `$this->authorize('delete', $expenseCategory)`
- `listAll` (line 72): `$this->authorize('viewAny', ExpenseCategory::class)`

Only `index()` is missing the authorization check, which mirrors the exact pattern that was fixed for service categories.

**Why it matters:** `AppServiceProvider::registerSecurityAuditLogging()` (lines 67-86) only logs a `security` warning when `Gate` is consulted and returns `false`. Because `ExpenseCategoryController::index()` never consults `Gate`, a failed cross-tenant access attempt is silent. Additionally, if the `TenantManager` is null at request time (the TenantMiddleware has not yet run, or a future route bypass exposes the endpoint), the `BelongsToOrganization` global scope is a no-op — `index()` would return categories from every tenant with no audit trail. The `viewAny()` policy (which checks `belongsToOrganization`) would have caught both cases.

**Suggested fix:** add the call at the top of `index()`, identical to the service-side fix in commit 49b410bc:

```php
public function index(Request $request)
{
    $this->authorize('viewAny', ExpenseCategory::class);

    $query = ExpenseCategory::query()
        ->when($request->search, fn($q) => $q->where('name', 'like', '%' . $request->search . '%'))
        ->withCount('monthlyExpenses')
        ->orderBy('name');

    return $query->paginate(20);
}
```

Also mirror the test added in `ServiceCategoryApiTest::test_index_authorization_denies_without_tenant` (lines 321-328) by adding an identical test in `tests/Feature/Api/ExpenseCategoryApiTest.php` proving the Gate denies when no tenant is set. The existing `test_policy_view_any_returns_false_without_tenant` (in both files) already covers the policy unit, but the index-level test proves the wiring.

## Triage

- Decision: `VALID`
- Root cause: `ExpenseCategoryController::index()` at line 13 had no `$this->authorize('viewAny', ExpenseCategory::class)` call, while all other methods (store, show, update, destroy, listAll) were properly guarded.
- Fix: Added `$this->authorize('viewAny', ExpenseCategory::class);` at the top of `index()`. Added `test_index_authorization_denies_without_tenant` test mirroring the ServiceCategoryApiTest pattern.
- Verification: All 554 tests pass (4 skipped, pre-existing).
