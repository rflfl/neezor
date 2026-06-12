---
status: completed
title: Migration add original_appointment_price to daily_service_entries
type: backend
complexity: low
dependencies: []
---

# Task 01: Migration add original_appointment_price to daily_service_entries

## Overview

Adds a nullable `original_appointment_price` column to the `daily_service_entries` table. This column stores a snapshot of `appointments.service_price` at the moment a `DailyServiceEntry` is created from a completed appointment, enabling audit of price divergence between contracted and actually launched values. Per ADR-006, this snapshot is intentional and survives even if the `Appointment.service_price` is edited later.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create a new migration file under `database/migrations/` with timestamp later than the latest existing migration (latest is `2026_06_08_124530`)
- MUST add a column named `original_appointment_price` of type `decimal(10, 2)` to the `daily_service_entries` table
- MUST mark the column as `nullable` (no `default`, no `NOT NULL`)
- MUST position the column after `gross_amount` (logical grouping in schema dumps)
- MUST NOT add a backfill step (existing rows legitimately stay `null`)
- MUST use `Schema::table()` (not `Schema::create()`); the table already exists
- MUST be reversible with `Schema::table()` + `dropColumn('original_appointment_price')` in the `down()` method
- Migration filename MUST follow the existing convention: `YYYY_MM_DD_HHMMSS_add_original_appointment_price_to_daily_service_entries_table.php`
</requirements>

## Subtasks

- 1.1 Create migration file with timestamp after `2026_06_08_124530`
- 1.2 Implement `up()` adding the nullable `decimal(10,2)` column after `gross_amount`
- 1.3 Implement `down()` that drops the column (reversible)
- 1.4 Verify migration runs cleanly on SQLite (test env) and MySQL (prod)
- 1.5 Verify existing `DailyServiceEntryFactory` still produces valid rows (column is nullable, no breakage)

## Implementation Details

See TechSpec "Data Models > `daily_service_entries` (new column)" section for the exact migration pattern. The existing `add_*_to_*_table.php` convention is not present in the project (no prior add-column migrations), so follow the standard Laravel 13 naming pattern: `<timestamp>_<verb>_<column>_to_<table>_table.php`.

### Relevant Files

- `database/migrations/2026_06_08_124530_convert_category_unique_indexes_to_partial.php` — latest migration in the project; new migration must have a later timestamp
- `database/migrations/2026_04_24_023822_create_daily_service_entries_table.php` — defines the table this task modifies; reference for column types and ordering

### Dependent Files

- `app/Models/DailyServiceEntry.php` — must be updated in task_02 to whitelist the new column in `$fillable`
- `database/factories/DailyServiceEntryFactory.php` — must be updated in task_03 to include the new field in `definition()`

### Related ADRs

- [ADR-006: Coluna `original_appointment_price` para auditoria de divergência](adrs/adr-006.md) — Establishes the rationale for the snapshot column and the contract (nullable, no backfill)

## Deliverables

- 1 new migration file under `database/migrations/`
- Migration runs without errors on SQLite (test/dev) and MySQL (production)
- Existing test suite (`php artisan test`) still passes (no regression on existing `DailyServiceEntry` rows or factory)
- Smoke check: `php artisan migrate:fresh` succeeds; `php artisan migrate:rollback --step=1` reverses cleanly

## Tests

- Unit tests:
  - [x] Verify migration adds the column: `assertHasColumn('daily_service_entries', 'original_appointment_price')`
  - [x] Verify column is nullable: `assertColumnType('daily_service_entries', 'original_appointment_price', 'decimal', ['precision' => 10, 'scale' => 2, 'nullable' => true])`
  - [x] Verify `down()` drops the column cleanly
  - [x] Verify existing tests in `tests/Feature/Api/DailyEntryApiTest.php` still pass (regression: column is nullable, no impact on existing fixture data)
- Integration tests:
  - [x] `php artisan migrate:fresh` followed by full test suite passes
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- Migration runs cleanly on a fresh database
- Migration rolls back cleanly
- `original_appointment_price` column exists in `daily_service_entries` with `decimal(10,2) NULL`
- No regression in any existing test
