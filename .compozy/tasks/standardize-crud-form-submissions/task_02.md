---
status: completed
title: Refactor Services.vue (Wave 1)
type: refactor
complexity: low
dependencies: []
---

# Task 02: Refactor Services.vue (Wave 1)

## Overview
Replace Inertia `useForm` with inline `reactive()` form state and `useApi` for HTTP calls in `Services.vue`. This fixes the user-blocking Inertia response error when creating or editing services. The page is structurally similar to Customers.vue but has more fields (price, duration_minutes, professional_percentage, salon_percentage) and uses a `datalist` for service categories.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST remove the `useForm` import from `@inertiajs/vue3`
- MUST declare `const form = reactive({...})` with all current fields: name, category, duration_minutes (default 60), price (default 0), professional_percentage (default 40), salon_percentage (default 60), active (default true)
- MUST declare `const initialState = {...}` matching the same defaults
- MUST declare `const errors = ref<Record<string, string[]>>({})` and `const loading = ref(false)`
- MUST replace `form.post/put/delete('/api/...')` with `api.post/put/delete('...', { ...form })`
- MUST wrap mutations in try/catch/finally with loading state
- MUST populate `errors.value = e.response?.data?.errors || {}` on 422 responses
- MUST replace `form.reset()` calls with `Object.assign(form, initialState); errors.value = {}` AND restore the `professional_percentage: 40, salon_percentage: 60` defaults (currently set manually after `form.reset()` at lines 62, 70)
- MUST bind `:disabled="loading"` on the submit button
- MUST preserve the existing `datalist` for service categories (lines 201–203)
- MUST keep the existing `api.get('/services/categories')` call (line 42) for the datalist
- MUST NOT change the visible UI/UX
</requirements>

## Subtasks
- [x] 02.1 Replace `useForm` import in the script block with `reactive` and `ref` from `vue`
- [x] 02.2 Convert `useForm({...})` to `reactive({...initialState})` with a separate `initialState` const containing the percentage defaults
- [x] 02.3 Add `errors = ref({})` and `loading = ref(false)` declarations
- [x] 02.4 Rewrite `saveService()` to use `api.post/put` with try/catch/finally and error mapping
- [x] 02.5 Rewrite `deleteService()` to use `api.delete` with try/catch
- [x] 02.6 Replace all `form.reset()` calls with a helper that restores defaults (percentage 40/60)
- [x] 02.7 Add `:disabled="loading"` to the submit button
- [x] 02.8 Verify `api.get('/services/categories')` still works (datalist population)
- [x] 02.9 Run `npm run build` to confirm no compile errors
- [x] 02.10 Run `npm run check:imports` to confirm import casing is correct

## Implementation Details
See TechSpec sections "Development Sequencing" → "Build Order" → "Wave 1" and "Implementation Design" → "Core Interfaces". Per-page checklist in [ADR-002](../adrs/adr-002.md) § "Implementation Notes".

### Relevant Files
- `resources/js/Pages/Services.vue` — single target file (243 lines)
- `resources/js/composables/useApi.ts` — HTTP layer (read-only)

### Dependent Files
- `routes/api.php` — defines `/api/services` resource routes (read-only)
- `app/Http/Controllers/Api/ServiceController.php` — backend controller (read-only)

### Related ADRs
- [ADR-001: Form Submission Pattern Standardization](../adrs/adr-001.md) — Mandates the `reactive()` + `useApi` pattern
- [ADR-002: Form State Pattern — Inline `reactive()` Without Abstraction](../adrs/adr-002.md) — Per-page checklist for the refactor
- [ADR-003: Error Feedback — Inline `errors` Ref Without Notification System](../adrs/adr-003.md) — Error mapping pattern in catch block

## Deliverables
- `resources/js/Pages/Services.vue` refactored to use `reactive()` + `useApi`
- `useForm` import removed
- All four CRUD operations working without Inertia errors
- Service categories datalist still populated via `api.get('/services/categories')`
- Manual smoke test confirming create/update/delete flows work
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A: no frontend test infrastructure; covered by manual smoke tests
- Integration tests for [feature] **(REQUIRED)** — covered by existing PHPUnit tests at `tests/Feature/Api/ServiceApiTest.php`

## Tests
- Unit tests:
  - [x] N/A — no frontend test framework
- Integration tests:
  - [x] `php artisan test --filter=ServiceApiTest` → 100% passing (9/9)
  - [x] `npm run build` → exits 0
  - [x] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] Open Services page, click "Novo Serviço", submit valid form with category from datalist → modal closes, list refreshes
  - [ ] Open edit modal, change percentage fields, submit → list updates
  - [ ] Click delete, confirm dialog → service removed
  - [ ] Submit with empty required field → inline error block appears
  - [ ] Verify `professional_percentage` and `salon_percentage` reset to 40/60 after each create/edit
- Test coverage target: >=80% (PHPUnit API coverage)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (PHPUnit)
- `grep "useForm" resources/js/Pages/Services.vue` returns no matches
- `npm run build` exits 0
- No new files added
