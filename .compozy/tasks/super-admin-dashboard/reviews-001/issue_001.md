---
provider: manual
pr:
round: 1
round_created_at: 2026-06-09T13:11:47Z
status: resolved
file: app/Services/Admin/PlatformMetricsService.php
line: 162
severity: high
author: claude-code
provider_ref:
---

# Issue 001: `last_user_login` incorrectly computed from `users.created_at`

## Review Comment

In `PlatformMetricsService::computePerTenantHealth()` at line 162, the subquery:

```php
->selectSub(
    DB::table('users')
        ->join('organization_user', 'users.id', '=', 'organization_user.user_id')
        ->whereColumn('organization_user.organization_id', 'organizations.id')
        ->selectRaw('MAX(users.created_at)'),
    'last_user_login'
)
```

computes `MAX(users.created_at)` which is the registration date of the most recently *created* user for the tenant, **not** the last login timestamp. This is misnamed — the Dashboard per-tenant table will display incorrect "last login" data, potentially misleading the super-admin when investigating tenant activity.

The `users` table has no `last_login_at` column. The existing `User` model and migration set don't track logins. Two options:

1. Add a `last_login_at` timestamp to `users` (requiring a migration and a listener/hook on login events via `Fortify` or Sanctum's `authenticated`), then use that column here.
2. If the intent is to show "latest user creation" (not login), rename the field to `latest_user_created_at` in both the query and the frontend `PerTenantRow` interface.

Option 1 is recommended for correctness, but has a larger blast radius. Option 2 is a minimal fix if login tracking is deferred.

## Triage

- Decision: `VALID`
- Root cause: Subquery alias `last_user_login` maps to `MAX(users.created_at)` which is the most recent user registration date, not the last login timestamp. No `last_login_at` column exists on the `users` table.
- Fix approach: Rename field to `latest_user_created_at` in both backend (`PlatformMetricsService.php`) and frontend (`Dashboard.vue`). This is Option 2 from the review — login tracking infrastructure is out of scope for this dashboard PRD and would require a separate migration + listener feature.
- Files changed:
  - `app/Services/Admin/PlatformMetricsService.php`: Changed subquery alias from `last_user_login` to `latest_user_created_at` and response key accordingly.
  - `resources/js/Pages/Admin/Dashboard.vue`: Updated `PerTenantRow` interface, column header text ("Latest User"), sort field, and template binding.
- Verification: All 810 tests pass (4 pre-existing skipped). `PlatformMetricsServiceTest`: 11/11 pass.
