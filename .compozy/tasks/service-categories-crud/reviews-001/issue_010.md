---
provider: manual
pr:
round: 1
round_created_at: 2026-06-08T02:59:32Z
status: resolved
file: database/factories/ServiceFactory.php
line: 24
severity: low
author: claude-code
provider_ref:
---

# Issue 010: Factories still set the legacy `category` string field

## Review Comment

Both factories still populate the deprecated free-text `category` column that the data migration nulls out:

- `database/factories/ServiceFactory.php:24` — `'category' => fake()->randomElement(['Cabelo', 'Unhas', ...])`
- `database/factories/MonthlyExpenseFactory.php:17-20` — `'category' => fake()->randomElement(['Água', 'Luz', ...])`

The column is now nullable and ignored by the controllers (the Form Requests no longer accept it; the data migration nulls it on every row). The factory values have no observable effect on production data and create a misleading impression that the legacy column is still authoritative.

The one legitimate use is the data migration test (`CategoryMigrationTest::test_migration_collapses_distinct_free_text_values`), which uses `Service::factory()->withoutCategory()->create(['category' => 'Cabelo'])` to inject a non-null value. That call already passes `category` explicitly, so the factory's default can be removed without breaking that test.

**Suggested fix:** drop the `category` line from both factories. The tests that need a non-null value already pass it explicitly:

```php
// ServiceFactory.php
return [
    'name' => fake()->randomElement([...]),
    // category field removed
    'duration_minutes' => ...,
    ...
];
```

```php
// MonthlyExpenseFactory.php
return [
    'expense_date' => ...,
    // category field removed
    'description' => ...,
    'amount' => ...,
];
```

## Triage

- Decision: `VALID`
- Root cause: `ServiceFactory::definition()` (line 24) and `MonthlyExpenseFactory::definition()` (lines 17-20) still populate the deprecated `category` string column. Controllers ignore it, the migration nulls it out — keeping the default misleads readers into thinking the column is still authoritative.
- Fix approach:
  - Remove the `category` default from both factory `definition()` arrays.
  - Verified callers that pass `category` explicitly (e.g., `CategoryMigrationTest`, `MonthlyExpenseTest::test_returns_summary`, `MonthlyExpenseTest::test_filters_by_category`) continue to work because they pass the field on `create()` directly.
- Notes: Issue 003 also rewrites `test_filters_services_by_category` and `test_filters_by_category` to use `category_ids[]`, so those callers no longer pass legacy `category` after the combined patch.
