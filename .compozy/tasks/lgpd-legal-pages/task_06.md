---
status: completed
title: "Inject Reconsent Prop into HandleInertiaRequests"
type: backend
complexity: low
dependencies:
  - task_02
---

# Task 06: Inject Reconsent Prop into HandleInertiaRequests

## Overview

Modifies `HandleInertiaRequests` to call `LegalService::userNeedsReconsent()` and inject `needs_reconsent` and `reconsent_deadline` fields into every authenticated user's Inertia page props. This enables the Vue reconsent banner (task_07) and the middleware (task_08) to work correctly.

<critical>

- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>

- MUST inject `needs_reconsent: bool` into `$page.props.auth.user` for all authenticated requests
- MUST inject `reconsent_deadline: ?string` (ISO 8601 date) as the date 7 days from when terms changed
- MUST only call `LegalService::userNeedsReconsent()` when `$request->user()` exists (authenticated requests)
- MUST return false / null for unauthenticated requests without errors
- MUST preserve existing `auth.user` fields (id, name, email) already shared by this middleware

</requirements>

## Subtasks

- [ ] 06.1 Import `LegalService` in `HandleInertiaRequests`
- [ ] 06.2 Add `needs_reconsent` and `reconsent_deadline` to auth.user array when user is authenticated
- [ ] 06.3 Write unit tests for the updated share() method behavior

## Implementation Details

See TechSpec "System Architecture — Component Overview" for the data flow. The middleware should check `LegalService::userNeedsReconsent()` only when user is authenticated.

### Relevant Files

- `app/Http/Middleware/HandleInertiaRequests.php` — existing middleware to modify
- `app/Services/LegalService.php` — created in task_02

### Dependent Files

- `app/Services/LegalService.php` — provides userNeedsReconsent() method
- `resources/js/Layouts/AppLayout.vue` — will read needs_reconsent from props in task_07
- `app/Http/Middleware/EnsureReconsentMiddleware.php` — will also use LegalService in task_08

### Related ADRs

- [ADR-007: Re-consent flow implementation](../adrs/adr-007.md) — defines how props are injected

## Deliverables

- Modified `HandleInertiaRequests.php` with reconsent props injected
- Unit tests for the updated middleware behavior

## Tests

- Unit tests:
  - [ ] Authenticated user with current consent gets `needs_reconsent: false`
  - [ ] Authenticated user with no consent record gets `needs_reconsent: true`
  - [ ] Authenticated user with outdated consent gets `needs_reconsent: true`
  - [ ] Unauthenticated user gets null auth.user without errors
  - [ ] Existing auth.user fields (id, name, email) are still present
  - [ ] reconsent_deadline is null when no reconsent is needed
  - [ ] reconsent_deadline is an ISO 8601 date string when reconsent is needed
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All authenticated page loads include needs_reconsent prop in page props
- Unit tests pass for all prop injection scenarios
- Test coverage >=80%
