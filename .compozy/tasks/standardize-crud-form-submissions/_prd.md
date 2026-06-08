# PRD-001: Standardize CRUD Form Submissions

## Overview

Five CRUD pages in the Neezor application (Customers, Services, Packages, MyData, ConsentRequired) throw "All Inertia requests must receive a valid Inertia response, however a plain JSON response was received" errors when users submit forms. The cause is that these pages use Inertia's `useForm` to submit to API endpoints, which return plain JSON. Six other pages (Professionals, Appointments, CashTransactions, CashRegister, DailyEntries, Reports) use a hybrid pattern that works but introduces inconsistency: `useForm` for state and `useApi` for HTTP.

This initiative unifies all 11 business CRUD pages under a single, consistent pattern: `reactive()` for form state, `useApi` for HTTP submissions. The result is zero runtime errors, one maintainable pattern, and no unnecessary Inertia dependency in business CRUD code.

**Who it is for:**
- End users (salon admins, receptionists, professionals) who experience form submission failures
- The development team, which must currently understand and support two patterns

**Why it is valuable:**
- Eliminates a class of runtime errors that block core workflows (customer registration, appointment creation, service entry)
- Reduces maintenance burden by collapsing two patterns into one
- Removes a confusing legacy dependency (`useForm`) from business CRUD code

## Goals

- Eliminate "All Inertia requests must receive a valid Inertia response" errors across all 5 buggy pages
- Unify form submission pattern across all 11 business CRUD pages
- Remove `useForm` import from all business CRUD pages
- Zero regression in existing functionality (verified via the existing test suite)
- No visible UI/UX changes to end users

## User Stories

- As a salon admin, I want to register new customers without seeing error messages, so that I can manage my client base efficiently
- As a receptionist, I want to create appointments and service entries without interruption, so that the salon workflow is not disrupted
- As a professional, I want to update my profile data without errors, so that my information is accurate
- As a developer, I want a single consistent form submission pattern across the entire codebase, so that maintenance is predictable
- As a user reviewing the privacy policy, I want my consent re-submission to succeed, so that I can continue using the application

## Core Features

1. **Form state migration**: Replace `useForm({...})` with Vue `reactive({...})` across all 11 pages. Forms keep their existing fields and validation rules.
2. **HTTP call migration**: Replace `form.post/put/delete('/api/...')` with `await api.post/put/delete('...', form)` across all 11 pages. The `useApi` composable handles the `/api` baseURL automatically.
3. **Error handling**: Wrap every mutation in try/catch and surface failures to the user with a notification (toast or alert) consistent with existing patterns.
4. **Cleanup**: Remove unused `useForm` imports; remove `@inertiajs/vue3` dependency from business CRUD pages where `router` is not used for navigation.
5. **Loading state**: Where pages currently rely on Inertia's `form.processing`, replace with a local `loading` ref to keep the same UX (disabled submit button, spinner).

## User Experience

End users see **zero visible changes** in the happy path. All forms behave identically: user fills the form, clicks submit, the form closes on success and the list refreshes.

In the error path, users now see a clear notification (toast or alert) instead of an unhandled Inertia error page. This is an improvement, not a regression.

Accessibility is preserved: all form fields keep their labels, required attributes, and input types. No keyboard or screen-reader flows change.

## High-Level Technical Constraints

- All 11 affected pages must continue to pass the existing 97 PHPUnit tests
- The `useApi` composable is the single HTTP layer — no new HTTP utilities are introduced
- The `useForm` import must be removed from all 11 pages
- No backend changes — controllers and routes remain untouched
- The migration must not introduce new dependencies

## Non-Goals (Out of Scope)

- No changes to auth pages (Login, Register, Password Reset) — they correctly use Inertia web routes
- No changes to Profile/Settings pages — they correctly use Inertia web routes
- No changes to the `useApi` composable itself
- No API endpoint changes — controllers remain as-is
- No UI redesign or component refactoring
- No new tests — the existing 97 tests already cover the expected behavior
- No introduction of a global notification system — reuse whatever pattern is already in the codebase

## Phased Rollout Plan

### Single Delivery (all 11 pages in one cycle)

**Week 1 — Bug fix wave (5 pages):**
- Customers
- Services
- Packages (two forms: templateForm, sellForm)
- MyData
- ConsentRequired (uses `router.post` instead of `form.post`)

**Week 2 — Standardization wave (6 pages):**
- Professionals
- Appointments
- CashTransactions
- CashRegister
- DailyEntries
- Reports

**Verification:**
- Run the full PHPUnit test suite (`composer run test`) after each wave — expect 97/97 passing
- Manual smoke test on all 11 affected forms
- Code review enforces that no `useForm` import remains in business CRUD pages

**Success criteria to close:**
- All 97 tests pass
- All 11 pages submit forms without Inertia errors (verified manually)
- `useForm` is not imported in any of the 11 pages

## Success Metrics

- **Zero** new runtime errors in Sentry/browser console related to Inertia response mismatches
- **100%** of business CRUD pages using `reactive()` + `useApi` (11/11)
- **Zero** `useForm` imports remaining in business CRUD pages
- **97/97** PHPUnit tests passing after the refactor
- **Zero** regression reports from manual smoke testing

## Risks and Mitigations

- **Regression in 6 working pages**: The pages currently work. Refactoring them introduces risk. Mitigation: the existing PHPUnit test suite covers these flows; manual smoke test on all 11 forms before closing the work.
- **Missed error handling**: Every API call must be wrapped in try/catch with user feedback. Mitigation: code review explicitly checks for try/catch on every `api.*` call.
- **`router.post` on ConsentRequired**: This page uses `router.post('/api/consent/reconsent')` instead of `form.post`. It is still buggy for the same reason (Inertia expects a redirect or Inertia page response, gets JSON). Mitigation: replace with `api.post('/consent/reconsent')` using the same `useApi` composable.
- **Inertia processing state**: Some pages may use `form.processing` or `form.wasSuccessful` for loading indicators. Mitigation: during implementation, audit each page and introduce local `loading` refs where needed.
- **form.reset() behavior**: `useForm.reset()` clears all fields. A plain `reactive` object does not. Mitigation: implement a small helper or use `Object.assign(form, initialState)`.

## Architecture Decision Records

- [ADR-001: Form Submission Pattern Standardization](adrs/adr-001.md) — Adopt `reactive()` + `useApi` as the single form submission pattern across all 11 business CRUD pages

## Open Questions

- Should error feedback use a global toast/notification system (if one exists) or `alert()`/console? (To be verified during implementation by checking the existing notification pattern in the codebase)
- Do any of the 11 pages rely on Inertia's `form.processing` or `form.wasSuccessful` for UI state (loading spinners, disabled buttons)? (To be audited during implementation)
- Is there a `loading` composable or shared pattern already in use, or should each page declare its own local `loading` ref? (To be verified)
