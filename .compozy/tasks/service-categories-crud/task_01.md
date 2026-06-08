---
status: completed
title: "Database migrations: categories + pivots"
type: backend
complexity: low
dependencies: []
---

# Task 01: Database migrations: categories + pivots

## Overview
Create the four database tables required for managed service and expense categories: `service_categories`, `expense_categories`, and the two many-to-many pivot tables `service_category_service` and `expense_category_monthly_expense`. This is the foundational schema on which every other task depends. No business logic — just schema, indexes, and foreign keys.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create four migrations in `database/migrations/` with the standard `YYYY_MM_DD_HHMMSS_*` filename pattern
- MUST use `foreignId('organization_id')->constrained()->cascadeOnDelete()` on every category table
- MUST use `unique(['organization_id', 'name'])` on both category tables
- MUST use `softDeletes()` on both category tables
- MUST NOT add `softDeletes()` to the pivot tables (per ADR-003)
- MUST use `cascadeOnDelete()` on both foreign keys of every pivot table
- MUST add `unique([category_fk, parent_fk])` to both pivot tables
- MUST add an `index()` on the parent FK (service_id, monthly_expense_id) of each pivot for reverse lookups
- SHOULD batch all four `Schema::create` calls in a single migration file ending in `_tables.php` (plural), matching the `2026_05_28_000001_create_service_package_tables.php` precedent
- MUST NOT modify or drop the existing `services.category` and `monthly_expenses.category` columns (kept nullable per ADR)
</requirements>

## Subtasks
- [ ] 01.1 Generate a new timestamped migration file with `_create_category_tables` suffix
- [ ] 01.2 Add `Schema::create('service_categories', ...)` with `id`, `organization_id` (constrained, cascadeOnDelete), `name` (string 255), `timestamps`, `softDeletes`, `unique(['organization_id','name'])`, `index('organization_id')`
- [ ] 01.3 Add `Schema::create('expense_categories', ...)` with the same shape as 01.2
- [ ] 01.4 Add `Schema::create('service_category_service', ...)` pivot with `id`, `service_category_id` (constrained, cascadeOnDelete), `service_id` (constrained, cascadeOnDelete), `timestamps`, `unique([...])`, `index('service_id')`
- [ ] 01.5 Add `Schema::create('expense_category_monthly_expense', ...)` pivot with the same shape as 01.4
- [ ] 01.6 Implement `down()` that drops the four tables in reverse order
- [ ] 01.7 Run `php artisan migrate` against the local SQLite database to confirm schema applies cleanly
- [ ] 01.8 Run `php artisan migrate:rollback` to confirm `down()` works
- [ ] 01.9 Add a `tests/Feature/Api/CategoryMigrationTest.php` smoke test (minimal — full coverage lives in task_16) that asserts all four tables exist and the expected columns/indexes are present

## Implementation Details
See TechSpec "Data Models" section for the exact column and index list. The pivot hard-cascade behavior is decided in [ADR-003](../adrs/adr-003.md).

### Relevant Files
- `database/migrations/2026_05_28_000001_create_service_package_tables.php` — multi-table precedent with `_tables` filename and per-table indexes
- `database/migrations/2026_04_24_023815a_create_organization_user_table.php` — the only existing many-to-many pivot migration; reference for FK style and `unique` pattern

### Dependent Files
- `app/Models/Service.php` — receives a `categories()` relation in a later task
- `app/Models/MonthlyExpense.php` — receives a `categories()` relation in a later task
- `tests/TestCase.php` — multi-tenant test setup; no change required but downstream tests depend on these tables

### Related ADRs
- [ADR-001: Dedicated Category CRUDs](../adrs/adr-001.md) — Source for the schema shape and pivot table naming
- [ADR-003: Pivot Tables Without SoftDeletes + Hard-Delete Cascade](../adrs/adr-003.md) — Justifies the absence of `softDeletes()` on pivot tables and the `cascadeOnDelete` FK behavior

## Deliverables
- One new migration file in `database/migrations/` that creates all four tables
- `php artisan migrate` runs cleanly
- `php artisan migrate:rollback` removes the tables cleanly
- Schema test asserts column presence and unique/index existence (smoke)

## Tests
- Unit tests:
  - [ ] N/A — pure schema task; no business logic to unit-test
- Integration tests:
  - [ ] Smoke test in `tests/Feature/Api/CategoryMigrationTest.php` (initial version) — asserts `Schema::hasTable(...)` and `Schema::hasColumn(...)` for the four tables
  - [ ] Run `php artisan test --filter=CategoryMigrationTest` → 100% passing
- Test coverage target: >=80% (PHPUnit, where applicable)
- All tests must pass

## Success Criteria
- All four tables exist after `php artisan migrate`
- `migrate:rollback` cleanly reverses
- Foreign key constraints are present and correct
- Indexes (unique, composite, plain) are present per the spec
- Smoke test passes
