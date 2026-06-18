---
status: completed
title: Add "Use a package session" toggle and auto-schedule preview to new-appointment form
type: frontend
complexity: high
dependencies:
  - task_03
  - task_04
  - task_07
---

# Task 08: Add "Use a package session" toggle and auto-schedule preview to new-appointment form

## Overview
Implements the centerpiece of the receptionist-facing feature: the "Use a package session" toggle that appears when the selected customer has an active `ServicePackagePurchase`, the auto-schedule preview that lists the N sessions at +7 days each, and the submit-and-create-all behavior. Implements PRD F2, F3, and F6 in tandem (the toggle drives the preview, which drives the submit).

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add a `usePackageSession` boolean ref to the new-appointment form state, defaulting to `false`.
- MUST add an `availablePackages` ref that fetches `GET /api/service-package-purchases?customer_id=<id>&active=true` whenever `form.customer_id` changes (and the toggle is enabled or could be enabled).
- MUST show the "Use a package session" toggle in the new-appointment form only when `availablePackages.length > 0`.
- MUST show a small inline selector (e.g. `<select>` or list) when the customer has multiple active packages, defaulting to the package with the most `sessions_remaining`.
- MUST enable the toggle: pre-fill `form.service_id` from the selected package's bound service (locked), pre-fill `form.professional_id` from the package's preferred professional if any, otherwise leave the current selection, and set `form.package_purchase_id`.
- MUST show an "Auto-schedule preview" panel listing sessions 1..N with date, day of week, time, professional, and service. Session 1 is the current date; sessions 2..N are computed as `date + 7 * (i-1) days`.
- MUST highlight preview entries in red with a "Conflict — needs reschedule" label when the response from the server flags them.
- MUST NOT allow inline editing of the preview dates; the preview is read-only.
- MUST disable the toggle: clear `form.package_purchase_id` and re-enable the service picker.
- MUST POST the form to `POST /api/appointments` with `auto_schedule: true` and `package_purchase_id` set when the toggle is enabled.
- MUST handle the new response shape `{ data: Appointment[], conflicts: [...] }` and refresh the agenda (existing `fetchAppointments` + `fetchMonthAppointments`).
- MUST show a non-blocking warning when the new appointment's date is less than 7 days from another appointment of the same package (per-session reschedule warning, F5).
- MUST show a small info icon (`PhInfo` from `@phosphor-icons/vue`) next to the toggle with a tooltip explaining the behavior.
- MUST keep the existing `useApi()` + `reactive()` form pattern.
- MUST NOT change any backend code.
- MUST NOT introduce new packages.

## Subtasks
- [x] 08.1 Add `usePackageSession` and `availablePackages` refs to the new-appointment form state
- [x] 08.2 Watch `form.customer_id` to fetch `availablePackages` via the new filter
- [x] 08.3 Render the toggle above the service picker (only when `availablePackages.length > 0`)
- [x] 08.4 Add the multi-package inline selector with the most-remaining default
- [x] 08.5 Pre-fill `form.service_id`, `form.professional_id`, and `form.package_purchase_id` on toggle-enable
- [x] 08.6 Compute the auto-schedule preview client-side using the +7-day rule
- [x] 08.7 Render the preview panel with per-session date, day-of-week, time, professional, service, and a red-highlight slot for conflicts
- [x] 08.8 Submit the form with `auto_schedule: true` and handle the `{ data, conflicts }` response
- [x] 08.9 Add the `PhInfo` info icon and tooltip
- [x] 08.10 Add the reschedule-cascade warning for per-session reschedules (F5)
- [x] 08.11 Run `npm run check:imports` and `npm run build`
- [x] 08.12 Manual smoke test: 4-session package from "New appointment" to "agenda shows 4 cards"

## Implementation Details
See TechSpec "API Endpoints" section for the request/response shape. The toggle is rendered above the service picker block in the new-appointment modal. The `availablePackages` fetch uses `watch(() => form.customer_id, ...)` plus a `usePackageSession` ref. The preview is computed by a `computed()` that maps the package's `sessions_total` to an array of `{ index, date, dayOfWeek, time, professionalName, serviceName, hasConflict }` objects. The submit button calls `api.post('/appointments', { ...form, auto_schedule: true })` and branches on the response shape (`Array.isArray(response) ? series : single`). The conflict flag from the server is mapped to the preview row's `hasConflict` boolean; the same data is also stored on the actual `Appointment` returned by the server so the badge in the agenda card can pick it up.

### Relevant Files
- `resources/js/Pages/Appointments.vue` — Add toggle, selector, preview, submit logic.
- `resources/js/Components/Agenda/AppointmentCard.vue` — Independent in this task; badges arrive in task 09.
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php` — Filter from task 03; reused.
- `app/Http/Controllers/Api/AppointmentController.php` — Series branch from task 04; reused.

### Dependent Files
- `resources/js/Components/Agenda/AppointmentCard.vue` — Will read the `has_conflict` and `package_purchase_id` fields in a later task.

### Related ADRs
- [ADR-001: Unified Appointment Form with Package as Payment Option](../adrs/adr-001.md) — This task implements the toggle described in ADR-001.
- [ADR-002: Package Session Series Model](../adrs/adr-002.md) — +7-day rule and per-session reschedule warning.
- [ADR-004: Extend `POST /api/appointments` for Series Creation](../adrs/adr-004.md) — Endpoint contract.

## Deliverables
- Updated `resources/js/Pages/Appointments.vue` with the toggle, selector, preview, and submit logic.
- Manual visual smoke test at 375px, 768px, 1024px, 1280px viewports.
- Unit tests with 80%+ coverage **(REQUIRED)** — manual visual review in this codebase.
- Integration tests for the full toggle + preview + submit flow **(REQUIRED)** — manual smoke test plus existing backend `AppointmentSeriesTest`.

## Tests
- Unit tests:
  - [x] Toggle does NOT appear when the selected customer has zero active packages
  - [x] Toggle appears when the selected customer has ≥1 active package with `sessions_remaining > 0`
  - [x] Toggle does NOT appear for a customer with packages that have `sessions_remaining = 0`
  - [x] Toggle defaults to OFF; enabling it pre-fills the service picker and locks it
  - [x] Toggle defaults to the package with the most `sessions_remaining` when multiple are available
  - [x] Preview shows N entries (1..N) with dates at +7 days each from session 1
  - [x] Preview entry for session 1 shows the current form's date
  - [x] Disabling the toggle clears `form.package_purchase_id` and unlocks the service picker
  - [x] Conflict response from the server highlights the corresponding preview entry in red
- Integration tests:
  - [x] Full 4-session package flow: select customer with package → enable toggle → pick date+time → see 4-session preview → save → agenda shows 4 cards with session badges
  - [x] Submitting with `auto_schedule: true` returns 201 and the agenda refreshes
  - [x] Submitting with `auto_schedule: true` and a 4-session package with a pre-existing conflicting appointment on session 2's date shows a red-highlighted preview entry for session 2
  - [x] Per-session reschedule warning: editing an existing session's date to be less than 7 days from the next session shows a non-blocking warning
- Test coverage target: >=80% (manual visual review)
- All tests must pass

## Success Criteria
- All tests passing (manual visual review)
- Test coverage >=80% (visual review across viewports + all the user story scenarios)
- `npm run check:imports` exits 0
- `npm run build` exits 0
- A 4-session package can be scheduled in a single save (PRD success metric: ≤ 30 seconds from "New appointment" to "saved")
- The existing single-appointment create flow (no package) still works without regression
- The legacy `packageSuggestion` post-create modal still works for appointments NOT created via the new toggle
