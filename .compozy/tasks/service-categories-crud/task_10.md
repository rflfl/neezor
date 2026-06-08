---
status: completed
title: "Data migration: collapse free-text values + create default expense categories"
type: backend
complexity: high
dependencies:
  - task_02
  - task_06
---

# Task 10: Data migration: collapse free-text values + create default expense categories

## Overview
Create a one-time data migration that (1) collapses distinct free-text `services.category` values into new `ServiceCategory` records per organization, normalizes case/whitespace, and links the original services via the pivot; (2) creates the 12 default `ExpenseCategory` records (the legacy `Rule::in([...])` list) for every existing organization; and (3) links any current `monthly_expenses.category` values to the corresponding `ExpenseCategory` via the pivot. The legacy `category` string columns are nulled (but the columns themselves remain per the deprecation strategy).

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create a new migration `database/migrations/YYYY_MM_DD_HHMMSS_migrate_legacy_categories_to_pivots.php` with both `up()` and `down()` methods
- `up()` MUST:
  - Iterate every `Organization` and find distinct `category` values on its `services` (where `category IS NOT NULL`)
  - Normalize each value with `trim()` and `mb_strtolower()` for dedup; preserve the original casing for the new `name` (use the first encountered value as the canonical name, with `ucfirst`)
  - For each distinct value, create a `ServiceCategory` per organization (idempotent — skip if a `ServiceCategory` with the same name already exists for that org)
  - Link the original services via `$service->categories()->attach($category->id)` (idempotent — skip if link exists)
  - Set the original `services.category` column to `NULL` (do NOT drop the column)
  - For every organization, create the 12 default `ExpenseCategory` records (`Água`, `Luz`, `Aluguel`, `Internet`, `Produtos`, `Materiais`, `Salário`, `Pró-labore`, `Marketing`, `Manutenção`, `Impostos`, `Outros`) — idempotent
  - For each `MonthlyExpense` with a non-null `category`, find the matching `ExpenseCategory` (case-insensitive match against the 12 defaults) and link via `$expense->categories()->attach($category->id)` — skip if no match
  - Set the original `monthly_expenses.category` column to `NULL` (do NOT drop the column)
  - Log a summary at `info` level: number of service categories created, number of pivot rows created, number of expense categories created per org
- `down()` MUST:
  - For each pivot row, set the legacy `category` column back to the category's `name` (best-effort, since the normalization is lossy)
  - Soft-delete the created `ServiceCategory` and `ExpenseCategory` records
  - Note: a true down is lossy; document this in a comment
- MUST be wrapped in a `DB::transaction` for atomicity
- MUST NOT alter the schema (no `Schema::table(...)` calls) — pure data migration

</requirements>

## Subtasks
- [x] 10.1 Create the migration file with the timestamped `YYYY_MM_DD_HHMMSS_migrate_legacy_categories_to_pivots.php` name
- [x] 10.2 Implement `up()` with the service-category collapse logic (iteration per org, normalization, attach, null-out)
- [x] 10.3 Implement `up()` with the expense-category seeding logic (12 defaults per org)
- [x] 10.4 Implement `up()` with the expense-pivot linking logic (case-insensitive match against the 12 defaults, attach, null-out)
- [x] 10.5 Wrap the entire `up()` body in `DB::transaction(...)`
- [x] 10.6 Add `Log::info()` summary lines
- [x] 10.7 Implement the (lossy) `down()` method
- [x] 10.8 Add the test in `tests/Feature/Api/CategoryMigrationTest.php` for the service-category collapse (final coverage in task_16): seed `services` with `'Cabelo'`, `'cabelo'`, `' Cabelo '`; assert one `ServiceCategory` is created and three pivot rows exist
- [x] 10.9 Add the test for the default expense-category seeding: assert all 12 `ExpenseCategory` records exist for a fresh org
- [x] 10.10 Add the test for the expense-pivot linking: seed an expense with `category = 'Água'`; assert the pivot is linked and the original column is nulled
- [x] 10.11 Add the idempotency test: run the migration logic twice and assert no duplicate categories or pivot rows
- [x] 10.12 Run `php artisan migrate` against a fresh SQLite database to confirm the migration runs cleanly

## Implementation Details
See TechSpec "Data Migration" + "Development Sequencing" → step 19 + "Impact Analysis" rows for `services` and `monthly_expenses` tables. The normalization strategy (`trim()` + `mb_strtolower()`) is documented in TechSpec "Known Risks" → "Migration duplicate detection false positives".

### Relevant Files
- `app/Models/Organization.php` — iterate over every org
- `app/Models/ServiceCategory.php` (task_02) — create records; `firstOrCreate` for idempotency
- `app/Models/ExpenseCategory.php` (task_02) — same
- `app/Models/Service.php` (task_06) — `categories()->attach()` for the pivot link
- `app/Models/MonthlyExpense.php` (task_06) — same
- `database/seeders/DatabaseSeeder.php` (task_09) — uses the same 12 default names for new orgs; the migration's default list MUST match the seeder's list to keep dev/prod parity

### Dependent Files
- `tests/Feature/Api/CategoryMigrationTest.php` (initial version in task_01; full coverage in task_16) — verifies the migration

### Related ADRs
- [ADR-001: Dedicated Category CRUDs](../adrs/adr-001.md) — Mandates the migration with duplicate collapse
- [ADR-003: Pivot Tables Without SoftDeletes + Hard-Delete Cascade](../adrs/adr-003.md) — Justifies the `attach()` (not `attach()` with `withTrashed`)

## Deliverables
- `database/migrations/YYYY_MM_DD_HHMMSS_migrate_legacy_categories_to_pivots.php`
- `tests/Feature/Api/CategoryMigrationTest.php` with the three test methods from 10.8-10.10
- Idempotency verified
- Migration runs cleanly on a fresh database

## Tests
- Unit tests:
  - [ ] N/A — migration is tested via integration
- Integration tests (initial; full coverage in task_16):
  - [ ] Collapse: distinct free-text values per org create exactly one `ServiceCategory` and link all originals
  - [ ] Defaults: 12 `ExpenseCategory` records exist per org after migration
  - [ ] Linking: a `monthly_expenses.category = 'Água'` row gets the pivot link, and the column is nulled
  - [ ] Idempotency: running the migration logic twice produces the same final state
  - [ ] Data preservation: original `services` and `monthly_expenses` rows still exist with the same IDs
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- Migration is idempotent
- Free-text duplicates collapse correctly
- Default expense categories are seeded per org
- Legacy `category` columns are nulled (not dropped)
- A summary log line is emitted
- `down()` is documented as lossy and runs without error
- No existing tests break
