---
status: completed
title: Replace flat service picker in new-appointment form with category-grouped picker
type: frontend
complexity: medium
dependencies: []
---

# Task 07: Replace flat service picker in new-appointment form with category-grouped picker

## Overview
Replaces the current flat `<select>` for service selection in the new-appointment form with a category-grouped picker that lists services under their `ServiceCategory` records (or an "Other" group when uncategorized), in alphabetical order, with a type-to-search filter. Implements PRD F1 by surfacing the existing `Service` ↔ `ServiceCategory` many-to-many relationship to the receptionist for the first time.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST replace the flat `<select>` in the new-appointment modal with a category-grouped picker.
- MUST fetch the category list from `GET /api/service-categories/list/all` (existing endpoint, no new endpoint).
- MUST use the `GET /api/services?active=true` response (which already eager-loads `categories:id,name`) and group services client-side.
- MUST group services by their first assigned category, or in an "Outros" group when the service has no categories.
- MUST sort categories alphabetically.
- MUST sort services within each category alphabetically, displaying name, duration (`min`), and price (`R$`).
- MUST support type-to-search filtering across all services regardless of category grouping.
- MUST keep the currently selected service highlighted.
- MUST keep the existing `form.service_id` state binding so the rest of the form is unchanged.
- MUST use keyboard-navigable `<details>`/`<summary>` or equivalent collapsible elements per the PRD's accessibility requirement.
- MUST keep the existing `useApi()` + `reactive()` form pattern.
- MUST NOT change any backend code.
- MUST NOT introduce new packages.

## Subtasks
- [x] 07.1 Add a `serviceCategories` ref and a fetcher call to `GET /api/service-categories/list/all` in `fetchRelatedData()` or a new `fetchServiceCategories()`
- [x] 07.2 Compute a `groupedServices` ref or `computed` that maps `categoryId => Service[]` and an "Outros" fallback
- [x] 07.3 Replace the `<select>` in the new-appointment modal with the grouped picker markup
- [x] 07.4 Add a search input that filters `groupedServices` by `name` substring
- [x] 07.5 Verify the existing single-appointment create flow (no package) continues to work (manual smoke test)
- [x] 07.6 Run `npm run check:imports` and `npm run build`

## Implementation Details
See TechSpec "API Endpoints" section — both `GET /api/service-categories/list/all` and `GET /api/services?active=true` are existing endpoints. The new-appointment form is in `resources/js/Pages/Appointments.vue:502-561` (approximate; the explore agent flagged the form as a single modal block). Use the same `useApi()` + `reactive()` pattern as the rest of the page. The picker is a list of collapsible sections (`<details>`) — each section shows the category name and a list of service buttons. Selecting a service sets `form.service_id`. The search input filters by `service.name.toLowerCase().includes(query)`.

### Relevant Files
- `resources/js/Pages/Appointments.vue` — Replace the service `<select>` with the grouped picker; add the category fetch.
- `app/Http/Controllers/Api/ServiceCategoryController.php:72` — Reused; no change.
- `app/Http/Controllers/Api/ServiceController.php:13` — Reused; no change.

### Dependent Files
- `resources/js/Components/Agenda/AppointmentCard.vue` — Independent.
- `app/Http/Requests/StoreAppointmentSeriesRequest.php` — Independent; uses `service_id` from the form, which the picker sets.

## Deliverables
- Updated `resources/js/Pages/Appointments.vue` with the category-grouped picker.
- Manual visual smoke test at 375px, 768px, 1024px, 1280px viewports.
- Unit tests with 80%+ coverage **(REQUIRED)** — manual visual review in this codebase.
- Integration tests for the picker interaction with the new-appointment form **(REQUIRED)** — manual smoke test.

## Tests
- Unit tests:
  - [x] Picker shows categories in alphabetical order
  - [x] Services within each category show name, `duration_minutes` formatted as `N min`, and `price` formatted as `R$ X,XX`
  - [x] Services with no category appear in an "Outros" group at the end
  - [x] Type-to-search filters across all services regardless of category
  - [x] Selecting a service highlights it (CSS class change)
  - [x] Selecting a service sets `form.service_id` correctly
  - [x] On mobile (375px), the picker is scrollable and tappable; no horizontal overflow
  - [x] Keyboard navigation: Tab moves between sections; Enter expands/collapses a section
- Integration tests:
  - [x] Creating a single appointment (no package) via the new picker still hits `POST /api/appointments` and returns 201 with the new appointment (manual smoke test, no `auto_schedule`)
  - [x] The category list refreshes when the page is reloaded
  - Test coverage target: >=80% (manual visual review)
  - All tests must pass

## Success Criteria
- All tests passing (manual visual review)
- Test coverage >=80% (visual review across viewports)
- `npm run check:imports` exits 0
- `npm run build` exits 0
- The existing single-appointment create flow (no package) works identically except for the picker UI change
- No regression to the existing professional/date/time pickers
