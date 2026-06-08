---
status: completed
title: Modify ServiceController + MonthlyExpenseController (category_ids, sync, legacy endpoint)
type: backend
complexity: high
dependencies:
    - task_05
    - task_06
---

# Task 07: Modify ServiceController + MonthlyExpenseController (category_ids, sync, legacy endpoint)

## Overview
Modify the two existing parent controllers to (1) accept `category_ids: number[]` in the request body, validate each ID with the tenant-scoped `exists:` rule, and sync the pivot after create/update; and (2) switch the legacy `categories()` endpoint's data source from the free-text `services.category` / `monthly_expenses.category` DISTINCT to the new managed models. Service uses inline validation; MonthlyExpense uses its existing Form Request pattern (modified in task_08).

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST modify `app/Http/Controllers/Api/ServiceController.php` `store()` and `update()` to validate `category_ids` as `['nullable', 'array']` and `category_ids.*` as `['integer', 'exists:service_categories,id,organization_id,' . TenantManager::getTenantId()]`
- MUST sync the pivot after create/update: `$service->categories()->sync($request->input('category_ids', []))`
- MUST remove the `category` string from the inline validation rules in `ServiceController` (new writes MUST NOT accept it)
- MUST load the `categories` relation on the response: `return response()->json($service->load('categories'), 201);`
- MUST modify `ServiceController::categories()` to source from `ServiceCategory::orderBy('name')->pluck('name')` instead of `Service::whereNotNull('category')->distinct()->pluck('category')`
- The response shape of `categories()` MUST remain an array of strings (backward compat)
- MUST modify `app/Http/Controllers/Api/MonthlyExpenseController.php` `store()` and `update()` to accept `category_ids` and sync the pivot (the Form Request in task_08 handles the validation)
- MUST modify `MonthlyExpenseController::categories()` to source from `ExpenseCategory::orderBy('name')->pluck('name')`
- MUST add the new tests for `category_ids` in `ServiceApiTest` and `MonthlyExpenseApiTest` (or in new test methods in the same files)
- MUST NOT change the response shape of any other endpoint

</requirements>

## Subtasks
- [ ] 07.1 Modify `ServiceController::store()` inline validation: add `category_ids` rule + remove `category` string rule
- [ ] 07.2 Add `$service->categories()->sync($request->input('category_ids', []))` to `ServiceController::store()` after creation
- [ ] 07.3 Modify the response in `store()` to `response()->json($service->load('categories'), 201)`
- [ ] 07.4 Repeat 07.1-07.3 for `ServiceController::update()`
- [ ] 07.5 Modify `ServiceController::categories()` data source to `ServiceCategory::orderBy('name')->pluck('name')`
- [ ] 07.6 Modify `MonthlyExpenseController::store()` to call `$expense->categories()->sync($request->input('category_ids', []))` after creation (validation in task_08)
- [ ] 07.7 Repeat 07.6 for `MonthlyExpenseController::update()`
- [ ] 07.8 Modify the response in `MonthlyExpenseController::store()` and `update()` to `load('categories')`
- [ ] 07.9 Modify `MonthlyExpenseController::categories()` data source to `ExpenseCategory::orderBy('name')->pluck('name')`
- [ ] 07.10 Add tests in `tests/Feature/Api/ServiceApiTest.php` for `category_ids` (create with categories, update categories, invalid category ID → 422, cross-tenant ID → 422)
- [ ] 07.11 Add tests in `tests/Feature/Api/MonthlyExpenseApiTest.php` for the same `category_ids` flow
- [ ] 07.12 Run `php artisan test` to confirm all existing tests still pass (the existing test_requires_valid_category test on MonthlyExpense will need to be modified in task_16 to reflect the new validation)

## Implementation Details
See TechSpec "API Endpoints" → "Service & MonthlyExpense (modified)" + "Impact Analysis" + "Testing Approach" sections. The `exists:` rule with tenant scope is a single-line inline pattern. The legacy `categories()` endpoint shape MUST be preserved as a plain array of strings.

### Relevant Files
- `app/Http/Controllers/Api/ServiceController.php` — primary target (inline validation style)
- `app/Http/Controllers/Api/MonthlyExpenseController.php` — primary target (Form Request style; rules live in task_08)
- `app/Http/Requests/StoreMonthlyExpenseRequest.php` (task_08) — receives the new `category_ids` rule
- `app/Http/Requests/UpdateMonthlyExpenseRequest.php` (task_08) — same
- `app/Services/TenantManager.php` — referenced inline for the `exists:` tenant scope
- `tests/Feature/Api/ServiceApiTest.php` — receives new test methods
- `tests/Feature/Api/MonthlyExpenseApiTest.php` — receives new test methods

### Dependent Files
- `app/Models/Service.php` (task_06) — provides the `categories()` relation
- `app/Models/MonthlyExpense.php` (task_06) — same
- `app/Models/ServiceCategory.php` (task_02) — referenced by the `exists:` rule and the legacy endpoint
- `app/Models/ExpenseCategory.php` (task_02) — same
- `resources/js/Pages/Services.vue` (task_14) — frontend posts the new `category_ids` body
- Monthly Expense form (task_15) — same

### Related ADRs
- [ADR-001: Dedicated Category CRUDs](../adrs/adr-001.md) — Mandates the multi-select body
- [ADR-002: Custom Vue Multi-Select Component](../adrs/adr-002.md) — Justifies the array shape
- [ADR-003: Pivot Tables Without SoftDeletes + Hard-Delete Cascade](../adrs/adr-003.md) — Justifies the `sync()` call without `withTrashed` extras

## Deliverables
- `ServiceController.php` and `MonthlyExpenseController.php` updated per the spec
- New tests in `ServiceApiTest` and `MonthlyExpenseApiTest`
- All existing tests still pass (the `test_requires_valid_category` test on MonthlyExpense will be modified in task_16)

## Tests
- Unit tests:
  - [ ] N/A — controllers are tested via HTTP integration
- Integration tests:
  - [ ] `POST /api/services` with `category_ids: [1, 2]` → 201, pivot has 2 rows, response includes `categories` relation
  - [ ] `POST /api/services` with `category_ids: [999]` (non-existent) → 422 with `category_ids.0` error
  - [ ] `POST /api/services` with a `category_ids` value belonging to another tenant → 422 (global scope doesn't apply to `exists:`; the tenant scope in the rule covers it)
  - [ ] `PUT /api/services/{id}` with new `category_ids` → 200, pivot synced (old links removed)
  - [ ] `POST /api/monthly-expenses` with `category_ids: [1, 2]` → 201, pivot has 2 rows
  - [ ] `GET /api/services/categories` returns `["Cabelo", "Estética", ...]` sourced from `service_categories`
  - [ ] `GET /api/monthly-expenses/categories/list` returns `["Água", "Luz", ...]` sourced from `expense_categories`
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- `category_ids` accepted and synced correctly
- Invalid and cross-tenant category IDs rejected with 422
- Legacy endpoints continue to return the same shape (array of strings) but source from the new models
- The `categories` relation is loaded on create/update responses
- No existing tests break
