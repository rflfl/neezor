---
status: completed
title: API Routes for Service Packages
type: backend
complexity: low
dependencies:
  - task_06
  - task_07
---

# API Routes for Service Packages

## Overview

Add the 8 new API routes to `routes/api.php` for the service package feature. Follow the existing route patterns: specific routes before `apiResource`, proper middleware stack (auth + TenantMiddleware + throttle), and kebab-case route names for compound resources.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for endpoint list — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- Routes MUST be placed inside the existing `Route::middleware(['auth', TenantMiddleware::class, 'throttle:120,1'])->group()`
- Template routes: `GET /api/service-package-templates`, `POST /api/service-package-templates`, `PUT /api/service-package-templates/{id}`, `DELETE /api/service-package-templates/{id}`
- Purchase routes: `GET /api/service-package-purchases`, `POST /api/service-package-purchases`
- Customer package routes: `GET /api/customers/{id}/packages`, `POST /api/customers/{id}/use-package`
- `GET /api/customers/{id}/packages` MUST come before `Route::apiResource('customers')` to avoid conflict
- Use kebab-case for route names: `service-package-templates`, `service-package-purchases`
- Use `Route::apiResource()` where possible; add specific routes before it
</requirements>

## Subtasks
- [x] 8.1 Read `routes/api.php` to find the correct placement
- [x] 8.2 Add template routes with apiResource
- [x] 8.3 Add purchase routes with apiResource
- [x] 8.4 Add customer-specific package routes before customers resource
- [x] 8.5 Verify route registration with artisan command
- [x] 8.6 Write route tests

## Implementation Details

See TechSpec "API Endpoints" section for full route list. Use existing route patterns from `routes/api.php`.

### Relevant Files
- `routes/api.php` — existing routes to follow pattern

### Dependent Files
- `app/Http/Controllers/Api/ServicePackageTemplateController.php` — connected to routes (task 06)
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php` — connected to routes (task 07)
- `app/Http/Controllers/Api/UsePackageSessionController.php` — connected to routes (task 12)

## Deliverables
- Updated routes/api.php with 8 new routes
- Route verification via artisan

## Tests
- Unit tests:
  - [ ] `php artisan route:list | grep service-package-templates` shows all 4 template routes
  - [ ] `php artisan route:list | grep service-package-purchases` shows all 2 purchase routes
  - [ ] `php artisan route:list | grep customers.*packages` shows customer package routes
  - [ ] Routes are correctly protected by auth and tenant middleware
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- All 8 routes registered correctly
- No route conflicts with existing routes