---
status: completed
title: "Hook Consent Logging on Registration"
type: backend
complexity: low
dependencies:
  - task_02
---

# Task 04: Hook Consent Logging on Registration

## Overview

Modifies `CreateNewUser` to call `LegalService::recordConsent()` immediately after the user is created. This ensures every new registration creates two `consent_logs` entries (one for terms, one for privacy policy) with version, IP address, and user agent for LGPD Art. 8º compliance.

<critical>

- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>

- MUST call `LegalService::recordConsent()` after `User::create()` succeeds
- MUST pass the created User instance, null organization_id (org creation is a separate known gap), and the Request instance
- MUST use Laravel's `request()` helper to get the current request for IP and user agent
- MUST NOT modify the validation logic
- MUST ensure consent recording does not break the registration flow if it fails (wrap in try/catch or use queue for non-critical logging)
- MUST update the existing RegistrationTest to verify consent_logs entries are created

</requirements>

## Subtasks

- [x] 04.1 Inject `LegalService` into `CreateNewUser` via constructor or method parameter
- [x] 04.2 Add `LegalService::recordConsent()` call after successful `User::create()`
- [x] 04.3 Update RegistrationTest to assert two consent_logs rows are created on registration
- [x] 04.4 Verify registration flow still works end-to-end

## Implementation Details

The `CreateNewUser` action currently returns the user directly after creation. Add the consent recording call before the return statement. Use `request()` helper for IP/user agent.

### Relevant Files

- `app/Actions/Fortify/CreateNewUser.php` — existing registration action to modify
- `app/Services/LegalService.php` — created in task_02
- `app/Providers/FortifyServiceProvider.php` — shows how Fortify resolves actions

### Dependent Files

- `app/Services/LegalService.php` — created in task_02, provides recordConsent() method

### Related ADRs

- [ADR-005: Consent logging data model](../adrs/adr-005.md) — defines what recordConsent() must store

## Deliverables

- Modified `CreateNewUser.php` with consent logging hook
- Updated `RegistrationTest.php` asserting consent_logs entries on successful registration

## Tests

- Unit tests:
  - [x] LegalService::recordConsent() is called after user creation
  - [x] Consent recording failure does not prevent user creation (graceful degradation)
- Integration tests:
  - [x] POST /register with valid data creates two consent_logs rows (terms + policy)
  - [x] POST /register creates consent_logs with correct user_id
  - [x] POST /register creates consent_logs with current version from Config
  - [x] POST /register creates consent_logs with non-null ip_address
  - [x] POST /register creates consent_logs with non-null user_agent
  - [x] POST /register creates consent_logs with accepted_at timestamp
  - [x] RegistrationTest existing test still passes
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- New user registration creates two consent_logs entries automatically
- Registration flow completes successfully even if consent logging fails
- RegistrationTest passes with new assertions
- Test coverage >=80%
