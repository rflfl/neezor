# Task Memory: task_09.md

## Objective Snapshot

Updated ServiceFactory, MonthlyExpenseFactory, and DatabaseSeeder to seed and attach categories.

## Important Decisions

- Used `afterCreating` detach pattern for `withoutCategory()` instead of property flag — Laravel's `Factory::state()` calls `newInstance()`, which clones the factory but closures bound to the original instance via `$this` remain bound to the original. Property-based check in `configure()` callback failed because the closure `$this` referred to the pre-clone instance.

## Learnings

- `Factory::newInstance()` (called by `state()`) creates a new factory instance, copying `afterCreating` callbacks but NOT custom properties. Closure `$this` stays bound to the original instance.
- Fix: register `afterCreating` in `withoutCategory()` that calls `detach()` to undo the default attach. This works because callbacks fire in registration order: `configure()` attach runs first, `withoutCategory()` detach runs second.

## Files / Surfaces

- `database/factories/ServiceFactory.php` — added `configure()` with `afterCreating`, `withoutCategory()` with `afterCreating` detach
- `database/factories/MonthlyExpenseFactory.php` — same pattern
- `database/seeders/DatabaseSeeder.php` — added `ServiceCategory::factory()->count(5)` and `ExpenseCategory::factory()->count(12)` before services; updated service loop to use `withoutCategory()` + manual attach
- `tests/Feature/Api/ServiceApiTest.php` — 3 tests updated to use `withoutCategory()`
- `tests/Feature/Api/MonthlyExpenseTest.php` — 3 tests updated to use `withoutCategory()`

## Errors / Corrections

- Initial property-based approach (`protected bool $withoutCategory`) didn't work due to `newInstance()` cloning in `state()`. Switched to detach-based approach.

## Ready for Next Run

Yes.
