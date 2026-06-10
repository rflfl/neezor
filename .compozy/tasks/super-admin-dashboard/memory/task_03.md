# Task Memory: task_03.md

Keep only task-local execution context here. Do not duplicate facts that are obvious from the repository, task file, PRD documents, or git history.

## Objective Snapshot

Created plans + subscriptions migrations, models, factories, seeder, and 16 tests (4 unit + 2 unit + 10 integration). All passing. Test coverage includes: active scope, casts, relations, FK constraint, cascade delete, tenant context scoping, global Plan scope.

## Important Decisions

- `Plan` model does NOT use `BelongsToOrganization` trait (global catalog, confirmed via test)
- `Subscription` model uses `BelongsToOrganization` trait (tenant-scoped, confirmed via test)
- `PlanSeeder` uses `firstOrCreate` for idempotent re-seeding
- `PlanSeeder` registered in `DatabaseSeeder` via `$this->call([...])` pattern, NOT in `ProductionSeeder`
- `price_cents = 0` with TODO comments for all 3 launch plans
- `archived` and `inactive` factory states added for PlanFactory
- `trialing` and `canceled` factory states added for SubscriptionFactory

## Learnings

- `Organization::delete()` is a soft delete (uses `SoftDeletes` trait), so cascade test must use `forceDelete()` for DB-level `cascadeOnDelete` to fire
- `artisan migrate:fresh` cannot be run inside a test using `RefreshDatabase` (transaction conflict with VACUUM) — test replaced with `db:seed` + assertions
- `BelongsToOrganization::creating` auto-fills `organization_id` only when `TenantManager::hasTenant()` — so in tests that clear tenant context, factories must explicitly set `organization_id`

## Files / Surfaces

- `database/migrations/2026_06_08_130100_create_plans_table.php` — new
- `database/migrations/2026_06_08_130200_create_subscriptions_table.php` — new
- `app/Models/Plan.php` — new
- `app/Models/Subscription.php` — new
- `database/factories/PlanFactory.php` — new
- `database/factories/SubscriptionFactory.php` — new
- `database/seeders/PlanSeeder.php` — new
- `database/seeders/DatabaseSeeder.php` — modified (added PlanSeeder call)
- `tests/Unit/Models/PlanTest.php` — new (4 tests)
- `tests/Unit/Models/SubscriptionTest.php` — new (2 tests)
- `tests/Feature/Admin/BillingPlanIntegrationTest.php` — new (10 tests)

## Errors / Corrections

- Cascade delete test initially used `$org->delete()` (soft delete) — fixed to `$org->forceDelete()` so DB-level cascade fires
- `migrate:fresh --seed` inside `RefreshDatabase` test caused SQLite VACUUM conflict — replaced with `$this->seed(PlanSeeder::class)` + assertions

## Ready for Next Run

Task complete. All subtasks done. Dependencies for task_04 satisfied.
