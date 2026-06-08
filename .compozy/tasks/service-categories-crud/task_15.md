---
status: completed
title: Modify Monthly Expense form (replace free-text with MultiSelect)
type: frontend
complexity: medium
dependencies:
  - task_07
  - task_08
  - task_11
---

# Task 15: Modify Monthly Expense form (replace free-text with MultiSelect)

## Overview
Update the Monthly Expense form (currently living in `resources/js/Pages/Reports.vue` or wherever the expense CRUD UI is) to replace the `<select>` with the fixed 12-item options with the new `<MultiSelect>` component. The form's `expenseForm` reactive object gains a `category_ids: number[]` field; the save function sends `category_ids` instead of `category`; the form fetches the list of available expense categories from `GET /api/expense-categories/list/all` on mount.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST locate the Monthly Expense form in the codebase (likely in `resources/js/Pages/Reports.vue` around line 380+; verify before modifying) and modify it
- MUST replace the existing `<select v-model="expenseForm.category">` (or equivalent) with `<MultiSelect v-model="expenseForm.category_ids" :options="expenseCategoryOptions" />`
- MUST replace `category: ''` (or the predefined options) in the form initial state with `category_ids: []`
- MUST add a `fetchExpenseCategoryOptions()` function that calls `GET /api/expense-categories/list/all` and populates `expenseCategoryOptions`
- MUST call `fetchExpenseCategoryOptions()` in the appropriate mount/onShown hook
- MUST update the expense save function to send `category_ids` in the body and not send `category`
- MUST remove any hardcoded `categoryOptions` array that previously held the 12 fixed values (no longer needed)
- MUST add `import MultiSelect from '@/Components/MultiSelect.vue';` at the top of the file (or update an existing import block)
- MUST NOT change the visual layout of the expense form
- MUST NOT change any other field
- MUST run `npm run check:imports` to confirm casing

</requirements>

## Subtasks
- [x] 15.1 Locate the Monthly Expense form in the codebase (verify whether it lives in `Reports.vue` or a dedicated page)
- [x] 15.2 Identify the current category field, form initial state, fetch function, and save function
- [x] 15.3 Add the `MultiSelect` import at the top of the file
- [x] 15.4 Replace `category: ''` with `category_ids: []` in the form initial state
- [x] 15.5 Add a new `const expenseCategoryOptions = ref<{id: number; name: string}[]>([])` declaration
- [x] 15.6 Add a new `fetchExpenseCategoryOptions()` function that calls `GET /api/expense-categories/list/all`
- [x] 15.7 Call `fetchExpenseCategoryOptions()` in the appropriate lifecycle hook
- [x] 15.8 Replace the `<select>` markup with `<MultiSelect v-model="expenseForm.category_ids" :options="expenseCategoryOptions" />`
- [x] 15.9 Remove any hardcoded `categoryOptions` array
- [x] 15.10 Update the save function to send `category_ids` in the request body
- [x] 15.11 Run `npm run build` to confirm TypeScript compiles
- [x] 15.12 Run `npm run check:imports` to confirm casing
- [x] 15.13 Manual smoke test in the browser: open the expense form, create an expense with 2 categories, verify they appear; edit the expense and verify they are pre-selected
- [x] 15.14 Update or add a test in `tests/Feature/Api/MonthlyExpenseApiTest.php` (or create one) that asserts the API now expects `category_ids`

## Implementation Details
See TechSpec "Impact Analysis" + "Development Sequencing" → step 16. The form's location is the only ambiguity in this task — verify by reading the codebase before starting.

### Relevant Files
- `resources/js/Pages/Reports.vue` (likely) — the file containing the expense form; line 380+ is the prior estimate
- `resources/js/Components/MultiSelect.vue` (task_11) — the new component
- `resources/js/composables/useApi.ts` — read-only
- `app/Http/Controllers/Api/MonthlyExpenseController.php` (task_07) — backend that accepts `category_ids`
- `app/Http/Controllers/Api/ExpenseCategoryController.php` (task_05) — provides `list/all` endpoint

### Dependent Files
- `resources/js/Components/MultiSelect.vue` (task_11) — required import
- `app/Http/Controllers/Api/MonthlyExpenseController.php` (task_07) — required backend support
- `app/Http/Requests/StoreMonthlyExpenseRequest.php` (task_08) — required Form Request update

### Related ADRs
- [ADR-002: Custom Vue Multi-Select Component](../adrs/adr-002.md) — Justifies the bespoke component used here

## Deliverables
- The Monthly Expense form file (in Reports.vue or wherever) updated per the spec
- `npm run build` exits 0
- `npm run check:imports` exits 0
- Manual smoke test confirms create/edit with categories works
- New API test added or updated

## Tests
- Unit tests:
  - [x] N/A — no Vitest setup
- Integration tests:
  - [x] Manual smoke test (15.13)
  - [x] `POST /api/monthly-expenses` with `category_ids: [1, 2]` → 201 (PHPUnit, also in task_07)
  - [x] `npm run build` exits 0
  - [x] `npm run check:imports` exits 0
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- The fixed-options `<select>` is gone
- The `<MultiSelect>` is rendered and bound correctly
- Creating and editing expenses with categories works end-to-end
- Existing fields are unchanged
- `npm run build` and `npm run check:imports` exit 0
- No existing tests break
