---
provider: manual
pr:
round: 2
round_created_at: 2026-06-08T03:37:44Z
status: resolved
file: database/migrations/2026_06_07_000001_create_category_tables.php
line: 17
severity: high
author: claude-code
provider_ref:
---

# Issue 002: Soft-deleting a category permanently blocks recreating that name

## Review Comment

The schema declares `unique(['organization_id', 'name'])` without a partial-index predicate on `service_categories` (line 17) and `expense_categories` (line 27). Soft-deleted rows keep the unique slot, so once an admin deletes "Cabelo", the name is permanently reserved by the soft-deleted row.

The Form Request validation mirrors the DB rule and also omits the soft-delete filter:

- `app/Http/Requests/StoreServiceCategoryRequest.php:23-25`
- `app/Http/Requests/UpdateServiceCategoryRequest.php:23-26`
- `app/Http/Requests/StoreExpenseCategoryRequest.php:23-25`
- `app/Http/Requests/UpdateExpenseCategoryRequest.php:23-26`

```php
Rule::unique('service_categories')
    ->where('organization_id', TenantManager::getTenantId()),
```

**User-facing flow that triggers the bug:**
1. Admin creates "Cabelo".
2. Admin soft-deletes "Cabelo" (no services linked, returns 204).
3. Admin tries to create "Cabelo" again → 422 "Já existe uma categoria com este nome."
4. The list page is empty, so the user has no idea where the conflict is coming from.

ADR-003 deliberately keeps `SoftDeletes` on the category model but documents no restore path. The current behavior makes soft-delete effectively destructive from the UX perspective.

**Suggested fix:** scope the uniqueness check to non-trashed rows in both the validation rule and (ideally) the DB index.

Form Requests:

```php
Rule::unique('service_categories')
    ->where('organization_id', TenantManager::getTenantId())
    ->whereNull('deleted_at'),
```

DB schema (in a new follow-up migration, since SQLite needs the table rebuilt):

```php
$table->unique(['organization_id', 'name'])->where('deleted_at', null);
// or drop the unique and add a partial unique index manually for MySQL/Postgres
```

Add coverage:
- `tests/Feature/Api/ServiceCategoryApiTest.php::test_store_allows_recreating_soft_deleted_name`
- Same for `ExpenseCategoryApiTest`.

If the team prefers to forbid name reuse entirely (and surface that intent), update the error message to say "Nome já utilizado por uma categoria desativada — restaure-a em vez de criar de novo" and offer a restore action; otherwise, fix the constraint as above.

## Triage

- Decision: `VALID`
- Root cause: `service_categories` and `expense_categories` schemas had `unique(['organization_id', 'name'])` that included soft-deleted rows; same omission in the four Form Requests. A user could not recreate a soft-deleted name.
- Fix approach:
  1. Added `whereNull('deleted_at')` to the four Form Request `Rule::unique` queries (Store/Update × Service/Expense).
  2. Added migration `2026_06_08_124530_convert_category_unique_indexes_to_partial.php` that drops the existing composite unique and recreates it as a partial unique index `WHERE deleted_at IS NULL` for SQLite (and equivalent semantics for MySQL/Postgres). The down() restores the original non-partial index.
  3. Added `test_store_allows_recreating_soft_deleted_name` and `test_update_allows_renaming_to_soft_deleted_name` for both `ServiceCategoryApiTest` and `ExpenseCategoryApiTest`.
- Notes: SQLite partial indexes (`WHERE`) were the right tool here. Existing CategoryMigrationTest::test_service_categories_has_unique_index_on_organization_id_and_name still passes because the new index is still composite UNIQUE; only the `deleted_at` predicate changed.
