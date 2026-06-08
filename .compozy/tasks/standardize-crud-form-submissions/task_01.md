---
status: completed
title: Refactor Customers.vue (Wave 1)
type: refactor
complexity: low
dependencies: []
---

# Task 01: Refactor Customers.vue (Wave 1)

## Overview
Replace Inertia `useForm` with inline `reactive()` form state and `useApi` for HTTP calls in `Customers.vue`. This fixes the user-blocking "All Inertia requests must receive a valid Inertia response" error when registering new customers. This is the first page in the bug-fix wave and serves as a reference for the other 4 Wave 1 pages.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST remove the `useForm` import from `@inertiajs/vue3` (keep `router` if used elsewhere in the file)
- MUST declare `const form = reactive({...})` with all current fields (name, phone, email, birth_date, notes, active)
- MUST declare `const initialState = {...}` with the same field defaults
- MUST declare `const errors = ref<Record<string, string[]>>({})` and `const loading = ref(false)`
- MUST replace `form.post/put/delete('/api/...')` with `api.post/put/delete('...', { ...form })` (no `/api` prefix)
- MUST wrap mutations in try/catch/finally with `loading.value = true` / `loading.value = false`
- MUST populate `errors.value = e.response?.data?.errors || {}` on 422 responses
- MUST replace `form.reset()` with `Object.assign(form, initialState); errors.value = {}`
- MUST bind `:disabled="loading"` on the submit button
- MUST keep `router.visit('/clientes/${id}')` navigation intact (line 165)
- MUST NOT change the visible UI/UX (template, styling, modal structure)
- SHOULD preserve the existing `form.errors` template block; if the original page had none, no block is added
</requirements>

## Subtasks
- [x] 01.1 Replace `useForm` import in the script block with `reactive` and `ref` from `vue`
- [x] 01.2 Convert `useForm({...})` to `reactive({...initialState})` with a separate `initialState` const
- [x] 01.3 Add `errors = ref({})` and `loading = ref(false)` declarations
- [x] 01.4 Rewrite `saveCustomer()` to use `api.post/put` with try/catch/finally and error mapping
- [x] 01.5 Rewrite `deleteCustomer()` to use `api.delete` with try/catch
- [x] 01.6 Replace all `form.reset()` calls with `Object.assign(form, initialState); errors.value = {}`
- [x] 01.7 Add `:disabled="loading"` to the submit button in the template
- [x] 01.8 Verify `router.visit` on line 165 still works (keep `router` import)
- [x] 01.9 Run `npm run build` to confirm no compile errors
- [x] 01.10 Run `npm run check:imports` to confirm import casing is correct

## Implementation Details
See TechSpec sections "Implementation Design" → "Core Interfaces" and "Development Sequencing" → "Build Order" → "Wave 1". The page-specific refactor pattern is documented in [ADR-002](../adrs/adr-002.md) § "Implementation Notes" checklist.

### Relevant Files
- `resources/js/Pages/Customers.vue` — single target file (247 lines)
- `resources/js/composables/useApi.ts` — HTTP layer (read-only)
- `resources/js/composables/useMask.ts` — `maskPhone` helper (used for the phone field, line 209)

### Dependent Files
- `routes/api.php` — defines `/api/customers` resource routes (read-only; not modified)
- `app/Http/Controllers/Api/CustomerController.php` — backend controller (read-only; not modified)

### Related ADRs
- [ADR-001: Form Submission Pattern Standardization](../adrs/adr-001.md) — Mandates the `reactive()` + `useApi` pattern
- [ADR-002: Form State Pattern — Inline `reactive()` Without Abstraction](../adrs/adr-002.md) — Per-page checklist for the refactor
- [ADR-003: Error Feedback — Inline `errors` Ref Without Notification System](../adrs/adr-003.md) — Error mapping pattern in catch block

## Deliverables
- `resources/js/Pages/Customers.vue` refactored to use `reactive()` + `useApi`
- `useForm` import removed; `router` import retained
- All four CRUD operations (create, read, update, delete) working without Inertia errors
- Manual smoke test confirming create/update/delete flows work in the browser
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A: no frontend test infrastructure exists in the project; covered by manual smoke tests
- Integration tests for [feature] **(REQUIRED)** — covered by existing PHPUnit tests at `tests/Feature/Api/CustomerApiTest.php`

## Tests
- Unit tests:
  - [ ] N/A — no frontend test framework; covered by manual smoke tests
- Integration tests:
  - [ ] `php artisan test --filter=CustomerApiTest` → 100% passing
  - [ ] `npm run build` → exits 0
  - [ ] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] Open Customers page, click "Novo Cliente", submit valid form → modal closes, list refreshes with new customer
  - [ ] Open edit modal on existing customer, change a field, submit → list updates
  - [ ] Click delete on a customer, confirm `confirm()` dialog → customer removed
  - [ ] Submit form with empty required field → inline error block appears (HTML5 `required` attribute may catch this; check both client and server validation)
  - [ ] Submit form with valid data while server is stopped → no crash; `console.error` logged; modal stays open
- Test coverage target: >=80% (PHPUnit API coverage, unchanged)
- All tests must pass

## Success Criteria
- All tests passing (PHPUnit + manual smoke)
- Test coverage >=80% (PHPUnit API)
- `grep "useForm" resources/js/Pages/Customers.vue` returns no matches
- `grep "@inertiajs/vue3" resources/js/Pages/Customers.vue` shows only `router` import (if still used)
- `npm run build` exits 0
- No new files added
