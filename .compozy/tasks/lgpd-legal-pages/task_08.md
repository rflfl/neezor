---
status: completed
title: EnsureReconsentMiddleware
type: backend
complexity: medium
dependencies:
  - task_06
---

# Task 08: EnsureReconsentMiddleware

## Overview

Creates the server-side enforcement layer for the re-consent flow. This middleware runs after `TenantMiddleware` and blocks users from accessing any page when they have not accepted updated terms and the grace period has expired. It redirects them to the `/consent-required` Inertia page, preventing JavaScript-based bypass of the Vue-only banner.

<critical>

- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>

- MUST create `EnsureReconsentMiddleware` in `app/Http/Middleware/`
- MUST run after `TenantMiddleware` in the `auth.web` pipeline (via `bootstrap/app.php`)
- MUST check `LegalService::userNeedsReconsent()` for authenticated users
- MUST compare reconsent_deadline against current date — if deadline passed, redirect to `/consent-required`
- MUST allow request to proceed if user does not need reconsent
- MUST allow unauthenticated requests to proceed without checking
- MUST NOT run on API routes (only web routes)
- MUST store blocking state in session/cache to avoid DB query on every request

</requirements>

## Subtasks

- [ ] 08.1 Create `EnsureReconsentMiddleware` checking reconsent status
- [ ] 08.2 Register middleware in `bootstrap/app.php` in the `auth.web` group after TenantMiddleware
- [ ] 08.3 Add route for `/consent-required` Inertia page in `routes/web.php`
- [ ] 08.4 Write integration tests verifying middleware behavior

## Implementation Details

See TechSpec "Component Overview — EnsureReconsentMiddleware" and "ADR-007". The middleware should use session cache for the reconsent status to avoid querying the database on every request. Falls back to DB if cache unavailable.

### Relevant Files

- `app/Http/Middleware/TenantMiddleware.php` — existing middleware to chain after
- `app/Services/LegalService.php` — created in task_02
- `bootstrap/app.php` — middleware registration (Laravel 11 style)
- `routes/web.php` — route for /consent-required

### Dependent Files

- `app/Services/LegalService.php` — created in task_02, provides userNeedsReconsent()
- `app/Http/Middleware/HandleInertiaRequests.php` — provides reconsent_deadline in props (task_06)
- `resources/js/Pages/ConsentRequired.vue` — created in task_07, rendered by this middleware

### Related ADRs

- [ADR-007: Re-consent flow implementation](../adrs/adr-007.md) — defines the middleware role

## Deliverables

- `app/Http/Middleware/EnsureReconsentMiddleware.php`
- Updated `bootstrap/app.php` with middleware registered
- Route for `/consent-required` in `routes/web.php`
- Integration tests verifying redirect behavior

## Tests

- Integration tests:
  - [ ] Authenticated user with needs_reconsent=true and expired deadline is redirected to /consent-required
  - [ ] Authenticated user with needs_reconsent=false proceeds to requested page
  - [ ] Authenticated user with needs_reconsent=true but before deadline proceeds to requested page
  - [ ] Unauthenticated user proceeds to requested page without middleware error
  - [ ] GET /consent-required renders the ConsentRequired page
  - [ ] Middleware does not interfere with API routes
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- Middleware correctly identifies users who need to reaccept and blocks them
- Middleware allows users with current consent to proceed
- All tests passing
