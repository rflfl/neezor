---
status: completed
title: Migration add daily_service_entry_id FK to appointments
type: backend
complexity: low
dependencies: []
---

# Task 05: Migration add daily_service_entry_id FK to appointments

## Overview

Adds a nullable `daily_service_entry_id` foreign key column to the `appointments` table. This enables eager-loading the linked launch in `AppointmentController::index` (task_10) so the frontend can show/hide the "Finalizar e Cobrar" button and the "Lançamento gerado" badge without N+1 queries. Per TechSpec Open Question 1, option (a) is the recommended approach: O(1) lookup per appointment, simple, and self-documenting.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create a new migration file under `database/migrations/` with a timestamp later than the latest existing migration
- MUST add a column named `daily_service_entry_id` of type `foreignId` to the `appointments` table, referencing `daily_service_entries.id` with `nullOnDelete()` (so deleting a launch does not cascade-delete the appointment)
- MUST mark the column as `nullable`
- MUST add a unique index on `daily_service_entry_id` to enforce 1:1 at the DB level (an appointment should not have two launches linked to it; multiple launches per appointment is a Phase 2 add-on feature)
- MUST NOT backfill existing rows (column is nullable; pre-existing appointments stay with `null`)
- MUST be reversible with `dropForeign` + `dropUnique` + `dropColumn` in the `down()` method
- Migration filename MUST follow the convention: `YYYY_MM_DD_HHMMSS_add_daily_service_entry_id_to_appointments_table.php`
</requirements>

## Subtasks

- 5.1 Create the migration file
- 5.2 Add the `foreignId('daily_service_entry_id')->nullable()->constrained('daily_service_entries')->nullOnDelete()` column with a unique index
- 5.3 Implement `down()` to drop foreign key, unique index, and column
- 5.4 Verify migration runs cleanly on SQLite (test/dev) and MySQL (production)
- 5.5 Verify a launch can be linked to an appointment and that the unique constraint blocks 1:N

## Implementation Details

See TechSpec "Open Questions > 1. Como o `Appointments.vue` sabe se um agendamento já tem lançamento" section. The TechSpec recommends option (a) (add `daily_service_entry_id` nullable FK). The unique index enforces the MVP invariant: one appointment maps to at most one launch.

The migration must be created **before** task_06 (which would otherwise have no way to maintain the link in a queryable way) and **before** task_10 (which adds the eager-load). It is independent of task_01-04 in terms of execution order — the only requirement is that it ships in the same release as the rest of the feature so the production schema is internally consistent.

### Relevant Files

- `database/migrations/2026_06_08_124530_convert_category_unique_indexes_to_partial.php` — latest migration in the project; new migration must have a later timestamp
- `database/migrations/2026_04_24_023821_create_appointments_table.php` — defines the table this task modifies; reference for column types
- `database/migrations/2026_04_24_023822_create_daily_service_entries_table.php` — the target of the FK

### Dependent Files

- `app/Models/Appointment.php` — needs a new `dailyServiceEntry()` relation in a follow-up; not strictly required for the migration to land, but task_10 may add it. **Out of scope for this task**; the relation is added by task_10 if needed.
- `app/Http/Controllers/Api/AppointmentController.php` — task_10 uses the new column to eager-load
- `tests/Feature/Api/DailyEntryApiTest.php` — task_09 may exercise the unique constraint

### Related ADRs

- [ADR-005: Componente `FinalizeAndChargeModal.vue` standalone em subpasta `Components/Checkout/`](adrs/adr-005.md) — The frontend badge / button visibility depends on this column being available (with eager load)

## Deliverables

- 1 new migration file under `database/migrations/`
- Migration runs without errors on SQLite (test/dev) and MySQL (production)
- `appointments.daily_service_entry_id` column exists, nullable, FK to `daily_service_entries.id`, unique
- Smoke check: `php artisan migrate:fresh` succeeds; `php artisan migrate:rollback --step=1` reverses cleanly
- Existing test suite still passes (no regression)

## Tests

- Unit tests:
  - [x] Verify migration adds the column: `assertHasColumn('appointments', 'daily_service_entry_id')`
  - [x] Verify column is nullable and FK to `daily_service_entries.id`
  - [x] Verify unique index on `daily_service_entry_id`
  - [x] Verify `down()` drops the column, FK, and unique index cleanly
  - [x] Verify setting two appointments with the same `daily_service_entry_id` triggers a `QueryException` (DB-level enforcement)
- Integration tests:
  - [x] `php artisan migrate:fresh` followed by full test suite passes
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- Migration runs cleanly on a fresh database
- Migration rolls back cleanly
- `daily_service_entry_id` column exists in `appointments` with FK + unique + nullable
- No regression in any existing test
