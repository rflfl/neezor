---
status: completed
title: Refactor Reports.vue (Wave 2)
type: refactor
complexity: low
dependencies:
  - task_07
---

# Task 12: Refactor Reports.vue (Wave 2)

## Overview
Drop the residual `useForm` dependency from `Reports.vue` (specifically the `expenseForm` for monthly expenses) and use plain `reactive()` for form state, `ref({})` for errors, and `ref(false)` for loading. The HTTP layer is already correct. The page is mostly read-only (KPI cards, top services, top professionals) — only the `expenseForm` for the "Despesas" tab needs the refactor.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST remove the `useForm` import from `@inertiajs/vue3`
- MUST convert `expenseForm = useForm({...})` to `expenseForm = reactive({...expenseInitialState})` with a separate `expenseInitialState` const (fields: expense_date, category, description, amount)
- MUST declare `const errors = ref<Record<string, string[]>>({})` and `const loading = ref(false)`
- MUST keep all existing `api.*` calls (GET, POST, PUT, DELETE) — the HTTP path is already correct
- MUST replace `expenseForm.data()` calls (lines 90, 92) with `{ ...expenseForm }`
- MUST replace `expenseForm.setError(e.response.data.errors)` (line 99) with `errors.value = e.response?.data?.errors || {}`
- MUST replace `expenseForm.reset()` calls (lines 74, 84) with `Object.assign(expenseForm, expenseInitialState); errors.value = {}` AND restore `expense_date: localDateStr(), category: 'Outros'` (currently set manually at lines 75–76)
- MUST preserve the read-only sections (KPI cards, top services, top professionals) — they use `ref()` not `useForm` and need no changes
- MUST update the template error block (lines 384–386) to use `errors` instead of `expenseForm.errors`
- MUST bind `:disabled="loading"` on the submit button
- MUST NOT change the visible UI/UX
</requirements>

## Subtasks
- [ ] 12.1 Remove `useForm` import from `@inertiajs/vue3`
- [ ] 12.2 Convert `expenseForm = useForm({...})` to `expenseForm = reactive({...expenseInitialState})` with separate `expenseInitialState` const (defaults: expense_date=localDateStr(), category='Outros', description='', amount=0)
- [ ] 12.3 Add `errors = ref({})` and `loading = ref(false)` declarations
- [ ] 12.4 Update `saveExpense()` to use `{ ...expenseForm }` and `errors.value` mapping
- [ ] 12.5 Update `openModal(null)` and `closeModal()` to use `Object.assign(expenseForm, expenseInitialState); errors.value = {}` and restore the date/category defaults
- [ ] 12.6 Update the template error block (lines 384–386) from `expenseForm.errors` to `errors`
- [ ] 12.7 Add `:disabled="loading"` to the submit button
- [ ] 12.8 Run `npm run build` and `npm run check:imports`

## Implementation Details
See TechSpec "Development Sequencing" → "Build Order" → "Wave 2.6". The `expenseForm` is the only `useForm` in the file. Reference pattern: [ADR-002](../adrs/adr-002.md) § "Implementation Notes".

### Relevant Files
- `resources/js/Pages/Reports.vue` — single target file (401 lines; mostly read-only)
- `resources/js/composables/useApi.ts` — HTTP layer (read-only; also exports `localDateStr`)

### Dependent Files
- `routes/api.php` — defines `/api/reports` and `/api/monthly-expenses` routes (read-only)
- `app/Http/Controllers/Api/ReportController.php` and `MonthlyExpenseController.php` — backend controllers (read-only)

### Related ADRs
- [ADR-001: Form Submission Pattern Standardization](../adrs/adr-001.md) — Mandates the `reactive()` + `useApi` pattern
- [ADR-002: Form State Pattern — Inline `reactive()` Without Abstraction](../adrs/adr-002.md) — Per-page checklist for the refactor
- [ADR-003: Error Feedback — Inline `errors` Ref Without Notification System](../adrs/adr-003.md) — Error mapping pattern in catch block

## Deliverables
- `resources/js/Pages/Reports.vue` refactored to use `reactive()` + `useApi` for `expenseForm`
- `useForm` import removed
- Read-only sections (KPIs, top services, top professionals) unchanged
- Expense CRUD operations (create, read, update, delete) continue to work
- Validation errors surface inline in the form
- Submit button disabled state working via `loading` ref
- Manual smoke test of expense CRUD
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A: no frontend test infrastructure
- Integration tests for [feature] **(REQUIRED)** — covered by `tests/Feature/Api/MonthlyExpenseApiTest.php`

## Tests
- Unit tests:
  - [ ] N/A — no frontend test framework
- Integration tests:
  - [ ] `php artisan test --filter=MonthlyExpenseApiTest` → 100% passing
  - [ ] `composer run test` → 97/97 passing
  - [ ] `npm run build` → exits 0
  - [ ] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] Open Reports page → KPI cards and top lists load for the default date range
  - [ ] Change the date range → KPIs and lists refresh
  - [ ] Switch to the "Despesas" tab → existing expenses load
  - [ ] Click "Nova Despesa", fill all fields, submit → modal closes, expense appears in list
  - [ ] Edit an expense, change amount, submit → list updates
  - [ ] Delete an expense, confirm dialog → expense removed
  - [ ] Submit with missing amount → inline error block appears
  - [ ] Verify `expense_date` resets to today's local date and `category` resets to 'Outros' after each create/edit
- Test coverage target: >=80% (PHPUnit API coverage)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (PHPUnit)
- `grep "useForm" resources/js/Pages/Reports.vue` returns no matches
- `npm run build` exits 0
- No new files added
- Expense CRUD works end-to-end; read-only sections unchanged
