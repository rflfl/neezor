---
status: completed
title: Service Package Policies
type: backend
complexity: low
dependencies:
  - task_02
---

# Service Package Policies

## Overview

Create the two authorization policies for the service package feature. Both policies restrict operations to admin users only, following the multi-tenant pattern established in existing policies. Register both policies in `AppServiceProvider`.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- `ServicePackageTemplatePolicy` MUST have: `create()` returning true if user is admin in current organization; `view()`, `update()`, `delete()` returning true if user belongs to the model's organization (via `belongsToOrganization()`)
- `ServicePackagePurchasePolicy` MUST have: `create()` returning true if user is admin in current organization; `view()`, `update()`, `delete()` returning true if user belongs to model's organization
- Both policies MUST use `TenantManager::getTenantId()` for tenant context
- Both policies MUST be registered via `Gate::policy()` in `AppServiceProvider::boot()`
- Admin-only policy aligns with PRD: "apenas administradores podem vender pacotes"
</requirements>

## Subtasks
- [x] 3.1 Create `app/Policies/ServicePackageTemplatePolicy.php`
- [x] 3.2 Create `app/Policies/ServicePackagePurchasePolicy.php`
- [x] 3.3 Register both policies in `app/Providers/AppServiceProvider.php`
- [x] 3.4 Write unit tests verifying authorization rules

## Implementation Details

Follow existing policy pattern from `app/Policies/ServicePolicy.php`. Use `$user->belongsToOrganization($tenantId)` pattern for view/update/delete checks. Use `TenantManager::getTenantId()` for create checks.

### Relevant Files
- `app/Policies/ServicePolicy.php` — existing policy pattern to follow
- `app/Policies/CashRegisterPolicy.php` — another reference
- `app/Services/TenantManager.php` — tenant context access
- `app/Providers/AppServiceProvider.php` — where policies are registered

### Dependent Files
- `app/Http/Controllers/Api/ServicePackageTemplateController.php` — will use policy (task 06)
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php` — will use policy (task 07)

## Deliverables
- Two policy files with correct authorization logic
- Policy registrations in AppServiceProvider
- Unit tests for authorization checks

## Tests
- Unit tests:
  - [ ] Admin user can create templates
  - [ ] Non-admin user cannot create templates (403)
  - [ ] Admin can view templates in their organization
  - [ ] Admin cannot view templates from other organizations (404 via global scope)
  - [ ] Same authorization rules apply to purchases
  - [ ] Unauthenticated requests are rejected (401)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- Policies correctly restrict to admin users only
- Policies correctly enforce organization isolation