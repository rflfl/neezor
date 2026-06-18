---
status: completed
title: Add Appointment model relationships, session-number accessors, and loadSessionNumbers collection macro
type: backend
complexity: medium
dependencies: []
---

# Task 01: Add Appointment model relationships, session-number accessors, and loadSessionNumbers collection macro

## Overview
Adds the data-layer primitives required to compute and expose per-series session numbers (e.g. "2/4") for every appointment linked to a `ServicePackagePurchase`. Implements a runtime-computed accessor pattern (per ADR-005) so reschedules always show the correct chronological position with no schema change. Also introduces a `Collection` macro that hydrates the accessors in two extra queries instead of N+1.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add a `packagePurchase()` `BelongsTo` relationship on `Appointment` keyed on the existing `package_purchase_id` column.
- MUST add a `packageUsages()` `HasMany` relationship on `Appointment` joining `service_package_usages` on `appointment_id`.
- MUST add a `getSessionNumberAttribute()` accessor that returns `null` for non-package appointments and the 1-based chronological position otherwise.
- MUST add a `getSessionsTotalAttribute()` accessor that returns the linked purchase's `sessions_total`, or `null` for non-package appointments.
- MUST register both accessors in the `$appends` array so they appear in the default JSON serialization.
- MUST register a `Collection::macro('loadSessionNumbers')` that hydrates the accessor for a collection of appointments in 2 extra queries, regardless of list size.
- MUST inherit the `BelongsToOrganization` global scope on the new relationships.
- MUST use a deterministic sort key `(appointment_date ASC, starts_at ASC, id ASC)` to break ties.
- MUST keep the `package_purchase_id` and `package_session_used` columns in `$fillable` (they are already there).
</requirements>

## Subtasks
- [x] 01.1 Add `packagePurchase()` and `packageUsages()` relationships to `Appointment` model
- [x] 01.2 Add `getSessionNumberAttribute()` and `getSessionsTotalAttribute()` accessors
- [x] 01.3 Register both accessors in `$appends`
- [x] 01.4 Register `loadSessionNumbers` collection macro in a service provider's `boot()` method
- [x] 01.5 Verify the macro issues exactly 2 extra queries for a collection of 20 appointments across 2 packages
- [x] 01.6 Write unit tests for the accessors and the macro in `tests/Feature/Api/AppointmentSessionNumberTest.php`

## Implementation Details
See TechSpec "Core Interfaces" and "Data Models" sections for the exact accessor signature, macro implementation, and `Appointment` model extension. The `Appointment` model currently lives at `app/Models/Appointment.php`; the `BelongsToOrganization` trait is at `app/Models/Concerns/BelongsToOrganization.php`. The `AppServiceProvider` is the canonical place for the macro registration. The accessors must read `package_purchase_id` via the relationship (lazy-loaded) to ensure the global scope is applied.

### Relevant Files
- `app/Models/Appointment.php` — Add the new relationships, accessors, and `$appends` entry.
- `app/Models/ServicePackagePurchase.php` — Already has the inverse `usages()` relationship; reuse via `packagePurchase()`.
- `app/Models/ServicePackageUsage.php` — Already keyed by `appointment_id`; new `packageUsages()` reads it.
- `app/Providers/AppServiceProvider.php` — Register the `loadSessionNumbers` collection macro.
- `tests/Feature/Api/AppointmentSessionNumberTest.php` — New test file for accessors and macro.

### Dependent Files
- `app/Http/Controllers/Api/AppointmentController.php` — Will invoke the macro in `index()` and `show()` in a later task.
- `resources/js/Components/Agenda/AppointmentCard.vue` — Will read `session_number` and `sessions_total` from the JSON response in a later task.

### Related ADRs
- [ADR-005: Session-Number as Runtime-Computed Model Accessor](../adrs/adr-005.md) — This task is the direct implementation of ADR-005.

## Deliverables
- Updated `app/Models/Appointment.php` with two new relationships, two new accessors, and the `$appends` array.
- `loadSessionNumbers` collection macro registered in `AppServiceProvider::boot()`.
- `tests/Feature/Api/AppointmentSessionNumberTest.php` with unit and integration tests covering 80%+ of the new code paths.
- Unit tests with 80%+ coverage **(REQUIRED)**
- Integration tests for accessor + macro interaction with the global scope **(REQUIRED)**

## Tests
- Unit tests:
  - [x] Appointment with `package_purchase_id = null` returns `session_number = null` and `sessions_total = null`
  - [x] Appointment linked to a 4-session package where the appointment is the 2nd by date returns `session_number = 2` and `sessions_total = 4`
  - [x] Two appointments of the same package on the same `appointment_date` with the same `starts_at` resolve by `id` tiebreaker
  - [x] `loadSessionNumbers` on an empty collection issues 0 extra queries
  - [x] `loadSessionNumbers` on a 20-appointment collection spanning 2 packages issues exactly 2 extra queries (verified via `DB::enableQueryLog()`)
- Integration tests:
  - [x] `toArray()` of an appointment with `package_purchase_id` includes the `session_number` and `sessions_total` keys
  - [x] Cross-tenant isolation: an appointment in another org with the same `id` is not counted in `sessionNumber`
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80%
- Accessor returns correct chronological position after manual date shuffling
- `loadSessionNumbers` macro issues exactly 2 extra queries for any collection size
- `php artisan test --filter=AppointmentSessionNumberTest` exits 0
