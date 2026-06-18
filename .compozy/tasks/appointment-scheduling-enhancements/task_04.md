---
status: completed
title: Create `StoreAppointmentSeriesRequest` Form Request and add series-creation branch to `AppointmentController::store`
type: backend
complexity: high
dependencies:
  - task_03
---

# Task 04: Create `StoreAppointmentSeriesRequest` Form Request and add series-creation branch to `AppointmentController::store`

## Overview
Implements the heart of the feature: the atomic, transaction-wrapped, conflict-flagged creation of an N-appointment series from a single `POST /api/appointments` call. Per ADR-004 the extension is additive: a new optional `package_purchase_id` + `auto_schedule: true` payload triggers the new branch; the existing single-appointment path is unchanged. The commission-snapshot logic is extracted to a private helper reused by both paths.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `app/Http/Requests/StoreAppointmentSeriesRequest.php` validating the series-create payload (customer, professional, service, date, time, `package_purchase_id` required-when-`auto_schedule`, `auto_schedule: true`).
- MUST add an `authorize()` method that delegates to the controller (returns `true`); the controller calls `$this->authorize('create', Appointment::class)` once at the top.
- MUST extract the commission-snapshot logic (lines 54-69 of `AppointmentController::store`) to a private `snapshotServicePrice(Appointment, Service): void` helper.
- MUST add a conditional branch in `AppointmentController::store` that triggers when `$request->boolean('auto_schedule')` is true.
- MUST wrap the series loop in `DB::transaction`.
- MUST call `PackageService::useSession` exactly once per series (not once per session), inside the same transaction.
- MUST loop `N = $purchase->sessions_total` times, creating one appointment per iteration with `appointment_date = session1_date + 7 * (i-1) days` and the same `professional_id`, `service_id`, and `starts_at`.
- MUST write `package_purchase_id` and `package_session_used = true` on each auto-scheduled appointment.
- MUST call `PackageService::useSession` with the first session's `id` so the `ServicePackageUsage` row links to the series anchor.
- MUST compute a `has_conflict` boolean for each session after creation: true if any non-cancelled, non-soft-deleted appointment exists for the same `professional_id`, `appointment_date`, and `starts_at`.
- MUST return `201` with `{ data: Appointment[], conflicts: [{ session_index, appointment_id, reason }] }` when `auto_schedule` is true.
- MUST return the existing singular `Appointment` response (with `package_suggestion`) when `auto_schedule` is absent or false.
- MUST keep the existing `AppointmentCreated` event firing once per appointment created.
- MUST keep the existing authorization (`authorize('create', Appointment::class)`) and customer-lookup behavior.
- MUST reuse `Service::findOrFail` and the existing `Service` model `professional_percentage` / `salon_percentage` columns.
- MUST keep multi-tenant `organization_id` auto-fill (via `BelongsToOrganization` global scope on the model).
- MUST NOT introduce a new endpoint or change route definitions.

## Subtasks
- [x] 04.1 Create `app/Http/Requests/StoreAppointmentSeriesRequest.php` with the validation rules
- [x] 04.2 Extract `snapshotServicePrice(Appointment, Service): void` private helper in `AppointmentController`
- [x] 04.3 Add the `if ($request->boolean('auto_schedule'))` branch in `AppointmentController::store`
- [x] 04.4 Implement the series loop with `DB::transaction` and `PackageService::useSession` call
- [x] 04.5 Implement the `has_conflict` per-session check
- [x] 04.6 Build the response shape `{ data, conflicts }` for the series branch
- [x] 04.7 Add end-to-end test `tests/Feature/Api/AppointmentSeriesTest.php` covering the happy path
- [x] 04.8 Add atomicity test: force the 3rd iteration to throw; assert 0 appointments persist
- [x] 04.9 Add conflict-flag test
- [x] 04.10 Add multi-tenant isolation test
- [x] 04.11 Add regression test: `auto_schedule` absent keeps the existing single-appointment path

