---
status: completed
title: "AppReconsentBanner Vue Component + ConsentRequired Page"
type: frontend
complexity: medium
dependencies:
  - task_06
---

# Task 07: AppReconsentBanner Vue Component + ConsentRequired Page

## Overview

Creates a reusable Vue banner component that shows a dismissible notification during the 7-day grace period and a full-page overlay when the deadline has passed, plus a dedicated `/consent-required` Inertia page for the blocking state. This component is mounted globally in AppLayout to appear on every authenticated page.

<critical>

- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>

- MUST create `AppReconsentBanner.vue` component that reads `$page.props.auth.user.needs_reconsent`
- MUST show sticky banner at top of page when grace period is active (needs_reconsent is true but deadline not passed)
- MUST show full-page overlay blocking all interaction when deadline is passed
- MUST include "Revisar mudanças" link (opens terms page in new tab) and "Aceitar" button
- MUST POST to `/api/consent/reconsent` on "Aceitar" click and handle success/failure
- MUST mount the component in `AppLayout.vue` so it appears on all authenticated pages
- MUST create `ConsentRequired.vue` page rendered by `EnsureReconsentMiddleware` (registered in task_08)
- MUST follow existing Vue component patterns (script setup, useForm, Tailwind styling)
- MUST use Portuguese text for all labels

</requirements>

## Subtasks

- [x] 07.1 Create `resources/js/Components/AppReconsentBanner.vue` with banner and overlay states
- [x] 07.2 Create `resources/js/Pages/ConsentRequired.vue` as the blocking page
- [x] 07.3 Mount `AppReconsentBanner` in `resources/js/Layouts/AppLayout.vue`
- [x] 07.4 Add POST to `/api/consent/reconsent` with loading/success/error states
- [x] 07.5 Write integration tests verifying banner and overlay behavior

## Implementation Details

See TechSpec "Component Overview — AppReconsentBanner.vue" and "User Experience — Re-consent flow". The component should use `useForm` from Inertia for the POST request.

### Relevant Files

- `resources/js/Layouts/AppLayout.vue` — where the banner will be mounted
- `resources/js/Components/AppReconsentBanner.vue` — new component to create
- `resources/js/Pages/ConsentRequired.vue` — new page to create
- `resources/js/composables/useApi.js` — existing API composable for POST request

### Dependent Files

- `app/Http/Middleware/HandleInertiaRequests.php` — provides needs_reconsent prop (task_06)
- `app/Http/Controllers/ReconsentController.php` — handles POST /api/consent/reconsent (task_09)
- `bootstrap/app.php` — where EnsureReconsentMiddleware will be registered (task_08)

### Related ADRs

- [ADR-007: Re-consent flow implementation](../adrs/adr-007.md) — defines the Vue+middleware dual approach

## Deliverables

- `resources/js/Components/AppReconsentBanner.vue` with banner and overlay
- `resources/js/Pages/ConsentRequired.vue` for blocking state
- Modified `AppLayout.vue` mounting the banner component globally
- Integration tests verifying banner visibility and POST behavior

## Tests

- Integration tests:
  - [ ] User with needs_reconsent=true sees sticky banner on dashboard
  - [ ] User with needs_reconsent=false sees no banner
  - [ ] Clicking "Aceitar" POSTs to /api/consent/reconsent
  - [ ] Successful reconsent hides banner and reloads page
  - [ ] Failed reconsent shows error message
  - [ ] "Revisar mudanças" opens /terms-of-service in new tab
  - [ ] Full-page overlay blocks page interaction when deadline passed
  - [ ] ConsentRequired page renders correctly
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- Banner appears on all authenticated pages when needs_reconsent=true
- Overlay blocks interaction when deadline passed
- POST to reconsent endpoint works correctly
- All tests passing
