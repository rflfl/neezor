---
status: completed
title: Replace `Rule::in([...])` in MonthlyExpense Form Requests
type: backend
complexity: low
dependencies:
  - task_06
---

# Task 08: Replace `Rule::in([...])` in MonthlyExpense Form Requests

## Overview
Modify `StoreMonthlyExpenseRequest` and `UpdateMonthlyExpenseRequest` to replace the hardcoded `Rule::in([...])` category validation with the new `category_ids: number[]` validation. The legacy `category` string is no longer required and is removed from the rules. This is the Form-Request-side counterpart of the controller changes in task_07.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST modify `app/Http/Requests/StoreMonthlyExpenseRequest.php` to remove the `category` string rule (the `Rule::in([...])` block)
- MUST add `category_ids` validation: `['nullable', 'array']`
- MUST add `category_ids.*` validation: `['integer', 'exists:expense_categories,id,organization_id,' . TenantManager::getTenantId()]`
- MUST mirror the change in `app/Http/Requests/UpdateMonthlyExpenseRequest.php` with `sometimes` instead of `required` for any pre-existing required fields
- MUST add the `TenantManager` import to both files (`use App\Services\TenantManager;`)
- MUST NOT remove the `description`, `amount`, or `expense_date` rules
- MUST remove the `'Selecione uma categoria válida.'` message from `messages()` (the `category.in` key is gone)

</requirements>

## Subtasks
- [x] 08.1 Modify `app/Http/Requests/StoreMonthlyExpenseRequest.php` to remove the `category` string rule
- [x] 08.2 Add `category_ids` and `category_ids.*` rules to `StoreMonthlyExpenseRequest`
- [x] 08.3 Update `messages()` in `StoreMonthlyExpenseRequest` to remove the `category.in` entry (keep the `amount.min` and other entries)
- [x] 08.4 Repeat 08.1-08.3 for `app/Http/Requests/UpdateMonthlyExpenseRequest.php`
- [x] 08.5 Add the `TenantManager` import to both files
- [x] 08.6 Add or update the test in `tests/Feature/Api/MonthlyExpenseApiTest.php`: `POST /api/monthly-expenses` with no `category_ids` body and no `category` body → 201 (no category is now valid)

## Implementation Details
See TechSpec "API Endpoints" → "Service & MonthlyExpense (modified)" section. The `exists:` rule with tenant scope is the same inline pattern used in task_07 for services.

### Relevant Files
- `app/Http/Requests/StoreMonthlyExpenseRequest.php` — target; current rules include the hardcoded `Rule::in([...])` list
- `app/Http/Requests/UpdateMonthlyExpenseRequest.php` — target; same shape with `sometimes`
- `app/Services/TenantManager.php` — referenced for the tenant scope in the `exists:` rule

### Dependent Files
- `app/Http/Controllers/Api/MonthlyExpenseController.php` (task_07) — calls these Form Requests via DI; the controller's `sync()` call works on the validated data
- `resources/js/Pages/Reports.vue` or dedicated expense form (task_15) — frontend posts the new `category_ids` body

### Related ADRs
- [ADR-001: Dedicated Category CRUDs](../adrs/adr-001.md) — Mandates the multi-select body
- [ADR-003: Pivot Tables Without SoftDeletes + Hard-Delete Cascade](../adrs/adr-003.md) — Justifies the tenant-scoped `exists:` rule

## Deliverables
- `StoreMonthlyExpenseRequest.php` updated per the spec
- `UpdateMonthlyExpenseRequest.php` updated per the spec
- The `test_requires_valid_category` test in `MonthlyExpenseApiTest` is removed or replaced (final cleanup in task_16)

## Tests
- Unit tests:
  - [ ] N/A — Form Requests are tested via HTTP integration
- Integration tests:
  - [ ] `POST /api/monthly-expenses` with no `category` and no `category_ids` → 201 (a category is now optional)
  - [ ] `POST /api/monthly-expenses` with `category: "Cabelo"` (old free-text) → 422 (the field is no longer in rules → Laravel ignores it; the test should verify the body is accepted and category_ids is null)
  - [ ] `POST /api/monthly-expenses` with `category_ids: [valid_id]` → 201
  - [ ] `POST /api/monthly-expenses` with `category_ids: [999]` → 422 with `category_ids.0` error
  - [ ] Same set for `PUT /api/monthly-expenses/{id}`
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- Both Form Request files updated per the spec
- The hardcoded `Rule::in([...])` is gone
- The new `category_ids` validation works
- The legacy `category` field is no longer required
- No existing tests break (the `test_requires_valid_category` test is updated in task_16)
