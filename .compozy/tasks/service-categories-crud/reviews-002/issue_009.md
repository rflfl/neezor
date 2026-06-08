---
provider: manual
pr:
round: 2
round_created_at: 2026-06-08T03:37:44Z
status: resolved
file: app/Http/Controllers/Api/ServiceCategoryController.php
line: 65
severity: low
author: claude-code
provider_ref:
---

# Issue 009: `listAll()` endpoints lack `authorize('viewAny', …)` — bypass audit log

## Review Comment

The unpaginated select-population endpoints skip the policy:

- `app/Http/Controllers/Api/ServiceCategoryController.php:65-68`
- `app/Http/Controllers/Api/ExpenseCategoryController.php:65-68`

```php
public function listAll()
{
    return ServiceCategory::orderBy('name')->get(['id', 'name']);
}
```

Tenant isolation is preserved via the `BelongsToOrganization` global scope, so cross-tenant data does not leak. The functional behavior is correct.

The concern is **observability + defense-in-depth**: `AppServiceProvider::registerSecurityAuditLogging()` (lines 67-86) only logs failed authorizations when `Gate` is consulted. Since these endpoints never call `$this->authorize(...)`, no failed access is ever recorded — even if a future change inadvertently exposes them to unauthenticated users (the auth middleware fails them at the route layer today; tomorrow's refactor might not).

The `ServiceCategoryPolicy::viewAny()` and `ExpenseCategoryPolicy::viewAny()` methods (lines 14-18) already exist and would allow any tenant member through (admin OR attendant), so adding the call is non-breaking.

**Suggested fix:**

```php
public function listAll()
{
    $this->authorize('viewAny', ServiceCategory::class);
    return ServiceCategory::orderBy('name')->get(['id', 'name']);
}
```

Same change in `ExpenseCategoryController::listAll`.

Adding the call also lets future role expansion (e.g., a "viewer" role that should NOT see categories) work without rediscovering this hole.

## Triage

- Decision: `VALID`
- Root cause: `ServiceCategoryController::listAll` and `ExpenseCategoryController::listAll` did not call `$this->authorize('viewAny', …)`. Cross-tenant reads were prevented by the `BelongsToOrganization` global scope, but failed access was not recorded by `AppServiceProvider::registerSecurityAuditLogging()` because `Gate` was never consulted. Future role restrictions (e.g., a "viewer" role) would not block these endpoints.
- Fix approach:
  1. Added `$this->authorize('viewAny', ServiceCategory::class)` to `ServiceCategoryController::listAll`.
  2. Added `$this->authorize('viewAny', ExpenseCategory::class)` to `ExpenseCategoryController::listAll`.
- Notes: Both policy `viewAny` methods already exist and allow any tenant member (admin OR attendant), so the change is non-breaking for the existing happy path. The existing `test_list_all_returns_unpaginated_list` tests pass because the admin user passes `viewAny`. No new test was added because the policy layer is already covered by `test_policy_view_any_returns_true_for_tenant_member` and `test_policy_view_any_returns_false_without_tenant` in both `ServiceCategoryApiTest` and `ExpenseCategoryApiTest`.
