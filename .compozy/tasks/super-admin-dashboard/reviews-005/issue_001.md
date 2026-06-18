---
provider: manual
pr:
round: 5
round_created_at: 2026-06-09T19:24:44Z
status: resolved
file: app/Models/Concerns/BelongsToOrganization.php
line: 21
severity: high
author: claude-code
provider_ref:
---

# Issue 001: `creating` hook leaves `organization_id` NULL in admin mode

## Review Comment

The `BelongsToOrganization` trait (`app/Models/Concerns/BelongsToOrganization.php:21-25`) auto-fills `organization_id` only when a tenant is set:

```php
static::creating(function ($model) {
    if (empty($model->organization_id) && TenantManager::hasTenant()) {
        $model->organization_id = TenantManager::getTenantId();
    }
});
```

In admin mode (`EnsureSuperAdmin` calls `TenantManager::clearCurrentTenant()`), `hasTenant()` returns `false` and the hook does nothing. The model save proceeds with `organization_id = null` and the database FK constraint fails with an opaque `SQLSTATE[23000]: Integrity constraint violation` error — no helpful message, no "you forgot to set organization_id" hint.

The TechSpec §"Known Risks" already flagged this footgun:

> Mitigation: an `AdminTestCase` base class in `tests/Feature/Admin/AdminTestCase.php` that calls `clearCurrentTenant()` and creates a super-admin user in its own `setUp()`.

…but did not address the *runtime* safety: any future admin controller that creates a `Subscription`, `Customer`, `DailyServiceEntry`, etc. without explicitly setting `organization_id` will explode in production. The current `ManualBillingProvider::startTrial()` (line 31-39) happens to set `organization_id` correctly, and `TenantController` always works with a route-bound `Organization` instance, so no current admin code path triggers the bug. But the trait is silently unsafe by default.

**Fix:** Add a defensive guard in the `creating` hook that throws a clear exception when `organization_id` is missing and no tenant is set:

```php
static::creating(function ($model) {
    if (empty($model->organization_id)) {
        if (TenantManager::hasTenant()) {
            $model->organization_id = TenantManager::getTenantId();
        } else {
            throw new \RuntimeException(
                static::class.' must be created with an explicit organization_id; '
                .'admin code paths are running in no-tenant mode and the global scope '
                .'cannot auto-fill it.'
            );
        }
    }
});
```

This converts the silent FK violation into a clear, actionable error message at the model layer.

## Triage

- Decision: `valid`
- Notes: Confirmed by reading `app/Models/Concerns/BelongsToOrganization.php:21-25`. In no-tenant admin mode (`EnsureSuperAdmin` calls `TenantManager::clearCurrentTenant()`), the `creating` hook is a no-op when `organization_id` is empty, allowing the model to attempt a save with `organization_id = null`. The DB FK constraint then fails with an opaque `SQLSTATE[23000]: Integrity constraint violation` — a footgun for future admin controllers and confusing for debugging.
- Root cause: silent skip when no tenant is set.
- Fix approach: Rewrite the `creating` hook so that an explicitly-set `organization_id` always wins (preserves all existing admin test paths that pass `organization_id` explicitly — e.g. `Subscription::factory()->create(['organization_id' => $org->id])` in `BillingPlanIntegrationTest`), falls back to the current tenant when present, and throws a clear `RuntimeException` with the model class name and remediation hint when neither is available. The `SubscriptionFactory` defaulting to `Organization::factory()` continues to work; the only code paths that break are the ones that *should* have been setting `organization_id` anyway.
- No tests will be broken: every model factory that previously worked in admin mode either (a) sets `organization_id` explicitly, (b) the `SubscriptionFactory` defaults to `Organization::factory()` (which provides the FK), or (c) the test explicitly sets the tenant before creating the model.
- A new test (`test_creating_throws_when_organization_id_missing_and_no_tenant`) is added to `tests/Unit/BelongsToOrganizationTest.php` (new file) to lock the new safety net.

## Resolution

- Implemented the defensive `creating` hook exactly as proposed: explicit `organization_id` always wins; current tenant fills when `organization_id` is empty and a tenant is set; otherwise throw a `RuntimeException` naming the model class and pointing to the admin no-tenant root cause.
- File: `app/Models/Concerns/BelongsToOrganization.php`.
- Tests: created `tests/Unit/Models/Concerns/BelongsToOrganizationTest.php` with 4 cases: (a) throws with no tenant and no `organization_id`; (b) explicit `organization_id` works without a tenant; (c) tenant fills `organization_id` when omitted; (d) explicit `organization_id` overrides tenant.
