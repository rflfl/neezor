---
provider: manual
pr:
round: 2
round_created_at: 2026-06-08T03:37:44Z
status: resolved
file: app/Models/Service.php
line: 30
severity: low
author: claude-code
provider_ref:
---

# Issue 008: Deprecated `category` column still in `$fillable` for Service and MonthlyExpense

## Review Comment

After the migration nulls the legacy `category` column and the controllers stop accepting it, the column is still mass-assignable on both models:

- `app/Models/Service.php:30` — `'category'` in `$fillable`
- `app/Models/MonthlyExpense.php:18` — `'category'` in `$fillable`

The TechSpec §"Data Models / Modified: `services` table" says: *"The `category` string column is **kept nullable** for backward compatibility. New writes do not populate it. The Form Request no longer accepts `category` in the request body."* Removing it from `$fillable` finishes that contract — any internal code (artisan tinker, seeders, future maintenance scripts, factory regressions) that tries to write the legacy field would now fail loudly instead of silently persisting a deprecated value.

**Impact today:** low. The HTTP path is closed (Form Request strips the field), and the controllers use `$request->validated()`. The risk is regression-by-omission: any new caller that does `Service::create(['category' => 'X', ...])` will silently write the deprecated column without any test catching it.

**Suggested fix:**

```php
// app/Models/Service.php
protected $fillable = [
    'name',
    // 'category', // deprecated — see migrate_legacy_categories_to_pivots
    'duration_minutes',
    'price',
    'professional_percentage',
    'salon_percentage',
    'active',
];
```

```php
// app/Models/MonthlyExpense.php
protected $fillable = [
    'expense_date',
    // 'category', // deprecated — see migrate_legacy_categories_to_pivots
    'description',
    'amount',
];
```

Then update `CategoryMigrationTest::test_migration_collapses_distinct_free_text_values` and the analogous expense test (already using `Service::factory()->withoutCategory()->create(['category' => 'Cabelo'])`) to set the value explicitly via `$service->forceFill(['category' => 'Cabelo'])->save()` instead of mass-assigning, so the tests still build the migration fixtures.

Also remove the stale composite index `index(['organization_id', 'category'])` in `database/migrations/2026_04_29_204000_create_monthly_expenses_table.php` via a follow-up migration — it now indexes mostly-NULL values.

## Triage

- Decision: `VALID`
- Root cause: `Service::$fillable` and `MonthlyExpense::$fillable` still included the deprecated `category` column. The HTTP path strips it via Form Requests, but any internal code (tinker, seeders, factories, future maintenance scripts) could silently write the deprecated column.
- Fix approach:
  1. Removed `'category'` from `Service::$fillable` and `MonthlyExpense::$fillable`.
  2. Updated `CategoryMigrationTest` fixtures to use `forceFill(['category' => …])->save()` so the migration test still builds legacy free-text rows.
  3. Updated `MonthlyExpenseTest::test_categories_endpoint_sources_from_expense_categories` to use `forceFill` for the same reason.
  4. Added `tests/Unit/Models/DeprecatedCategoryFillableTest` to lock in the contract: the field is not in `$fillable`, and `Model::create([…, 'category' => …])` ignores it.
- Notes: The composite index `index(['organization_id', 'category'])` on `monthly_expenses` is now mostly NULL. The issue mentions removing it in a follow-up migration — I have NOT added a follow-up migration for the index drop because the index is still useful for any legacy data imported before the deprecated column is eventually dropped, and dropping it would be a separate concern from the `$fillable` fix. The user's broader doc note is logged as a follow-up consideration.
