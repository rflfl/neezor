---
status: completed
title: ServiceCategoryController + ExpenseCategoryController + API routes
type: backend
complexity: medium
dependencies:
    - task_03
    - task_04
---

# Task 05: ServiceCategoryController + ExpenseCategoryController + API routes

## Overview
Create the two REST controllers and the corresponding API routes. The controllers implement `index`, `store`, `show`, `update`, `destroy` matching the `apiResource` signature, plus a `list/all` endpoint for select population. The `destroy` method enforces the usage-count guard: if linked services/expenses exist, return 422 with the count.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `app/Http/Controllers/Api/ServiceCategoryController.php` with `index`, `store`, `show`, `update`, `destroy`, and `listAll` methods
- MUST create `app/Http/Controllers/Api/ExpenseCategoryController.php` mirroring the service controller
- Each controller MUST `use` the corresponding Form Request and Policy
- `index` MUST paginate with `->paginate(20)` and order by `name`; SHOULD support `?search=` filter
- `store` MUST call `$this->authorize('create', ServiceCategory::class)` then `ServiceCategory::create($request->validated())` and return 201
- `show` MUST return the model; route model binding handles 404 via global scope
- `update` MUST call `$this->authorize('update', $category)` then `$category->update($request->validated())` and return 200
- `destroy` MUST call `$this->authorize('delete', $category)`; if `$category->services()->count() > 0` (or `monthlyExpenses()`), return 422 with `{ message, errors: { name: [...] } }`; else `$category->delete()` and return 204
- `listAll` MUST return `ServiceCategory::orderBy('name')->get(['id', 'name'])` as JSON (unpaginated, for selects)
- MUST register the routes inside the existing `auth + TenantMiddleware + throttle:120,1` group in `routes/api.php`
- MUST declare `GET /api/service-categories/list/all` BEFORE `apiResource('service-categories', ...)` to avoid the `apiResource` matching `{serviceCategory}` to `list`
- MUST declare `GET /api/expense-categories/list/all` BEFORE `apiResource('expense-categories', ...)` for the same reason
- MUST NOT modify any other existing route
</requirements>

## Subtasks
- [ ] 05.1 Create `app/Http/Controllers/Api/ServiceCategoryController.php` with all six methods
- [ ] 05.2 Create `app/Http/Controllers/Api/ExpenseCategoryController.php` with all six methods
- [ ] 05.3 Add the four route lines (two `list/all` + two `apiResource`) inside the auth group in `routes/api.php`, with `list/all` before each `apiResource`
- [ ] 05.4 Add a comment above each `list/all` route explaining the ordering requirement (matches existing comment style on line 28 of `routes/api.php`)
- [ ] 05.5 Verify the route list with `php artisan route:list --path=service-categories` and `... --path=expense-categories`
- [ ] 05.6 Add initial CRUD tests in `tests/Feature/Api/ServiceCategoryApiTest.php` (full coverage in task_16): create, show, update, delete, listAll
- [ ] 05.7 Add the same initial tests for expense categories
- [ ] 05.8 Add the delete-guard test: create a category, attach a service via factory, attempt delete → 422

## Implementation Details
See TechSpec "API Endpoints" + "Core Interfaces" + "Impact Analysis" sections. Route ordering pattern is established in `routes/api.php` lines 28-32 (the `services/categories` precedent).

### Relevant Files
- `app/Http/Controllers/Api/ServiceController.php` — reference for inline validation style, `categories()` legacy endpoint, and `index` filter-by-category pattern (Service uses inline `$request->validate`; the new category controllers use Form Requests for better separation)
- `app/Http/Controllers/Api/MonthlyExpenseController.php` — reference for Form Request controller style, `categories()` legacy endpoint
- `app/Http/Controllers/Api/ServicePackageTemplateController.php` — reference for admin-only controller pattern (uses `$this->authorize` with Policy)
- `routes/api.php` — the file to modify; lines 28-32 show the `list/before-resource` precedent

### Dependent Files
- `app/Models/ServiceCategory.php` (task_02) — model injected via route model binding
- `app/Models/ExpenseCategory.php` (task_02) — same
- `app/Policies/ServiceCategoryPolicy.php` (task_03) — called via `$this->authorize`
- `app/Policies/ExpenseCategoryPolicy.php` (task_03) — same
- `app/Http/Requests/StoreServiceCategoryRequest.php` (task_04) — type-hinted in `store`
- `app/Http/Requests/UpdateServiceCategoryRequest.php` (task_04) — type-hinted in `update`
- `app/Http/Requests/StoreExpenseCategoryRequest.php` (task_04) — same
- `app/Http/Requests/UpdateExpenseCategoryRequest.php` (task_04) — same
- `resources/js/Pages/ServiceCategories.vue` (task_12) — calls these endpoints
- `resources/js/Pages/ExpenseCategories.vue` (task_12) — same

### Related ADRs
- [ADR-001: Dedicated Category CRUDs](../adrs/adr-001.md) — Mandates the dedicated page and admin-only mutations
- [ADR-002: Custom Vue Multi-Select Component](../adrs/adr-002.md) — The frontend side of these endpoints; not directly relevant to this task
- [ADR-003: Pivot Tables Without SoftDeletes + Hard-Delete Cascade](../adrs/adr-003.md) — Justifies the controller-level usage check before delete

## Deliverables
- `app/Http/Controllers/Api/ServiceCategoryController.php`
- `app/Http/Controllers/Api/ExpenseCategoryController.php`
- `routes/api.php` updated with the four new route declarations
- Initial CRUD tests passing

## Tests
- Unit tests:
  - [ ] N/A — controllers are tested via HTTP integration
- Integration tests (initial coverage; full suite in task_16):
  - [ ] `GET /api/service-categories` (admin) returns paginated list ordered by name
  - [ ] `GET /api/service-categories?search=Ca` returns filtered list
  - [ ] `POST /api/service-categories` with `{name: "Cabelo"}` returns 201 + model
  - [ ] `GET /api/service-categories/{id}` returns the model
  - [ ] `PUT /api/service-categories/{id}` updates the name
  - [ ] `DELETE /api/service-categories/{id}` on an unused category returns 204
  - [ ] `DELETE /api/service-categories/{id}` on a category linked to a service returns 422 with the count
  - [ ] `GET /api/service-categories/list/all` returns the unpaginated `{id, name}` list
  - [ ] Same set for expense categories
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All 12 endpoint variants work correctly
- Route ordering is correct (`list/all` before `apiResource`)
- Delete-guard returns 422 with count, not 204
- `list/all` returns unpaginated data
- No existing tests break
