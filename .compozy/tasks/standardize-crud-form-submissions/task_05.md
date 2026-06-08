---
status: completed
title: Refactor ConsentRequired.vue (Wave 1)
type: refactor
complexity: low
dependencies: []
---

# Task 05: Refactor ConsentRequired.vue (Wave 1)

## Overview
Replace `router.post('/api/consent/reconsent')` (which sends the `X-Inertia` header and triggers the same "All Inertia requests" error) with `api.post('/consent/reconsent')` from the `useApi` composable. This page is the only one of the 11 that does not use `useForm`; it already uses local `isSubmitting`, `showSuccess`, and `showError` refs, so the refactor is minimal — only the HTTP call needs to change.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add `import { useApi } from '@/composables/useApi';` to the script block
- MUST replace `router.post('/api/consent/reconsent', {}, { onSuccess, onError })` (line 27) with `await api.post('/consent/reconsent')` wrapped in try/catch/finally with `isSubmitting.value`
- MUST keep the existing `isSubmitting`, `showSuccess`, `showError` local refs (no replacement with `loading`/`errors` — this page has its own UI flow with success/error banners)
- MUST keep the `setTimeout(() => router.visit('/dashboard'), 1000)` navigation after successful re-consent
- MUST keep the `usePage` import (line 8) for reading `auth.user.needs_reconsent` and `auth.user.reconsent_deadline`
- MUST keep the `Link` import (used in template, if present)
- MUST remove the `router` import from `@inertiajs/vue3` IF `router.post` is the only usage; keep it if `router.visit` is used elsewhere
- MUST NOT change the visible UI/UX (success banner, error banner, deadline display, consent form)
</requirements>

## Subtasks
- [x] 05.1 Add `useApi` import from `@/composables/useApi`
- [x] 05.2 Instantiate `const api = useApi();` at the top of the script
- [x] 05.3 Replace `router.post('/api/consent/reconsent', {}, {...})` with `await api.post('/consent/reconsent')` inside a try/catch
- [x] 05.4 Set `isSubmitting.value = true` before the call and `false` in `finally`
- [x] 05.5 Keep the `setTimeout(() => router.visit('/dashboard'), 1000)` after success
- [x] 05.6 Verify whether `router` import is still needed (only if `router.visit` is used); remove if unused
- [x] 05.7 Run `npm run build` and `npm run check:imports`

## Implementation Details
See TechSpec "Development Sequencing" → "Build Order" → "Wave 1.5". This is the lightest refactor in Wave 1: the only Inertia-specific call is `router.post` (line 27). The local `isSubmitting` / `showSuccess` / `showError` refs are a custom UI pattern that must be preserved.

### Relevant Files
- `resources/js/Pages/ConsentRequired.vue` — single target file (90 lines)
- `resources/js/composables/useApi.ts` — HTTP layer (read-only)

### Dependent Files
- `routes/api.php` — defines `/api/consent/reconsent` route (read-only)
- `app/Http/Controllers/Api/ReconsentController.php` — backend controller (read-only)

### Related ADRs
- [ADR-001: Form Submission Pattern Standardization](../adrs/adr-001.md) — Mandates `useApi` for all API calls
- [ADR-002: Form State Pattern — Inline `reactive()` Without Abstraction](../adrs/adr-002.md) — Not directly applicable (page has no `useForm`), but the per-page state pattern is followed (local `isSubmitting` ref)
- [ADR-003: Error Feedback — Inline `errors` Ref Without Notification System](../adrs/adr-003.md) — Not directly applicable; the page uses its own custom success/error banners

## Deliverables
- `resources/js/Pages/ConsentRequired.vue` refactored to use `api.post` for the re-consent submission
- `router.post` removed; `router.visit` retained (used in the success timeout)
- Re-consent flow working without Inertia errors
- Success and error banners still rendering correctly
- Manual smoke test of the re-consent flow
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A: no frontend test infrastructure
- Integration tests for [feature] **(REQUIRED)** — covered by `tests/Feature/Api/ReconsentApiTest.php` (or the broader API regression suite)

## Tests
- Unit tests:
  - [x] N/A — no frontend test framework
- Integration tests:
  - [x] `composer run test` → 353/353 passing (4 skipped, pre-existing)
  - [x] `npm run build` → exits 0
  - [x] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] Log in as a user with `needs_reconsent = true` → redirected to ConsentRequired page
  - [ ] Submit valid re-consent → success banner appears, then automatic redirect to `/dashboard` after 1 second
  - [ ] Verify `isSubmitting` disables the submit button while the request is in flight
  - [ ] Verify the deadline banner shows the `reconsent_deadline` date
  - [ ] (Optional) Submit while server returns 422 → error banner appears (if implemented)
- Test coverage target: >=80% (PHPUnit API coverage)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (PHPUnit)
- `grep "router.post" resources/js/Pages/ConsentRequired.vue` returns no matches
- `npm run build` exits 0
- No new files added
- The re-consent flow works end-to-end without the Inertia response error
