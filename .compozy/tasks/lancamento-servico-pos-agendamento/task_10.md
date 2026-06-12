---
status: completed
title: Eager-load daily_service_entry_id in AppointmentController index
type: backend
complexity: low
dependencies:
  - task_05
---

# Task 10: Eager-load daily_service_entry_id in AppointmentController index

## Overview

Modifies `AppointmentController::index` to include `daily_service_entry_id` in the response (either by adding it to the model's `$appends`, or by explicitly selecting it / appending it in the controller). This lets the frontend `Appointments.vue` decide whether to show the "Finalizar e Cobrar" button or the "Lançamento gerado" badge without an N+1 query. Optionally adds a `dailyServiceEntry()` HasOne relation on the `Appointment` model for a clean eager-load path.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST ensure `daily_service_entry_id` is present in the JSON response of `GET /api/appointments` (and any other index endpoint) so the frontend can read it
- MUST NOT introduce N+1 queries (the eager-load MUST be batched)
- SHOULD add a `dailyServiceEntry(): HasOne` relation to the `Appointment` model, constrained by `daily_service_entries.appointment_id = $this->id` (the inverse of the existing `DailyServiceEntry::appointment()`)
- SHOULD add the new relation to the `with([...])` array in `AppointmentController::index` and `show` if those exist
- MUST NOT change the existing `Appointment` API response shape in any other way (other fields, ordering, pagination, filters)
- MUST NOT break the multi-tenant global scope (the relation must use the existing `BelongsToOrganization` trait's scope)

## Subtasks

- [x] 10.1 Add `dailyServiceEntry(): HasOne` relation to `app/Models/Appointment.php` (inverse of `DailyServiceEntry::appointment()`)
- [x] 10.2 Update `AppointmentController::index` to eager-load `dailyServiceEntry` (or equivalent: select the FK column explicitly)
- [x] 10.3 Update `AppointmentController::show` (if it exists) to include the relation
- [x] 10.4 Verify the response includes `daily_service_entry_id` for each appointment
- [x] 10.5 Verify cross-tenant safety: an appointment's `dailyServiceEntry` is not loaded from another tenant's launch (the FK + Global Scope handle this naturally, but verify)
- [x] 10.6 Verify the existing `AppointmentApiTest` (and any other test) still passes (regression)

## Implementation Details

See TechSpec "Open Questions > 1" section (recommends option a: add `daily_service_entry_id` FK + eager load). The `AppointmentController::index` is at `app/Http/Controllers/Api/AppointmentController.php:16-40` per the exploration report.

There are two implementation paths:

- **Path A (recommended)**: Add `dailyServiceEntry(): HasOne` to `Appointment` model and `->with('dailyServiceEntry')` in the controller. Then the frontend reads `appointment.daily_service_entry_id` from the loaded relation (Eloquent's `dailyServiceEntry.id` magic would be exposed if `$with` is set on the model, or use `appointment.dailyServiceEntry?.id` in Vue). Cleaner code, but slightly more indirection.

- **Path B (alternative)**: Add `daily_service_entry_id` to `Appointment::$appends` so it's always serialized. The relation is auto-loaded by Eloquent's `with` array on the model (not set yet, so not auto). Then the controller's existing `->get()` returns appointments with the field. Simpler change.

The choice depends on whether the frontend needs the full `dailyServiceEntry` object (for `customer`, `professional`, `service` linking) or just the FK id. For the MVP, only the FK id is needed (to show/hide the badge), so **Path B is sufficient** — but the relation is still useful for Phase 2. **Path A is recommended** for future-proofing and clarity.

### Relevant Files

- `app/Models/Appointment.php` — model to add the relation to
- `app/Http/Controllers/Api/AppointmentController.php:16-40` — `index` method to update
- `app/Http/Controllers/Api/AppointmentController.php` — `show` method (if it exists) to update
- `app/Models/DailyServiceEntry.php:61-64` — reference for the inverse relation (already exists)

### Dependent Files

- `tests/Feature/Api/AppointmentApiTest.php` — task_09 may add a test asserting the field is in the response; this task must not break existing tests
- `resources/js/Pages/Appointments.vue` — task_12 reads the field to decide badge/button visibility

### Related ADRs

- [ADR-005: Componente `FinalizeAndChargeModal.vue` standalone](adrs/adr-005.md) — Frontend badge / button depends on this field being available

## Deliverables

- `Appointment::dailyServiceEntry()` relation added
- `AppointmentController::index` (and `show` if applicable) eager-loads the relation
- `daily_service_entry_id` (or the full relation) appears in the `GET /api/appointments` response
- No N+1 queries (verified by `DB::enableQueryLog()` in a test, or by checking query count remains constant for N appointments)
- All existing tests pass

## Tests

- Unit tests (covered by task_09):
  - [x] `GET /api/appointments` response includes `daily_service_entry_id` (or the loaded `dailyServiceEntry` object) for each appointment
  - [x] For an appointment with no linked launch, the field is `null`
  - [x] For an appointment with a linked launch, the field equals the launch's id
  - [x] N appointments trigger only 1 query for the `dailyServiceEntry` relation (N+1 check, optional)
- Integration tests:
  - [x] Cross-tenant safety: appointment in org A does not expose a launch from org B (the relation is tenant-scoped naturally; verify)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- `GET /api/appointments` returns `daily_service_entry_id` (or `dailyServiceEntry`) for each appointment
- No N+1 queries introduced
- No regression in any existing test
- The frontend can read the field with zero additional API calls
