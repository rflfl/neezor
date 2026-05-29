---
status: completed
title: UsePackageSessionController
type: backend
complexity: medium
dependencies:
  - task_05
  - task_08
---

# UsePackageSessionController

## Overview

Create the controller that handles the confirmation of package session usage. After a receptionist confirms the package suggestion in the frontend, this endpoint is called to decrement the session counter and create the usage history record.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- `use(UsePackageSessionRequest, Customer $customer)` MUST: (1) validate request, (2) load the purchase by purchase_id, (3) call `PackageService::useSession()`, (4) update the `appointment_id` or `daily_entry_id` on the usage record with the provided IDs, (5) return 200 with updated purchase info
- If `sessions_remaining` is 0, return 422 with message "Sem sessões disponíveis neste pacote"
- If purchase belongs to different organization, return 404 (via global scope)
- Policy: both admin and attendant can call this endpoint (recepcionistas need to confirm usage)
- Only `package_session_used` is set to true — no value is recorded in the cash register (revenue was already recorded at sale time)
</requirements>

## Subtasks
- [x] 12.1 Create `app/Http/Controllers/Api/UsePackageSessionController.php`
- [x] 12.2 Implement `use()` method with validation and PackageService call
- [x] 12.3 Handle case where sessions_remaining is 0
- [x] 12.4 Write feature tests for session use confirmation

## Implementation Details

See TechSpec "Feature 3: Package Usage at Scheduling" section. This endpoint is called by the frontend AFTER the appointment/entry is already created and the receptionist confirmed the package suggestion.

### Relevant Files
- `app/Http/Controllers/Api/AppointmentController.php` — reference for policy pattern
- `app/Services/PackageService.php` — service being used (task 05)
- `app/Http/Requests/UsePackageSessionRequest.php` — request being used (task 04)

### Dependent Files
- `resources/js/Pages/Appointments.vue` — frontend that calls this endpoint (task 13)
- `resources/js/Pages/DailyEntries.vue` — frontend that calls this endpoint (task 13)

## Deliverables
- UsePackageSessionController with session use confirmation
- Feature tests for session use flow

## Tests
- Unit tests: N/A (covered by integration tests)
- Integration tests:
  - [x] POST /api/customers/{id}/use-package with valid purchase decrements sessions_remaining
  - [x] POST /api/customers/{id}/use-package creates ServicePackageUsage record
  - [x] POST /api/customers/{id}/use-package returns 422 when sessions_remaining is 0
  - [x] POST /api/customers/{id}/use-package returns 404 for purchase from other organization
  - [x] POST /api/customers/{id}/use-package links usage to appointment_id when provided
  - [x] POST /api/customers/{id}/use-package links usage to daily_entry_id when provided
  - [x] Response includes updated purchase with new sessions_remaining
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- [x] All tests passing
- [x] Package session use correctly decrements counter and creates history