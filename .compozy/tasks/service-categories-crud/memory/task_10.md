# Task Memory: task_10.md

## Objective Snapshot
- Created one-time data migration `2026_06_08_022000_migrate_legacy_categories_to_pivots.php`
- Implements: service category free-text collapse, 12 default expense categories per org, expense-pivot linking
- Tests added to `CategoryMigrationTest.php`

## Important Decisions
- Use `TenantManager::setCurrentTenant($org)` before `firstOrCreate` calls because `organization_id` is NOT fillable in `ServiceCategory`/`ExpenseCategory` models; the `BelongsToOrganization` trait only auto-fills it when a tenant is set
- Clear tenant after migration via `TenantManager::clearCurrentTenant()`
- Use PHP-level case-insensitive comparison (`mb_strtolower`) instead of SQL `LOWER()` because SQLite doesn't handle accented characters (e.g., `'Água'` stays uppercase)
- Use `DB::table()->insert()` with explicit exists checks instead of Eloquent `attach()` for counting newly created pivots

## Learnings
- `BelongsToOrganization` trait auto-fills `organization_id` only when `TenantManager::hasTenant()` is true AND `empty($model->organization_id)` is true
- During `php artisan migrate` CLI, no tenant is set — `TenantManager::hasTenant()` returns false
- `require` on an anonymous-class migration file returns a fresh instance each time (unlike `require_once`)

## Files / Surfaces
- Created: `database/migrations/2026_06_08_022000_migrate_legacy_categories_to_pivots.php`
- Modified: `tests/Feature/Api/CategoryMigrationTest.php` (added 6 test methods, 22 total tests)
- Read-only: `ServiceCategory`, `ExpenseCategory`, `Service`, `MonthlyExpense`, `Organization` models
- Read-only: `BelongsToOrganization` trait, `TenantManager`

## Errors / Corrections
- Initial migration used `firstOrCreate(['organization_id' => $org->id, 'name' => $name])` which failed because `organization_id` is not fillable → fixed by setting tenant before calling `firstOrCreate(['name' => $name])`
- Initial test failed because SQLite `LOWER()` doesn't handle accented characters → fixed by using PHP-level `mb_strtolower` comparison

## Ready for Next Run
- Task complete. All 22 CategoryMigrationTest tests pass (89 assertions). No existing tests broken.
