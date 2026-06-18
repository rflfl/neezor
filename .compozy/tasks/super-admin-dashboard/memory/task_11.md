# Task Memory: task_11.md

## Objective Snapshot
Completed. PlatformMetricsService, DashboardController (Inertia + API), full Admin/Dashboard.vue (KPIs + charts + table + least active), invalidate wired into TenantController 5 state-changing methods.

## Important Decisions
- Used `Organization::query()->delete()` in tests to clean up the setUp org created by TestCase (soft deletes work fine since queries exclude trashed).
- No `last_login_at` column on User model — used `users.created_at` as proxy in per-tenant health table.
- MRR computed from `subscriptions` join `plans.price_cents`, not from denormalized `organizations.plan`.
- Least active: top 10 by `MAX(daily_service_entries.created_at)`, excluding suspended.

## Learnings
- In no-tenant mode tests, `parent::setUp()` creates an org with status `active`. Must clear tenant + delete orgs before precise metric assertions.
- DailyServiceEntry has FK constraints to Customer/Professional/Service (not nullable). Testing those queries requires related models with explicit `organization_id` or skips counting in tests.

## Files / Surfaces
- `app/Services/Admin/PlatformMetricsService.php` — new file
- `app/Http/Controllers/Admin/DashboardController.php` — new file (Inertia)
- `app/Http/Controllers/Admin/Api/DashboardController.php` — new file (JSON)
- `resources/js/Pages/Admin/Dashboard.vue` — replaced placeholder
- `app/Http/Controllers/Admin/TenantController.php` — added $metrics dep + invalidate() call in 5 methods
- `routes/admin.php` — updated to point to DashboardController
- `routes/api-admin.php` — added GET /metrics route
- `tests/Unit/Services/Admin/PlatformMetricsServiceTest.php` — 11 tests
- `tests/Feature/Admin/DashboardMetricsTest.php` — 9 tests

## Errors / Corrections
- Unit tests initially failed because `parent::setUp()` creates an org with `status=active`. Fixed by deleting all orgs after clearing tenant.
- Integration test for multi-org data had the same issue — fixed with Organization::query()->delete() in setUp.

## Ready for Next Run
Clean handoff. All 20 new tests passing (11 unit + 9 integration). 0 regressions.
