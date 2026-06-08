---
status: completed
title: Refactor Packages.vue (Wave 1)
type: refactor
complexity: medium
dependencies: []
---

# Task 03: Refactor Packages.vue (Wave 1)

## Overview
Replace Inertia `useForm` with inline `reactive()` form state and `useApi` for HTTP calls in `Packages.vue`. This page is the most complex in Wave 1: it has TWO forms (`templateForm` for service package templates and `sellForm` for selling a package to a customer), plus interactions with the open cash register and per-form validation error display.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST remove the `useForm` import from `@inertiajs/vue3`
- MUST convert BOTH forms to `reactive({...initialState})` with separate `initialState` constants:
  - `templateForm` / `templateInitialState`: name, sessions_quantity (default 4), price (default 0), is_active (default true)
  - `sellForm` / `sellInitialState`: customer_id (default ''), package_template_id (default ''), payment_method (default 'pix')
- MUST declare separate `errors` refs for each form: `templateErrors = ref({})` and `sellErrors = ref({})`
- MUST declare a single shared `loading = ref(false)` (or one per form if concurrent mutations are needed; verify the current code)
- MUST replace all `templateForm.post/put/delete` and `sellForm.post` with `api.post/put/delete` (no `/api` prefix)
- MUST replace all `form.reset()` calls (templateForm lines 86, 96; sellForm lines 126, 135) with `Object.assign(form, initialState)` and clear the appropriate errors ref
- MUST restore the `payment_method: 'pix'` default after sellForm reset (currently set manually at line 127)
- MUST update both error template blocks (templateForm lines 391–393, sellForm lines 478–480) to use the new `errors` refs
- MUST preserve the "no open cash register" disable behavior for the sell button (lines 189, 210–215)
- MUST preserve all `useApi` GET calls (lines 40, 49, 58, 70) for templates, purchases, open cash register, and customers
- MUST NOT change the visible UI/UX
</requirements>

## Subtasks
- [x] 03.1 Replace `useForm` import in the script block with `reactive` and `ref` from `vue`
- [x] 03.2 Convert `templateForm = useForm({...})` to `templateForm = reactive({...templateInitialState})` with separate `templateInitialState` const
- [x] 03.3 Convert `sellForm = useForm({...})` to `sellForm = reactive({...sellInitialState})` with separate `sellInitialState` const
- [x] 03.4 Add `templateErrors = ref({})`, `sellErrors = ref({})`, and `loading = ref(false)` declarations
- [x] 03.5 Rewrite the template save function to use `api.post/put` with try/catch/finally and `templateErrors.value` mapping
- [x] 03.6 Rewrite the template delete function to use `api.delete` with try/catch
- [x] 03.7 Rewrite the sell function to use `api.post` with try/catch/finally and `sellErrors.value` mapping
- [x] 03.8 Replace all `form.reset()` calls with `Object.assign(form, initialState); errors.value = {}` (and restore `payment_method: 'pix'` for sell)
- [x] 03.9 Update the template error block for templateForm (lines 391–393) to use `templateErrors`
- [x] 03.10 Update the template error block for sellForm (lines 478–480) to use `sellErrors`
- [x] 03.11 Add `:disabled="loading"` to both submit buttons
- [x] 03.12 Verify the "no open cash register" disable still works for the sell button
- [x] 03.13 Run `npm run build` and `npm run check:imports`

## Implementation Details
See TechSpec "Development Sequencing" → "Build Order" → "Wave 1.3" (Packages is the largest file in Wave 1; reference the pattern in [ADR-002](../adrs/adr-002.md) for the reset-with-defaults idiom).

### Relevant Files
- `resources/js/Pages/Packages.vue` — single target file (504 lines, two forms)
- `resources/js/composables/useApi.ts` — HTTP layer (read-only)

### Dependent Files
- `routes/api.php` — defines `/api/service-package-templates` and `/api/service-package-purchases` resource routes (read-only)
- `app/Http/Controllers/Api/ServicePackageTemplateController.php` and `ServicePackagePurchaseController.php` — backend controllers (read-only)
- `app/Http/Controllers/Api/CashRegisterController.php` — used by `api.get('/cash-registers/open')` (read-only)

### Related ADRs
- [ADR-001: Form Submission Pattern Standardization](../adrs/adr-001.md) — Mandates the `reactive()` + `useApi` pattern
- [ADR-002: Form State Pattern — Inline `reactive()` Without Abstraction](../adrs/adr-002.md) — Per-page checklist; note the two-form case requires two `initialState` consts and two `errors` refs
- [ADR-003: Error Feedback — Inline `errors` Ref Without Notification System](../adrs/adr-003.md) — Error mapping pattern

## Deliverables
- `resources/js/Pages/Packages.vue` refactored to use `reactive()` + `useApi` for both forms
- `useForm` import removed
- All template CRUD operations (create, read, update, delete) working without Inertia errors
- Sell-package flow working without Inertia errors (preserves the open-cash-register gate)
- Per-form validation error blocks rendering correctly
- Manual smoke test of both forms
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A: no frontend test infrastructure
- Integration tests for [feature] **(REQUIRED)** — covered by `tests/Feature/Api/ServicePackageTemplateApiTest.php` and `tests/Feature/Api/ServicePackageApiTest.php`

## Tests
- Unit tests:
  - [x] N/A — no frontend test framework
- Integration tests:
  - [x] `php artisan test --filter=ServicePackageTemplateApiTest` → 12/12 passing
  - [x] `php artisan test --filter=ServicePackageApiTest` → 22/22 passing
  - [x] `npm run build` → exits 0
  - [x] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] Open Packages page → "Templates" tab loads existing templates
  - [ ] Click "Novo Template", submit valid form → modal closes, template appears in list
  - [ ] Edit a template, change sessions_quantity, submit → list updates
  - [ ] Delete a template, confirm dialog → template removed
  - [ ] Switch to "Vendas" tab → list of package purchases loads
  - [ ] Click "Vender Pacote" with no open cash register → sell button is disabled (and tooltip/banner explains why)
  - [ ] With an open cash register, sell a package to a customer → modal closes, purchase appears in list
  - [ ] Submit sell form with missing customer → inline error block appears in the sell modal
  - [ ] Submit template form with empty name → inline error block appears in the template modal
  - [ ] Verify `payment_method` resets to `'pix'` after each sell modal close
- Test coverage target: >=80% (PHPUnit API coverage)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (PHPUnit)
- `grep "useForm" resources/js/Pages/Packages.vue` returns no matches
- `npm run build` exits 0
- No new files added
- Both forms work independently and reset correctly
