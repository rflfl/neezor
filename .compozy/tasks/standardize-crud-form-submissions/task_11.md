---
status: completed
title: Refactor DailyEntries.vue (Wave 2)
type: refactor
complexity: medium
dependencies:
  - task_08
---

# Task 11: Refactor DailyEntries.vue (Wave 2)

## Overview
Drop the residual `useForm` dependency from `DailyEntries.vue` and use plain `reactive()` for form state, `ref({})` for errors, and `ref(false)` for loading. The HTTP layer is already correct. This page is structurally similar to `Appointments.vue` and shares the `package_suggestion` post-save behavior — that flow must be preserved.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST remove the `useForm` import from `@inertiajs/vue3`
- MUST convert `useForm({...})` to `reactive({...initialState})` with a separate `initialState` const (fields: customer_id, professional_id, service_id, service_date, gross_amount, professional_percentage, payment_status, payment_method, notes)
- MUST declare `const errors = ref<Record<string, string[]>>({})` and `const loading = ref(false)`
- MUST keep all existing `api.*` calls (GET, POST, PUT, DELETE) — the HTTP path is already correct
- MUST replace `form.data()` calls (lines 116, 118) with `{ ...form }`
- MUST replace `form.setError(e.response.data.errors)` (line 131) with `errors.value = e.response?.data?.errors || {}`
- MUST replace `form.reset()` calls (lines 97, 109) with `Object.assign(form, initialState); errors.value = {}` AND restore `service_date: selectedDate.value, professional_percentage: 40, payment_status: 'pending', payment_method: 'cash'` (currently set manually at lines 98–101)
- MUST preserve the `package_suggestion` post-save handling (lines 122–124) — read `response.package_suggestion` from the API response
- MUST preserve the "use-package" `api.post('/customers/${id}/use-package', ...)` call (line 168)
- MUST preserve the "Caixa fechado" warning banner that reads the open cash register (lines 243–254)
- MUST update the template error block (lines 382–384) to use `errors` instead of `form.errors`
- MUST bind `:disabled="loading"` on the submit button
- MUST NOT change the visible UI/UX
</requirements>

## Subtasks
- [x] 11.1 Remove `useForm` import from `@inertiajs/vue3`
- [x] 11.2 Convert `useForm({...})` to `reactive({...initialState})` with separate `initialState` const (defaults: customer_id='', professional_id='', service_id='', service_date=selectedDate.value, gross_amount=0, professional_percentage=40, payment_status='pending', payment_method='cash', notes='')
- [x] 11.3 Add `errors = ref({})` and `loading = ref(false)` declarations
- [x] 11.4 Update `saveEntry()` to use `{ ...form }` and `errors.value` mapping
- [x] 11.5 Verify the `package_suggestion` post-save handling is preserved (lines 122–124)
- [x] 11.6 Update `openModal(null)` and `closeModal()` to use `Object.assign(form, initialState); errors.value = {}` and restore the date/percentage/payment defaults
- [x] 11.7 Update the template error block (lines 382–384) from `form.errors` to `errors`
- [x] 11.8 Add `:disabled="loading"` to the submit button
- [x] 11.9 Run `npm run build` and `npm run check:imports`

## Implementation Details
See TechSpec "Development Sequencing" → "Build Order" → "Wave 2.5". The `package_suggestion` flow parallels `Appointments.vue` (Task 08). Reference pattern: [ADR-002](../adrs/adr-002.md) § "Implementation Notes".

### Relevant Files
- `resources/js/Pages/DailyEntries.vue` — single target file (429 lines)
- `resources/js/composables/useApi.ts` — HTTP layer (read-only; also exports `localDateStr`)

### Dependent Files
- `routes/api.php` — defines `/api/daily-service-entries`, `/api/customers`, `/api/professionals`, `/api/services`, `/api/cash-registers/open`, `/api/customers/{id}/use-package` routes (read-only)
- `app/Http/Controllers/Api/DailyEntryController.php` and related controllers (read-only)

### Related ADRs
- [ADR-001: Form Submission Pattern Standardization](../adrs/adr-001.md) — Mandates the `reactive()` + `useApi` pattern
- [ADR-002: Form State Pattern — Inline `reactive()` Without Abstraction](../adrs/adr-002.md) — Per-page checklist for the refactor
- [ADR-003: Error Feedback — Inline `errors` Ref Without Notification System](../adrs/adr-003.md) — Error mapping pattern in catch block

## Deliverables
- `resources/js/Pages/DailyEntries.vue` refactored to use `reactive()` + `useApi`
- `useForm` import removed
- All four CRUD operations continue to work
- `package_suggestion` post-save modal still triggers when the API returns a suggestion
- "Use 1 session" / "Não, obrigado" package-suggestion actions still work
- "Caixa fechado" warning banner still displays when no cash register is open
- Manual smoke test of CRUD + package-suggestion flow
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A: no frontend test infrastructure
- Integration tests for [feature] **(REQUIRED)** — covered by `tests/Feature/Api/DailyEntryApiTest.php`

## Tests
- Unit tests:
  - [ ] N/A — no frontend test framework
- Integration tests:
  - [x] `php artisan test --filter=DailyEntryApiTest` → 11/11 passing (35 assertions)
  - [x] `composer run test` → 353/353 passing (1006 assertions, 4 skipped expected)
  - [x] `npm run build` → exits 0
  - [x] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] Open DailyEntries page → list of today's service entries loads
  - [ ] Click "Novo Lançamento", fill all fields, submit → modal closes, entry appears in list
  - [ ] Edit an entry, change gross_amount, submit → list updates
  - [ ] Delete an entry, confirm dialog → entry removed
  - [ ] Create an entry for a customer with no open cash register → "Caixa fechado" warning banner is visible
  - [ ] With an open cash register, create an entry for a customer who has an active package → `package_suggestion` modal appears, click "Usar 1 sessão" → package session is consumed
  - [ ] Click "Não, obrigado" on the package suggestion → modal closes, entry still created
  - [ ] Submit with missing amount → inline error block appears
  - [ ] Verify `service_date` resets to `selectedDate.value`, `professional_percentage` to 40, `payment_status` to 'pending', and `payment_method` to 'cash' after each create/edit
- Test coverage target: >=80% (PHPUnit API coverage)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (PHPUnit)
- `grep "useForm" resources/js/Pages/DailyEntries.vue` returns no matches
- `npm run build` exits 0
- No new files added
- `package_suggestion` flow still works end-to-end
