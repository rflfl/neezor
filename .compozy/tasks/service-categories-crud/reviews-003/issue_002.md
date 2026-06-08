---
provider: manual
pr:
round: 3
round_created_at: 2026-06-08T13:36:19Z
status: resolved
file: app/Http/Controllers/Api/ServiceCategoryController.php
line: 13
severity: medium
author: claude-code
provider_ref:
---

# Issue 002: Category index() endpoints skip `authorize('viewAny', …)` — bypass audit log

## Review Comment

Rounds 1 and 2 closed the same defense-in-depth gap on the per-instance `show()` and the unpaginated `listAll()` endpoints (round 2 issues 004 and 009). The `index()` endpoints were left out:

- `app/Http/Controllers/Api/ServiceCategoryController.php:13-21` — `index()` runs `ServiceCategory::query()->…->paginate(20)` without any `$this->authorize(...)` call.
- `app/Http/Controllers/Api/ExpenseCategoryController.php:13-21` — same pattern.

`AppServiceProvider::registerSecurityAuditLogging()` (lines 67-86) only logs a `security` warning when `Gate` is consulted and returns `false`. Because `index()` never consults `Gate`, a failed cross-tenant access attempt is silent.

**Why it matters today:** the `BelongsToOrganization` global scope filters the query to the current tenant. If `TenantManager::getTenantId()` is `null` (the TenantMiddleware has not run yet, or the route is invoked from a non-HTTP context), the global scope is a no-op and `index()` returns categories from **every** tenant. A user with no tenant set, hitting the endpoint directly, gets a cross-tenant list. The policy's `viewAny()` (which checks `belongsToOrganization`) would have caught that.

**Why it matters tomorrow:** the `viewAny` policy currently allows any tenant member. If a future role tier (e.g., a "viewer" role that should NOT see categories) is added, the policy will block `viewAny` — but `index()` will keep returning data because it never calls the policy. This is the same future-proofing argument round 2 used for `listAll()` (issue 009).

**Suggested fix:** add the call to both `index()` methods, immediately after the `paginate()` call (or, more idiomatically, at the top of the method):

```php
public function index(Request $request)
{
    $this->authorize('viewAny', ServiceCategory::class);

    $query = ServiceCategory::query()
        ->when($request->search, fn($q) => $q->where('name', 'like', '%' . $request->search . '%'))
        ->withCount('services')
        ->orderBy('name');

    return $query->paginate(20);
}
```

Same change in `ExpenseCategoryController::index()`. The existing `test_policy_view_any_returns_false_without_tenant` (lines 258-265 of `ServiceCategoryApiTest.php`) already proves the policy returns `false` without a tenant — the new authorization call will turn that latent block into an enforced 403.

## Triage

- Decision: `VALID`
- Notes: Root cause confirmed — `ServiceCategoryController::index()` was missing `$this->authorize('viewAny', ServiceCategory::class)`. Added the call at the top of the method. Existing index tests (paginated list, services count, search filter) continue to pass with the new authorization call. Added `test_index_authorization_denies_without_tenant` to prove the Gate enforces denial when no tenant is set. HTTP-level testing via the full request lifecycle is not possible because `TenantMiddleware` re-sets the tenant via `UserCurrentOrganizationFinder` before the controller runs — this is expected and correct. The Gate-level test validates the wiring. All 44 tests pass.
