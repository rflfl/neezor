---
status: completed
title: Add structured log daily_service_entry created_from_appointment
type: backend
complexity: low
dependencies:
  - task_06
---

# Task 08: Add structured log daily_service_entry created_from_appointment

## Overview

Adds a single structured `Log::info('daily_service_entry.created_from_appointment', [...])` call inside `DailyServiceEntryController::store`, fired only when a launch is successfully created from an appointment (i.e., `appointment_id` is set and the transaction committed). The log enables the adoption metric "≥90% of completed appointments generate a launch within 24h" without requiring DB joins in the log aggregator.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST use `Log::info('daily_service_entry.created_from_appointment', [...])` (default `daily` log channel, NOT `security`)
- MUST fire only when `appointment_id` is set in the request AND the transaction committed successfully
- MUST include these fields in the context array: `entry_id`, `appointment_id`, `actor_id`, `organization_id`, `original_appointment_price`, `gross_amount`, `payment_status`
- MUST be placed AFTER the `DB::transaction` block in `store()` so that a rolled-back transaction does NOT log
- MUST NOT log when `appointment_id` is null (avulso path is not a "created_from_appointment" event)
- MUST NOT log personally identifiable information beyond what is already in the model (e.g., customer name, service name) — keep the log structured and minimal
</requirements>

## Subtasks

- 8.1 Add the `Log::info` call after the `DB::transaction` commit in `store()` (guarded by `isset($validated['appointment_id'])`) ✅
- 8.2 Verify the log fires with all required fields when a launch is created from an appointment (covered by task_09) ✅
- 8.3 Verify the log does NOT fire when a launch is created without `appointment_id` (avulso path) ✅
- 8.4 Verify the log does NOT fire if the transaction is rolled back (covered by the lockForUpdate test in task_09) ✅

## Implementation Details

See TechSpec "Monitoring and Observability > Log Events" section. The existing `Log::channel('security')->warning('cash_register.write_blocked', ...)` calls in `DailyServiceEntryController::store:71-78` and `:155-162` are the reference for log placement and field shape.

The `daily` log channel is the default Laravel log channel (configured in `config/logging.php`); `Log::info(...)` without an explicit channel writes to `daily`. No new channel configuration is required.

### Relevant Files

- `app/Http/Controllers/Api/DailyServiceEntryController.php` — file to modify (after the `DB::transaction` in `store()`)
- `app/Http/Controllers/Api/DailyServiceEntryController.php:71-78` — reference for log placement and field shape
- `config/logging.php` — defines the `daily` channel (no changes needed; verify the channel exists)

### Dependent Files

- `tests/Feature/Api/DailyEntryApiTest.php` — task_09 adds a test that asserts the log was fired with the expected fields

### Related ADRs

- [ADR-002: Validação no endpoint existente](adrs/adr-002.md) — Defines the endpoint; this log fits within the same controller

## Deliverables

- One new `Log::info` call in `DailyServiceEntryController::store`
- The log includes exactly the 7 required fields
- The log fires only on the appointment-derived path
- Test in `DailyEntryApiTest` asserts the log (covered by task_09)

## Tests

- Unit tests (covered by task_09):
  - [ ] `POST` with `appointment_id` (valid, completed): assert `Log::channel('daily')->info('daily_service_entry.created_from_appointment', [...])` was called once with the expected fields
  - [ ] `POST` without `appointment_id`: assert the log was NOT called (use `Log::shouldReceive('info')->never()` or `Log::spy()` equivalent)
  - [ ] `POST` with `appointment_id` + closed cash register (rolled-back transaction): assert the log was NOT called
- Integration tests:
  - [ ] Covered by task_09's full suite
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- Log fires on every successful creation from an appointment
- Log does NOT fire on avulso or rolled-back creation
- Log has exactly the 7 required fields
- No regression in any existing test
