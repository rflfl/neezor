---
status: completed
title: Refactor CashRegister.vue (Wave 2)
type: refactor
complexity: medium
dependencies:
  - task_07
---

# Task 10: Refactor CashRegister.vue (Wave 2)

## Overview
Drop the residual `useForm` dependency from `CashRegister.vue` and use plain `reactive()` for form state, `ref({})` for errors, and `ref(false)` for loading. The HTTP layer is already correct. This page is unique among the 11: it has a single shared form (`form`) used by TWO different modals (open cash register and close cash register) and uses per-field error rendering instead of the generic `v-for` block.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST remove the `useForm` import from `@inertiajs/vue3`
- MUST convert `useForm({...})` to `reactive({...initialState})` with a separate `initialState` const (fields: opening_amount, closing_amount, closing_note)
- MUST declare `const errors = ref<Record<string, string[]>>({})` and `const loading = ref(false)`
- MUST keep all existing `api.*` calls (GET, POST, PUT) — the HTTP path is already correct
- MUST replace individual field reads (e.g. `form.opening_amount`, `form.closing_amount`, `form.closing_note` in the save handlers at lines 50, 64–67) with the spread `{ ...form }` or keep the individual reads — the existing pattern of individual reads is acceptable since `reactive` supports field access
- MUST replace `form.setError(e.response.data.errors)` (lines 56, 75) with `errors.value = e.response?.data?.errors || {}`
- MUST replace `form.reset()` calls (lines 52, 69) with `Object.assign(form, initialState); errors.value = {}`
- MUST preserve the per-field error rendering (line 236: `form.errors.opening_amount`; lines 273–275: `form.errors.closing_amount || form.errors.status`) and update to use `errors` instead of `form.errors`
- MUST preserve the single-form / two-modal structure (open modal lines 227–243, close modal lines 246–282)
- MUST NOT change the visible UI/UX
- SHOULD verify the validation behavior: `opening_amount` required when opening, `closing_amount` required when closing
</requirements>

## Subtasks
- [x] 10.1 Remove `useForm` import from `@inertiajs/vue3`
- [x] 10.2 Convert `useForm({...})` to `reactive({...initialState})` with separate `initialState` const (defaults: opening_amount=0, closing_amount=0, closing_note='')
- [x] 10.3 Add `errors = ref({})` and `loading = ref(false)` declarations
- [x] 10.4 Update `openCashRegister()` and `closeCashRegister()` to use `errors.value` mapping (replace `form.setError`)
- [x] 10.5 Update `openModal()` and `closeModal()` to use `Object.assign(form, initialState); errors.value = {}`
- [x] 10.6 Update the per-field error template (line 236 and lines 273–275) from `form.errors` to `errors`
- [x] 10.7 Add `:disabled="loading"` to both submit buttons (open and close)
- [x] 10.8 Run `npm run build` and `npm run check:imports`

## Implementation Details
See TechSpec "Development Sequencing" → "Build Order" → "Wave 2.4". The per-field error rendering pattern is documented in TechSpec "Impact Analysis" (per-file table for CashRegister). Reference pattern: [ADR-002](../adrs/adr-002.md) § "Implementation Notes".

### Relevant Files
- `resources/js/Pages/CashRegister.vue` — single target file (285 lines)
- `resources/js/composables/useApi.ts` — HTTP layer (read-only)

### Dependent Files
- `routes/api.php` — defines `/api/cash-registers/open`, `/api/cash-registers/{id}`, `/api/cash-transactions` routes (read-only)
- `app/Http/Controllers/Api/CashRegisterController.php` and `CashTransactionController.php` — backend controllers (read-only)

### Related ADRs
- [ADR-001: Form Submission Pattern Standardization](../adrs/adr-001.md) — Mandates the `reactive()` + `useApi` pattern
- [ADR-002: Form State Pattern — Inline `reactive()` Without Abstraction](../adrs/adr-002.md) — Per-page checklist for the refactor
- [ADR-003: Error Feedback — Inline `errors` Ref Without Notification System](../adrs/adr-003.md) — Error mapping pattern in catch block

## Deliverables
- `resources/js/Pages/CashRegister.vue` refactored to use `reactive()` + `useApi`
- `useForm` import removed
- Open cash register flow working
- Close cash register flow working (including the "irreversible" close operation, handled server-side)
- Per-field validation errors rendering correctly
- Submit button disabled state working via `loading` ref
- Manual smoke test of open and close flows
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A: no frontend test infrastructure
- Integration tests for [feature] **(REQUIRED)** — covered by `tests/Feature/Api/CashRegisterApiTest.php`

## Tests
- Unit tests:
  - [ ] N/A — no frontend test framework
- Integration tests:
  - [ ] `php artisan test --filter=CashRegisterApiTest` → 100% passing
  - [ ] `composer run test` → 97/97 passing
  - [ ] `npm run build` → exits 0
  - [ ] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] Open CashRegister page → shows closed state, "Abrir Caixa" button visible
  - [ ] Click "Abrir Caixa", enter opening amount, submit → page shows open cash register with expected amount
  - [ ] Click "Fechar Caixa", enter closing amount and note, confirm → page shows closed state
  - [ ] Try to open with negative amount → per-field error appears under `opening_amount`
  - [ ] Try to close with missing `closing_amount` → per-field error appears
  - [ ] Verify the open modal does not show `closing_amount` or `closing_note` fields (and vice versa for the close modal)
  - [ ] Verify `form` resets after each open/close (next open starts with `opening_amount = 0`)
- Test coverage target: >=80% (PHPUnit API coverage)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (PHPUnit)
- `grep "useForm" resources/js/Pages/CashRegister.vue` returns no matches
- `npm run build` exits 0
- No new files added
- Open and close flows work end-to-end
