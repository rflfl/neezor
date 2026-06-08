---
provider: manual
pr:
round: 3
round_created_at: 2026-06-08T13:36:19Z
status: resolved
file: database/migrations/2026_06_08_124530_convert_category_unique_indexes_to_partial.php
line: 28
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: MySQL branch of partial-index migration recreates a non-partial unique index

## Review Comment

Round 2 issue 002 added the partial unique index for SQLite/Postgres, and the follow-up migration `database/migrations/2026_06_08_124530_convert_category_unique_indexes_to_partial.php` does the right thing on those two drivers:

```php
// SQLite branch (lines 19-20) — partial ✓
DB::statement('CREATE UNIQUE INDEX service_categories_org_name_unique ON service_categories (organization_id, name) WHERE deleted_at IS NULL');

// Postgres branch (lines 36-37) — partial ✓
DB::statement('CREATE UNIQUE INDEX service_categories_organization_id_name_unique ON service_categories (organization_id, name) WHERE deleted_at IS NULL');
```

But the MySQL branch (lines 25-32) silently drops the `WHERE deleted_at IS NULL` predicate:

```php
if (DB::getDriverName() === 'mysql') {
    DB::statement('ALTER TABLE service_categories DROP INDEX service_categories_organization_id_name_unique');
    DB::statement('ALTER TABLE expense_categories DROP INDEX expense_categories_organization_id_name_unique');
    DB::statement('CREATE UNIQUE INDEX service_categories_organization_id_name_unique ON service_categories (organization_id, name)');
    DB::statement('CREATE UNIQUE INDEX expense_categories_organization_id_name_unique ON expense_categories (organization_id, name)');
    return;
}
```

The four Form Requests (`StoreServiceCategoryRequest`, `UpdateServiceCategoryRequest`, `StoreExpenseCategoryRequest`, `UpdateExpenseCategoryRequest`) all carry a `Rule::unique(...)->whereNull('deleted_at')` predicate, so the **application-level** check correctly excludes soft-deleted rows. But the **database-level** check does not. This opens a TOCTOU race window on MySQL:

1. Admin A loads the "create category" form. Soft-deleted "Cabelo" exists.
2. Admin B loads the same form and submits "Cabelo" first → Form Request passes (the `whereNull('deleted_at')` excludes the soft-deleted row).
3. Admin A submits "Cabelo" before B's transaction commits → A's `Rule::unique` returns `true` (B's row not yet visible) → controller inserts → **MySQL unique index raises PDOException → HTTP 500**.

On SQLite (test/CI) the partial index makes this impossible; on MySQL (production) it surfaces as a 500. The migration also leaks its known limitation into the round 2 triage note, which acknowledged the MySQL behavior in passing but did not raise it as a separate issue.

**Suggested fix:** for MySQL, model the uniqueness with a generated column or a different schema. Two practical options:

1. **Functional unique index on a generated column** (MySQL 8.0+):
   ```sql
   ALTER TABLE service_categories
   ADD COLUMN active_name VARCHAR(255) GENERATED ALWAYS AS (IF(deleted_at IS NULL, name, NULL)) STORED;
   CREATE UNIQUE INDEX service_categories_organization_id_active_name_unique
     ON service_categories (organization_id, active_name);
   ```
   The Form Request no longer needs `whereNull('deleted_at')` (the unique constraint already handles it), and the migration aligns across drivers.

2. **Catch the race in the controller**: wrap the `Model::create()` call in `DB::transaction` and catch `QueryException` with code 23000 (integrity constraint violation) → return 422 with the same Portuguese message the Form Request uses. Less clean than (1) but viable.

Option 1 is the durable fix. Add a test that simulates the race (or at minimum, asserts the schema has the generated column) for any deployment branch that may run on MySQL.

## Triage

- Decision: `VALID`
- Root cause: MySQL branch drops the old unique index and recreates an identical non-partial unique index (no-op). MySQL lacks `WHERE` clause support for `CREATE UNIQUE INDEX`.
- Fix: Use a MySQL generated column (`active_name` — `NULL` when soft-deleted, `name` when active) with a unique index on `(organization_id, active_name)`. MySQL allows multiple NULLs in unique indexes, achieving the same effect as a partial index.
