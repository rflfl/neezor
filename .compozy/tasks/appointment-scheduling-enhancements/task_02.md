---
status: completed
title: Wire loadSessionNumbers macro into AppointmentController::index and ::show
type: backend
complexity: low
dependencies:
  - task_01
---

# Task 02: Wire loadSessionNumbers macro into AppointmentController::index and ::show

## Overview
Calls the new `loadSessionNumbers` macro on the appointment collections returned by `AppointmentController::index` and `::show` so the agenda's list response always includes the `session_number` and `sessions_total` fields, with no N+1. This task is the smallest possible change to make the new badge data flow from the model to the API surface that the frontend consumes.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST invoke the `loadSessionNumbers` macro on the collection returned by `AppointmentController::index` before serialization.
- MUST invoke the macro on the single appointment returned by `AppointmentController::show`.
- MUST keep the existing response shape otherwise unchanged (no new top-level fields, no key renames).
- MUST keep the existing `paginate(50)` and `with([...])` eager loads intact.
- MUST keep the existing filter parameters (`?date`, `?today`, `?date_from`, `?date_to`, `?professional_id`, `?status`) unchanged.
- MUST NOT introduce a new endpoint or change route definitions.
- MUST NOT modify the `Appointment` model.
</requirements>

## Subtasks
- [x] 02.1 Invoke `->loadSessionNumbers()` on `$appointments->getCollection()` in `AppointmentController::index`
- [x] 02.2 Invoke `->loadSessionNumbers()` on the single appointment in `AppointmentController::show`
- [x] 02.3 Add a regression test asserting the list response includes `session_number` and `sessions_total` keys
- [x] 02.4 Add a regression test asserting the show response includes the same keys
- [x] 02.5 Verify `php artisan test --filter=AppointmentApiTest` continues to pass

## Implementation Details
See TechSpec "API Endpoints" section for the response shape. `AppointmentController` is at `app/Http/Controllers/Api/AppointmentController.php`. The existing `index()` paginates with `paginate(50)`; the macro must be called on the underlying `getCollection()` to avoid hydrating pagination metadata. The existing `show()` returns a single model; calling the macro on it is a no-op (the collection has one item and 0 extra purchases to look up). Reference the existing eager-load `with(['customer', 'professional', 'service', 'dailyServiceEntry'])` pattern.

### Relevant Files
- `app/Http/Controllers/Api/AppointmentController.php` — Add the two macro invocations.
- `tests/Feature/Api/AppointmentApiTest.php` — Extend with two new assertions.

### Dependent Files
- `resources/js/Pages/Appointments.vue` — Will read `session_number` and `sessions_total` from the response in a later task.
- `resources/js/Components/Agenda/AppointmentCard.vue` — Will render the badge in a later task.

### Related ADRs
- [ADR-005: Session-Number as Runtime-Computed Model Accessor](../adrs/adr-005.md) — This task wires the ADR-005 macro into the HTTP response.

## Deliverables
- Updated `AppointmentController::index` and `AppointmentController::show` with the two new `loadSessionNumbers()` calls.
- Two new assertions in `tests/Feature/Api/AppointmentApiTest.php` for the `session_number` and `sessions_total` fields.
- Unit tests with 80%+ coverage **(REQUIRED)**
- Integration tests for the index + show response **(REQUIRED)**

## Tests
- Unit tests:
  - [x] `GET /api/appointments?date=YYYY-MM-DD` for a date with 3 appointments where 2 share a `package_purchase_id` returns `session_number` and `sessions_total` in the JSON for all 3
  - [x] `GET /api/appointments/{id}` for a package-linked appointment returns `session_number = 1..N` and `sessions_total = N`
  - [x] `GET /api/appointments/{id}` for a non-package appointment returns `session_number = null` and `sessions_total = null`
- Integration tests:
  - [x] `DB::enableQueryLog()` shows exactly 2 extra queries added by `loadSessionNumbers` for a 20-appointment list spanning 2 packages
  - [x] `GET /api/appointments` for an empty date returns 200 with an empty `data` array and no extra queries
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80%
- Existing 308 lines of `AppointmentApiTest` continue to pass without modification (except for the 2 new assertions)
- `php artisan test --filter=AppointmentApiTest` exits 0
