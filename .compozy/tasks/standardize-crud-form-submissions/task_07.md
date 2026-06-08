---
status: completed
title: Refactor Professionals.vue (Wave 2)
type: refactor
complexity: low
dependencies:
  - task_06
---

# Task 07: Refactor Professionals.vue (Wave 2)

## Overview
Drop the residual `useForm` dependency from `Professionals.vue` and use plain `reactive()` for form state, `ref({})` for errors, and `ref(false)` for loading. The HTTP layer is already correct (`useApi.put/post/delete` is used), so this is a state-management refactor only. This page serves as the reference pattern for the remaining 5 Wave 2 pages (Appointments, CashTransactions, CashRegister, DailyEntries, Reports).

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST remove the `useForm` import from `@inertiajs/vue3`
- MUST convert `useForm({...})` to `reactive({...initialState})` with a separate `initialState` const
- MUST declare `const errors = ref<Record<string, string[]>>({})` and `const loading = ref(false)`
- MUST keep all existing `api.put/post/delete` calls (HTTP path is already correct)
- MUST replace `form.data()` calls (lines 71, 73) with `{ ...form }` (spread the reactive object to a plain object)
- MUST replace `form.setError(e.response.data.errors)` (line 79) with `errors.value = e.response?.data?.errors || {}`
- MUST replace `form.reset()` calls (lines 55, 65) with `Object.assign(form, initialState); errors.value = {}` AND restore the `default_commission_percentage: 40, active: true` defaults (currently set manually at lines 56–57)
- MUST update the template error block (lines 227–229) to use `errors` instead of `form.errors`
- MUST bind `:disabled="loading"` on the submit button
- MUST NOT change the visible UI/UX
- SHOULD follow the same pattern that Wave 1 established (see [ADR-002](../adrs/adr-002.md) § "Implementation Notes")
</requirements>

## Subtasks
- [x] 07.1 Remove `useForm` import from `@inertiajs/vue3` (no other Inertia features are used in this file)
- [x] 07.2 Convert `useForm({...})` to `reactive({...initialState})` with separate `initialState` const (defaults: name='', phone='', email='', default_commission_percentage=40, active=true)
- [x] 07.3 Add `errors = ref({})` and `loading = ref(false)` declarations
- [x] 07.4 Update `saveProfessional()` to use `{ ...form }` instead of `form.data()` and `errors.value` instead of `form.setError(...)`
- [x] 07.5 Update `openModal(null)` and `closeModal()` to use `Object.assign(form, initialState); errors.value = {}` and restore the commission/active defaults
- [x] 07.6 Update the template error block (lines 227–229) from `form.errors` to `errors`
- [x] 07.7 Add `:disabled="loading"` to the submit button
- [x] 07.8 Run `npm run build` and `npm run check:imports`

## Implementation Details
See TechSpec "Development Sequencing" → "Build Order" → "Wave 2.1" (Professionals is the reference page for Wave 2). The refactor follows the same checklist as Wave 1, except the HTTP layer is already correct.

### Relevant Files
- `resources/js/Pages/Professionals.vue` — single target file (244 lines)
- `resources/js/composables/useApi.ts` — HTTP layer (read-only)
- `resources/js/composables/useMask.ts` — `maskPhone` helper (used for phone field)

### Dependent Files
- `routes/api.php` — defines `/api/professionals` resource routes (read-only)
- `app/Http/Controllers/Api/ProfessionalController.php` — backend controller (read-only)

### Related ADRs
- [ADR-001: Form Submission Pattern Standardization](../adrs/adr-001.md) — Mandates the `reactive()` + `useApi` pattern
- [ADR-002: Form State Pattern — Inline `reactive()` Without Abstraction](../adrs/adr-002.md) — Per-page checklist for the refactor
- [ADR-003: Error Feedback — Inline `errors` Ref Without Notification System](../adrs/adr-003.md) — Error mapping pattern in catch block

## Deliverables
- `resources/js/Pages/Professionals.vue` refactored to use `reactive()` + `useApi`
- `useForm` import removed
- All four CRUD operations continue to work
- Validation errors surface inline in the form
- Submit button disabled state working via `loading` ref
- This page serves as the reference for the other 5 Wave 2 pages
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A: no frontend test infrastructure
- Integration tests for [feature] **(REQUIRED)** — covered by the broader PHPUnit suite (no `ProfessionalApiTest` exists; covered by other API tests)

## Tests
- Unit tests:
  - [ ] N/A — no frontend test framework
- Integration tests:
  - [ ] `composer run test` → 97/97 passing
  - [ ] `npm run build` → exits 0
  - [ ] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] Open Professionals page, click "Novo Profissional", submit valid form → modal closes, list refreshes
  - [ ] Edit a professional, change commission percentage, submit → list updates
  - [ ] Delete a professional, confirm dialog → professional removed
  - [ ] Submit with empty name → inline error block appears
  - [ ] Verify `default_commission_percentage` resets to 40 and `active` to `true` after each create/edit
  - [ ] Verify submit button is disabled while the request is in flight
- Test coverage target: >=80% (PHPUnit API coverage)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (PHPUnit)
- `grep "useForm" resources/js/Pages/Professionals.vue` returns no matches
- `npm run build` exits 0
- No new files added
- The refactor matches the pattern established in Wave 1
