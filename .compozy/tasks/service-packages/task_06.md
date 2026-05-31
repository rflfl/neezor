---
status: completed
title: ServicePackageTemplateController (CRUD)
type: backend
complexity: medium
dependencies:
  - task_04
  - task_05
---

# ServicePackageTemplateController (CRUD)

## Overview

Create the REST controller for package template management. The controller handles full CRUD operations (index, store, show, update, destroy) with admin-only authorization. Follow the established controller pattern from `ServiceController.php`: authorization via Policy, validation via Form Request, paginated index, proper HTTP status codes.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- `index()` MUST return paginated list of active templates (where `is_active=true`), ordered by name, excluding soft-deleted
- `store(StoreServicePackageTemplateRequest)` MUST validate, authorize via policy, create template, return 201 with created resource
- `show(ServicePackageTemplate $template)` MUST authorize via policy, return template resource
- `update(UpdateServicePackageTemplateRequest, ServicePackageTemplate $template)` MUST validate, authorize, update fillable fields, return updated resource
- `destroy(ServicePackageTemplate $template)` MUST authorize, soft-delete the template, return 204
- All methods MUST use `$this->authorize()` pattern matching existing controllers
- Response format MUST follow project conventions (JSON with resource data)
</requirements>

## Subtasks
- [x] 6.1 Create `app/Http/Controllers/Api/ServicePackageTemplateController.php`
- [x] 6.2 Implement `index()` with pagination and active filter
- [x] 6.3 Implement `store()` with validation and policy authorization
- [x] 6.4 Implement `show()` with policy authorization
- [x] 6.5 Implement `update()` with validation and policy authorization
- [x] 6.6 Implement `destroy()` with soft delete and policy authorization
- [x] 6.7 Write feature tests for all CRUD operations

## Implementation Details

Follow `ServiceController.php` pattern exactly. Use `request()->validated()` after Form Request validation. Return `response()->json($resource, 201)` for store.

### Relevant Files
- `app/Http/Controllers/Api/ServiceController.php` — controller pattern to follow
- `app/Policies/ServicePackageTemplatePolicy.php` — policy being used (task 03)
- `app/Http/Requests/StoreServicePackageTemplateRequest.php` — request being used (task 04)
- `app/Http/Requests/UpdateServicePackageTemplateRequest.php` — request being used (task 04)

### Dependent Files
- `routes/api.php` — will register routes (task 08)
- `resources/js/Pages/Packages.vue` — will consume these endpoints (task 13)

## Deliverables
- ServicePackageTemplateController with full CRUD implementation
- Feature tests covering all 5 endpoints

## Tests
- Unit tests: N/A (covered by integration tests)
- Integration tests:
  - [ ] GET /api/service-package-templates returns active templates paginated
  - [ ] POST /api/service-package-templates creates template with valid data, returns 201
  - [ ] POST /api/service-package-templates rejects invalid data, returns 422
  - [ ] POST /api/service-package-templates rejects non-admin user, returns 403
  - [ ] GET /api/service-package-templates/{id} returns template
  - [ ] GET /api/service-package-templates/{id} returns 404 for other org
  - [ ] PUT /api/service-package-templates/{id} updates template
  - [ ] PUT /api/service-package-templates/{id} rejects invalid data
  - [ ] DELETE /api/service-package-templates/{id} soft-deletes and returns 204
  - [ ] Soft-deleted templates are excluded from index
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- All CRUD operations work correctly
- Authorization enforced on all endpoints