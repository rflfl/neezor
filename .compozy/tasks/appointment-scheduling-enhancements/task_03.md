---
status: completed
title: Add `?customer_id=...&active=true` filter to `ServicePackagePurchaseController::index`
type: backend
complexity: low
dependencies: []
---

# Task 03: Add `?customer_id=...&active=true` filter to `ServicePackagePurchaseController::index`

## Overview
Adds two optional query parameters to the existing `ServicePackagePurchaseController::index` so the new-appointment form's "Use a package session" toggle can list the active packages for the currently selected customer without a new endpoint. This is a small, additive change to a paginated list method.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST accept `?customer_id=<id>` as an optional filter; when present, return only purchases for that customer.
- MUST accept `?active=true` as an optional filter; when present, return only purchases with `sessions_remaining > 0`.
- MUST accept both filters combined (AND semantics).
- MUST keep the existing `paginate(30)` and `orderBy('purchase_date', 'desc')` behavior.
- MUST keep the existing `with(['customer', 'template'])` eager load.
- MUST keep the multi-tenant `BelongsToOrganization` global scope (auto-applied).
- MUST NOT introduce a new endpoint or change route definitions.
- MUST NOT modify the `ServicePackagePurchase` model.
</requirements>

## Subtasks
- [x] 03.1 Add `when($request->customer_id, ...)` filter for `customer_id`
- [x] 03.2 Add `when($request->boolean('active'), ...)` filter for `active=true`
- [x] 03.3 Add 2 unit tests in `tests/Feature/Api/ServicePackagePurchaseControllerTest.php` for the new filters
- [x] 03.4 Add 1 unit test verifying both filters combined
- [x] 03.5 Verify `php artisan test --filter=ServicePackagePurchaseControllerTest` continues to pass

## Implementation Details
See TechSpec "API Endpoints" section for the filter contract. The controller is at `app/Http/Controllers/Api/ServicePackagePurchaseController.php`; the current `index()` is 7 lines. Follow the existing `when($request->input('xxx'), fn($q, $v) => $q->where(...))` pattern used in `ServiceController::index()`. The multi-tenant scope is inherited automatically; do not add explicit `where('organization_id', ...)` calls.

### Relevant Files
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php` — Extend the `index()` method.
- `tests/Feature/Api/ServicePackagePurchaseControllerTest.php` — Add 3 new tests.

### Dependent Files
- `app/Http/Requests/StoreAppointmentSeriesRequest.php` — Will be created in a later task and will reuse this filter.
- `resources/js/Pages/Appointments.vue` — Will call the new filter from the toggle in a later task.

## Deliverables
- Updated `ServicePackagePurchaseController::index` accepting `?customer_id=...&active=true`.
- 3 new tests in `tests/Feature/Api/ServicePackagePurchaseControllerTest.php`.
- Unit tests with 80%+ coverage **(REQUIRED)**
- Integration tests for the new filter combinations **(REQUIRED)**

## Tests
- Unit tests:
  - [x] `GET /api/service-package-purchases?customer_id=<id>` returns only purchases for that customer
  - [x] `GET /api/service-package-purchases?active=true` returns only purchases with `sessions_remaining > 0`
  - [x] `GET /api/service-package-purchases?customer_id=<id>&active=true` returns the intersection of both filters
  - [x] `GET /api/service-package-purchases` (no filters) returns the existing paginated set
  - [x] `GET /api/service-package-purchases?customer_id=<other_org_customer_id>` returns an empty result (multi-tenant isolation)
- Integration tests:
  - [x] `?active=true` excludes purchases with `sessions_remaining = 0` but includes `sessions_remaining = 1` (boundary)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80%
- Existing `ServicePackagePurchaseControllerTest` continues to pass without modification
- `php artisan test --filter=ServicePackagePurchaseControllerTest` exits 0
