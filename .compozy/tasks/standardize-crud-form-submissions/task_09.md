---
status: completed
title: Refactor CashTransactions.vue (Wave 2)
type: refactor
complexity: low
dependencies:
  - task_07
---

# Task 09: Refactor CashTransactions.vue (Wave 2)

## Overview
Drop the residual `useForm` dependency from `CashTransactions.vue` and use plain `reactive()` for form state, `ref({})` for errors, and `ref(false)` for loading. The HTTP layer is already correct. This page receives a `type` prop (entrada/saida/sangria/suprimento) that maps to one of 4 transaction types; the refactor must preserve this routing and the `cash_register_id` auto-population from the open cash register.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST remove the `useForm` import from `@inertiajs/vue3`
- MUST convert `useForm({...})` to `reactive({...initialState})` with a separate `initialState` const (fields: cash_register_id, type, payment_method, amount, description)
- MUST declare `const errors = ref<Record<string, string[]>>({})` and `const loading = ref(false)`
- MUST keep all existing `api.*` calls (GET, POST, PUT, DELETE) — the HTTP path is already correct
- MUST replace `form.data()` calls (lines 97, 99) with `{ ...form }`
- MUST replace `form.setError(e.response.data.errors)` (line 106) with `errors.value = e.response?.data?.errors || {}`
- MUST replace `form.reset()` calls (lines 78, 91) with `Object.assign(form, initialState); errors.value = {}` AND restore `type: config.value.apiType, payment_method: 'cash', cash_register_id: cashRegister.value.id` (currently set manually at lines 79–83)
- MUST preserve the `type` prop handling (`defineProps<{ type: string }>()`, lines 8–10) and the `type → apiType` mapping (lines 27–32)
- MUST preserve the `cash_register_id` auto-population from the open cash register (lines 51–53, 82–83)
- MUST update the template error block (lines 252–254) to use `errors` instead of `form.errors`
- MUST bind `:disabled="loading"` on the submit button
- MUST NOT change the visible UI/UX
</requirements>

## Subtasks
- [x] 09.1 Remove `useForm` import from `@inertiajs/vue3`
- [x] 09.2 Convert `useForm({...})` to `reactive({...initialState})` with separate `initialState` const
- [x] 09.3 Add `errors = ref({})` and `loading = ref(false)` declarations
- [x] 09.4 Update `saveTransaction()` to use `{ ...form }` and `errors.value` mapping
- [x] 09.5 Update `openModal(null)` and `closeModal()` to use `Object.assign(form, initialState); errors.value = {}` and restore the type/payment/cash_register_id defaults
- [x] 09.6 Update the template error block (lines 252–254) from `form.errors` to `errors`
- [x] 09.7 Add `:disabled="loading"` to the submit button
- [x] 09.8 Run `npm run build` and `npm run check:imports`

## Implementation Details
See TechSpec "Development Sequencing" → "Build Order" → "Wave 2.3". The `type` prop and `cash_register_id` auto-population are documented in TechSpec "Impact Analysis" (per-file table for CashTransactions). Reference pattern: [ADR-002](../adrs/adr-002.md) § "Implementation Notes".

### Relevant Files
- `resources/js/Pages/CashTransactions.vue` — single target file (269 lines)
- `resources/js/composables/useApi.ts` — HTTP layer (read-only)

### Dependent Files
- `routes/api.php` — defines `/api/cash-registers/open` and `/api/cash-transactions` routes (read-only)
- `app/Http/Controllers/Api/CashRegisterController.php` and `CashTransactionController.php` — backend controllers (read-only)

### Related ADRs
- [ADR-001: Form Submission Pattern Standardization](../adrs/adr-001.md) — Mandates the `reactive()` + `useApi` pattern
- [ADR-002: Form State Pattern — Inline `reactive()` Without Abstraction](../adrs/adr-002.md) — Per-page checklist for the refactor
- [ADR-003: Error Feedback — Inline `errors` Ref Without Notification System](../adrs/adr-003.md) — Error mapping pattern in catch block

## Deliverables
- `resources/js/Pages/CashTransactions.vue` refactored to use `reactive()` + `useApi`
- `useForm` import removed
- All four transaction types (entrada, saida, sangria, suprimento) continue to work
- `cash_register_id` auto-populates from the open cash register
- Validation errors surface inline in the form
- Submit button disabled state working via `loading` ref
- Manual smoke test of all 4 transaction types
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A: no frontend test infrastructure
- Integration tests for [feature] **(REQUIRED)** — covered by `tests/Feature/Api/CashTransactionApiTest.php` and `tests/Feature/Api/CashRegisterApiTest.php`

## Tests
- Unit tests:
  - [ ] N/A — no frontend test framework
- Integration tests:
  - [x] `php artisan test --filter='CashTransactionTest|CashRegisterApiTest'` → 16/16 passing (CashTransactionTest renamed from spec's `CashTransactionApiTest`)
  - [x] `composer run test` → 353/353 passed, 4 skipped
  - [x] `npm run build` → exits 0
  - [x] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] Open `/cash-transactions/entrada` → entry form pre-populated with type=entrada
  - [ ] Open `/cash-transactions/saida` → expense form pre-populated with type=saida
  - [ ] Open `/cash-transactions/sangria` → withdrawal form pre-populated with type=sangria
  - [ ] Open `/cash-transactions/suprimento` → supply form pre-populated with type=suprimento
  - [ ] Submit a valid transaction of each type → list updates, open cash register's `expected_amount` updates
  - [ ] Edit a transaction, change amount, submit → list updates
  - [ ] Delete a transaction, confirm dialog → transaction removed
  - [ ] Submit with missing amount → inline error block appears
  - [ ] Verify `cash_register_id` is correctly auto-populated from the open cash register
- Test coverage target: >=80% (PHPUnit API coverage)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (PHPUnit)
- `grep "useForm" resources/js/Pages/CashTransactions.vue` returns no matches
- `npm run build` exits 0
- No new files added
- All 4 transaction types work end-to-end