## Implementation Details
See TechSpec "API Endpoints" and "Core Interfaces" sections for the response shape and Form Request rules. The controller is at `app/Http/Controllers/Api/AppointmentController.php`; the `store()` method is at line 42. `PackageService` is at `app/Services/PackageService.php`; the `useSession` method is at line 32 and is the canonical pattern (`DB::transaction` + `lockForUpdate`). The series loop uses `Carbon::parse($session1Date)->addDays(7 * ($i - 1))->toDateString()` for the next date and reuses `Carbon::createFromFormat('H:i', $starts_at)` for the time. The `has_conflict` query is a single `Appointment::where('professional_id', X)->whereDate('appointment_date', Y)->where('starts_at', Z)->where('id', '!=', $this->id)->whereNotIn('status', ['cancelled', 'no_show'])->exists()`.

### Relevant Files
- `app/Http/Controllers/Api/AppointmentController.php` — Extract helper; add series branch.
- `app/Http/Requests/StoreAppointmentSeriesRequest.php` — New Form Request.
- `app/Services/PackageService.php` — Reuse `useSession` (no change).
- `tests/Feature/Api/AppointmentSeriesTest.php` — New end-to-end test file.
- `tests/Feature/Api/AppointmentApiTest.php` — Add 1 regression test for the single-appointment path.

### Dependent Files
- `resources/js/Pages/Appointments.vue` — Will call the series branch in a later task.
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php` — The new filter from task 03 is used by the Form Request's `package_purchase_id` validation.

### Related ADRs
- [ADR-002: Package Session Series Model](../adrs/adr-002.md) — Series model semantics.
- [ADR-004: Extend `POST /api/appointments` for Series Creation](../adrs/adr-004.md) — Endpoint design.
- [ADR-006: Conflict Detection Scope — Same Professional + Same Date+Time](../adrs/adr-006.md) — Conflict definition.

## Deliverables
- New `app/Http/Requests/StoreAppointmentSeriesRequest.php` with the validation rules.
- Updated `AppointmentController::store` with the series branch and extracted `snapshotServicePrice` helper.
- New `tests/Feature/Api/AppointmentSeriesTest.php` with 6+ end-to-end tests.
- 1 new regression test in `tests/Feature/Api/AppointmentApiTest.php`.
- Unit tests with 80%+ coverage **(REQUIRED)**
- Integration tests for the full series flow + atomicity + multi-tenant isolation **(REQUIRED)**

## Tests
- Unit tests:
  - [x] `POST /api/appointments` with `auto_schedule: true` + 4-session package creates 4 appointments and 1 `ServicePackageUsage` row
  - [x] `POST /api/appointments` with `auto_schedule: true` writes `package_purchase_id` on all 4 appointments
  - [x] `POST /api/appointments` with `auto_schedule: true` returns `201` with `{ data: [4 appointments], conflicts: [] }` when no conflicts exist
  - [x] `POST /api/appointments` with `auto_schedule: true` returns `422` when `package_purchase_id` references a purchase owned by a different customer
  - [x] `POST /api/appointments` with `auto_schedule: true` returns `422` when the purchase has `sessions_remaining = 0`
  - [x] `POST /api/appointments` with `auto_schedule: true` returns `422` when the purchase belongs to another org
- Integration tests:
  - [x] Forcing the 3rd iteration of the loop to throw results in 0 `appointments` rows persisted and 0 `service_package_usages` rows persisted (atomicity)
  - [x] Pre-creating a non-cancelled appointment for the same professional at the same time on session 2's date causes `has_conflict: true` on session 2 only
  - [x] Pre-creating a cancelled appointment for the same professional at the same time on session 2's date does NOT cause a conflict
  - [x] Pre-creating an appointment for a different professional at the same time on session 2's date does NOT cause a conflict
  - [x] `POST /api/appointments` without `auto_schedule` returns the existing singular `Appointment` response (regression)
  - [x] `POST /api/appointments` without `auto_schedule` for a customer with an active package still returns `package_suggestion` (legacy modal still works)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80%
- Existing 308 lines of `AppointmentApiTest` continue to pass
- `php artisan test --filter=AppointmentSeriesTest` exits 0
- A 4-session series creates exactly 4 appointments and 1 usage row (verified via `assertDatabaseCount`)
- A forced failure in the loop leaves the database unchanged (verified via `assertDatabaseCount('appointments', 0)`)
