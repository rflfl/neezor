---
status: completed
title: Extend AppointmentController with Package Suggestion
type: backend
complexity: medium
dependencies:
  - task_05
  - task_08
---

# Extend AppointmentController with Package Suggestion

## Overview

Extend the existing `AppointmentController::store()` method to check for available package sessions when an appointment is created and include a `package_suggestion` in the response. The frontend uses this to display a confirmation modal. Also add the `package_purchase_id` and `package_session_used` columns to the fillable array.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TechSpec "Integration Points - Appointment / DailyServiceEntry Integration"
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- `store()` MUST call `PackageService::getActivePurchaseForCustomer($customer)` after appointment is created
- If an active purchase is found, response MUST include `package_suggestion` object: `{purchase_id, template_name, sessions_remaining}`
- If no active purchase, response includes `package_suggestion: null`
- The `package_purchase_id` and `package_session_used` fields MUST be added to `Appointment` fillable array
- Decision to USE or DECLINE the package is handled separately via `POST /api/customers/{id}/use-package` (task 12) — store() does NOT auto-apply
- The suggestion logic is purely informational — it does NOT modify any data
</requirements>

## Subtasks
- [x] 10.1 Read `app/Http/Controllers/Api/AppointmentController.php` to understand current store method
- [x] 10.2 Add `package_purchase_id` and `package_session_used` to Appointment fillable
- [x] 10.3 Call `PackageService::getActivePurchaseForCustomer()` in store method after appointment creation
- [x] 10.4 Add `package_suggestion` to response JSON
- [x] 10.5 Write feature tests for package suggestion in appointment response

## Implementation Details

See TechSpec "Integration Points - Appointment / DailyServiceEntry Integration" section. Add suggestion to the existing response, do not change the HTTP status code or structure.

### Relevant Files
- `app/Http/Controllers/Api/AppointmentController.php` — controller to modify
- `app/Models/Appointment.php` — model to extend fillable
- `app/Services/PackageService.php` — service being used (task 05)

### Dependent Files
- `resources/js/Pages/Appointments.vue` — will display suggestion modal (task 13)

## Deliverables
- [x] Modified AppointmentController with package suggestion in response
- [x] Modified Appointment model with package fields in fillable
- [x] Feature tests for package suggestion feature

## Tests
- Unit tests: N/A (covered by integration tests)
- Integration tests:
  - [x] POST /api/appointments for customer with active package returns `package_suggestion` with purchase_id, template_name, sessions_remaining
  - [x] POST /api/appointments for customer without package returns `package_suggestion: null`
  - [x] POST /api/appointments for customer with all sessions used returns `package_suggestion: null`
  - [x] Package suggestion returns the purchase with most sessions_remaining when customer has multiple
  - [x] Package suggestion only considers purchases from current organization
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- [x] All tests passing
- [x] Appointment creation includes package suggestion when available