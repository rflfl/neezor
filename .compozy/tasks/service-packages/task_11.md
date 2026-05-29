---
status: completed
title: Extend DailyServiceEntryController with Package Suggestion
type: backend
complexity: medium
dependencies:
  - task_05
  - task_08
---

# Extend DailyServiceEntryController with Package Suggestion

## Overview

Extend the existing `DailyServiceEntryController::store()` method to check for available package sessions when a daily entry is created, mirroring the logic from task 10. Include a `package_suggestion` in the response so the frontend can display a confirmation modal. Also add the `package_purchase_id` and `package_session_used` columns to the fillable array.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TechSpec "Integration Points - Appointment / DailyServiceEntry Integration"
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- `store()` MUST call `PackageService::getActivePurchaseForCustomer($customer)` after entry is created
- If an active purchase is found, response MUST include `package_suggestion` object: `{purchase_id, template_name, sessions_remaining}`
- If no active purchase, response includes `package_suggestion: null`
- The `package_purchase_id` and `package_session_used` fields MUST be added to `DailyServiceEntry` fillable array
- Decision to USE or DECLINE the package is handled separately via `POST /api/customers/{id}/use-package` (task 12)
- The suggestion logic is purely informational — it does NOT modify any data
</requirements>

## Subtasks
- [x] 11.1 Read `app/Http/Controllers/Api/DailyServiceEntryController.php` to understand current store method
- [x] 11.2 Add `package_purchase_id` and `package_session_used` to DailyServiceEntry fillable
- [x] 11.3 Call `PackageService::getActivePurchaseForCustomer()` in store method after entry creation
- [x] 11.4 Add `package_suggestion` to response JSON
- [x] 11.5 Write feature tests for package suggestion in daily entry response

## Implementation Details

Mirror the implementation from task 10. See TechSpec "Integration Points" section.

### Relevant Files
- `app/Http/Controllers/Api/DailyServiceEntryController.php` — controller to modify
- `app/Models/DailyServiceEntry.php` — model to extend fillable
- `app/Services/PackageService.php` — service being used (task 05)

### Dependent Files
- `resources/js/Pages/DailyEntries.vue` — will display suggestion modal (task 13)

## Deliverables
- [x] Modified DailyServiceEntryController with package suggestion in response
- [x] Modified DailyServiceEntry model with package fields in fillable
- [x] Feature tests for package suggestion feature

## Tests
- Unit tests: N/A (covered by integration tests)
- Integration tests:
  - [x] POST /api/daily-service-entries for customer with active package returns `package_suggestion`
  - [x] POST /api/daily-service-entries for customer without package returns `package_suggestion: null`
  - [x] POST /api/daily-service-entries for customer with all sessions used returns `package_suggestion: null`
  - [x] Package suggestion respects current organization only
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- [x] All tests passing
- [x] Daily entry creation includes package suggestion when available