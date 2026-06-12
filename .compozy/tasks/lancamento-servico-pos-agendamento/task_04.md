---
status: completed
title: Add AppointmentFactory completed state
type: backend
complexity: low
dependencies: []
---

# Task 04: Add AppointmentFactory completed state

## Overview

Adds a `completed()` named state to the `AppointmentFactory`. The default `definition()` randomly picks a status from the full enum (including `scheduled`, `cancelled`, `no_show`), which is convenient for general testing but inconvenient when a test needs a specific status. The new state locks `status='completed'` and ensures the `service_price` snapshot is preserved, enabling deterministic fixtures for task_09.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add a `completed()` state to `database/factories/AppointmentFactory.php`
- The state MUST set `status = 'completed'`
- MUST be additive (no change to the default `definition()`; existing tests using `Appointment::factory()->create()` must keep passing)
- MUST NOT require a builder pattern; follow the existing factory style (plain `return $this->state(...)`)
- SHOULD also accept a closure that overrides `service_price` so tests can verify the snapshot divergence path (e.g., `completed(fn(array $attrs) => ['service_price' => 200.00])`)
- The state SHOULD also set a sane `appointment_date` (today) so the appointment is logically "done" — but this is optional; tests can override
</requirements>

## Subtasks

- 4.1 Implement `completed()` state returning `['status' => 'completed']`
- 4.2 Verify `Appointment::factory()->completed()->create()` succeeds and has `status='completed'`
- 4.3 Verify the default `definition()` is unchanged (regression)
- 4.4 (Optional) Verify override pattern: `Appointment::factory()->completed(['service_price' => 200])->create()` produces an appointment with `status='completed'` and `service_price=200`

## Implementation Details

See TechSpec "Testing Approach > Test Data Requirements" section. The factory currently lives at `database/factories/AppointmentFactory.php` (44 lines). Pattern reference: `CashRegisterFactory::openToday()` (`database/factories/CashRegisterFactory.php:15-21`).

### Relevant Files

- `database/factories/AppointmentFactory.php` — file to modify
- `database/factories/CashRegisterFactory.php` — reference for named-state pattern (lines 15-29)

### Dependent Files

- `tests/Feature/Api/DailyEntryApiTest.php` — task_09 uses the new state to create appointments in `completed` status for the validation tests

### Related ADRs

- None — this task is purely a testability enabler for the validation logic added in task_06

## Deliverables

- Updated `database/factories/AppointmentFactory.php` with a `completed()` state
- Existing test suite still passes (regression)
- Test fixtures become deterministic for task_09

## Tests

- Unit tests:
  - [ ] `Appointment::factory()->completed()->create()->status === 'completed'`
  - [ ] `Appointment::factory()->create()` still works (no regression on default)
  - [ ] Override: `Appointment::factory()->completed(['service_price' => 200.00])->create()` returns a model with `status='completed'` and `service_price=200.00`
- Integration tests:
  - [ ] Covered by task_09's full suite
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- `Appointment::factory()->completed()` reliably produces a completed appointment
- No regression in any existing test
