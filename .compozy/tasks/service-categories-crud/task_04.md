---
status: completed
title: Form Requests for category CRUD (4 classes)
type: backend
complexity: low
dependencies:
  - task_02
---

# Task 04: Form Requests for category CRUD (4 classes)

## Overview
Create the four Form Request classes used by the new category controllers: `StoreServiceCategoryRequest`, `UpdateServiceCategoryRequest`, `StoreExpenseCategoryRequest`, `UpdateExpenseCategoryRequest`. They follow the project convention of array-form rules, `authorize(): bool { return auth()->check(); }`, and Portuguese custom messages where useful. The `update` variants use `sometimes` instead of `required`.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `app/Http/Requests/StoreServiceCategoryRequest.php`
- MUST create `app/Http/Requests/UpdateServiceCategoryRequest.php`
- MUST create `app/Http/Requests/StoreExpenseCategoryRequest.php`
- MUST create `app/Http/Requests/UpdateExpenseCategoryRequest.php`
- Each Store request MUST validate `name` as `['required', 'string', 'max:255']`
- Each Update request MUST validate `name` as `['sometimes', 'required', 'string', 'max:255']`
- Each request MUST implement `authorize(): bool { return auth()->check(); }` (Policy enforcement happens in the controller via `$this->authorize()`)
- Each request SHOULD include a `messages()` method with a Portuguese custom message for `name.required` (e.g., `'O nome da categoria é obrigatório.'`)
- MUST NOT add a unique constraint at the Form Request level (the database unique index handles this; the controller's catch block converts `QueryException` to 422 if needed)
</requirements>

## Subtasks
- [x] 04.1 Create `app/Http/Requests/StoreServiceCategoryRequest.php` with `name` rule, `authorize()`, and Portuguese `messages()`
- [x] 04.2 Create `app/Http/Requests/UpdateServiceCategoryRequest.php` with `sometimes` variant
- [x] 04.3 Create `app/Http/Requests/StoreExpenseCategoryRequest.php` mirroring the service store request
- [x] 04.4 Create `app/Http/Requests/UpdateExpenseCategoryRequest.php` mirroring the service update request
- [x] 04.5 Add initial validation tests in the API test files (more in task_16): missing name → 422, empty name → 422, name too long → 422

## Implementation Details
See TechSpec "API Endpoints" + "Testing Approach" sections. The form-request style matches `StoreMonthlyExpenseRequest` / `UpdateMonthlyExpenseRequest`.

### Relevant Files
- `app/Http/Requests/StoreMonthlyExpenseRequest.php` — primary reference for the project's Form Request pattern (array-form rules, `authorize()`, `messages()`)
- `app/Http/Requests/UpdateMonthlyExpenseRequest.php` — reference for the `sometimes` pattern

### Dependent Files
- `app/Http/Controllers/Api/ServiceCategoryController.php` (task_05) — type-hints `StoreServiceCategoryRequest` and `UpdateServiceCategoryRequest`
- `app/Http/Controllers/Api/ExpenseCategoryController.php` (task_05) — same
- `tests/Feature/Api/ServiceCategoryApiTest.php` (task_16) — uses these request classes via the HTTP layer

### Related ADRs
- None directly; this task is pure Form Request scaffolding

## Deliverables
- Four Form Request files
- Initial validation tests in the API test files

## Tests
- Unit tests:
  - [ ] N/A — Form Requests are tested via HTTP integration
- Integration tests:
  - [ ] `POST /api/service-categories` with `name: ''` → 422 with `name` validation error
  - [ ] `POST /api/service-categories` with `name` longer than 255 chars → 422
  - [ ] `PUT /api/service-categories/{id}` with empty body → 200 (no change) — verifies `sometimes` allows omission
  - [ ] Same set for expense categories
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All four Form Request files exist with the correct rules
- Validation errors return 422 with the expected `errors` map shape
- No existing tests break
