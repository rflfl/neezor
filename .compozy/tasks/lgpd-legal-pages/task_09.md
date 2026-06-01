---
status: completed
title: "ReconsentController + API Route"
type: backend
complexity: low
dependencies:
  - task_08
---

# Task 09: ReconsentController + API Route

## Overview

Creates the API controller and route to handle re-consent submissions. When a user accepts updated terms through the banner or overlay, this endpoint records the new consent in `consent_logs`, updates the session flag, and returns a JSON response.

<critical>

- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>

- MUST create `ReconsentController` with a `store()` method
- MUST call `LegalService::recordConsent()` to create new consent entries
- MUST use current request IP and user agent for the consent record
- MUST return JSON response with success: true on success
- MUST return 401 if user is not authenticated
- MUST register the route `POST /api/consent/reconsent` in `routes/api.php`
- MUST protect the route with `auth` middleware

</requirements>

## Subtasks

- [x] 09.1 Create `ReconsentController` with `store()` method
- [x] 09.2 Register `POST /api/consent/reconsent` in `routes/api.php` with auth middleware
- [x] 09.3 Write integration tests for the reconsent endpoint

## Implementation Details

See TechSpec "API Endpoints" section. The controller is simple — it calls `LegalService::recordConsent()` and returns a success response. Organization ID is null (known gap in registration).

### Relevant Files

- `app/Http/Controllers/Api/` — directory for API controllers
- `app/Http/Controllers/Api/CustomerController.php` — existing API controller pattern
- `app/Services/LegalService.php` — created in task_02
- `routes/api.php` — where to register the new route

### Dependent Files

- `app/Services/LegalService.php` — created in task_02, provides recordConsent()
- `resources/js/Components/AppReconsentBanner.vue` — created in task_07, calls this endpoint

### Related ADRs

- [ADR-007: Re-consent flow implementation](../adrs/adr-007.md) — defines the endpoint

## Deliverables

- `app/Http/Controllers/Api/ReconsentController.php`
- Registered route in `routes/api.php`
- Integration tests for the reconsent endpoint

## Tests

- Integration tests:
  - [ ] POST /api/consent/reconsent with authenticated user creates two consent_logs entries
  - [ ] POST /api/consent/reconsent with authenticated user returns {success: true}
  - [ ] POST /api/consent/reconsent without authentication returns 401
  - [ ] Consent logs created with correct current version
  - [ ] Consent logs created with non-null ip_address and user_agent
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- Endpoint correctly records new consent on re-acceptance
- Route registered and accessible
- All tests passing
