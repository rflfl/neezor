---
status: completed
title: Service Package Models and Factories
type: backend
complexity: medium
dependencies:
  - task_01
---

# Service Package Models and Factories

## Overview

Create the three Eloquent models (`ServicePackageTemplate`, `ServicePackagePurchase`, `ServicePackageUsage`) with their relationships, and the factory for `ServicePackageTemplate` to support testing. Follow the established conventions: `BelongsToOrganization` trait, `SoftDeletes` where appropriate, `HasFactory` trait, proper casts, and snake_case field naming.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TechSpec "Core Interfaces" section for model definitions
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- `ServicePackageTemplate` MUST use `HasFactory`, `SoftDeletes`, `BelongsToOrganization` traits; `fillable` = `[name, sessions_quantity, price, is_active]`; casts: `decimal:2` for price, `integer` for sessions_quantity, `boolean` for is_active; `HasMany` relationship to `purchases`
- `ServicePackagePurchase` MUST use `HasFactory`, `BelongsToOrganization` traits (no soft delete — financial record); `fillable` = `[customer_id, package_template_id, sessions_total, sessions_remaining, purchase_date]`; casts: `integer` for counts, `date` for purchase_date; relationships: `customer()` (BelongsTo), `template()` (BelongsTo), `usages()` (HasMany)
- `ServicePackageUsage` MUST use `HasFactory`; `fillable` = `[package_purchase_id, appointment_id, daily_entry_id, used_at]`; casts: `datetime` for used_at; `BelongsTo` relationship to `purchase()`
- Both `ServicePackageTemplate` and `ServicePackagePurchase` MUST have `organization_id` auto-set via `BelongsToOrganization` trait on `creating` event
- Factory for `ServicePackageTemplate` MUST generate valid `name`, `sessions_quantity` (1-10), `price` (decimal), `is_active` (true)
</requirements>

## Subtasks
- [x] 2.1 Create `app/Models/ServicePackageTemplate.php`
- [x] 2.2 Create `app/Models/ServicePackagePurchase.php`
- [x] 2.3 Create `app/Models/ServicePackageUsage.php`
- [x] 2.4 Create `app/Models/Concerns/BelongsToOrganization.php` — already exists, verify trait is correctly implemented
- [x] 2.5 Create `database/factories/ServicePackageTemplateFactory.php`
- [x] 2.6 Create `database/factories/ServicePackagePurchaseFactory.php`
- [x] 2.7 Create `database/factories/ServicePackageUsageFactory.php`
- [x] 2.8 Write unit tests for models and factories

## Implementation Details

See TechSpec "Core Interfaces" section for exact model definitions. Follow existing model patterns from `Service.php`, `DailyServiceEntry.php`.

### Relevant Files
- `app/Models/Service.php` — model pattern with casts, fillable, relationships
- `app/Models/DailyServiceEntry.php` — model with BelongsToOrganization trait
- `app/Models/Concerns/BelongsToOrganization.php` — existing trait to use
- `database/factories/ServiceFactory.php` — factory pattern to follow
- `app/Policies/ServicePolicy.php` — to understand policy context

### Dependent Files
- `app/Services/PackageService.php` — will use these models (task 05)
- `app/Policies/ServicePackageTemplatePolicy.php` — will reference model (task 03)
- `app/Http/Requests/StoreServicePackageTemplateRequest.php` — will validate against model (task 04)

### Related ADRs
- [ADR-002: Service Package Data Model](../adrs/adr-002.md) — defines the model structure

## Deliverables
- 3 model files with correct traits, casts, fillable, and relationships
- 3 factory files for testing
- Unit tests for model relationships and factory generation

## Tests
- Unit tests:
  - [ ] `ServicePackageTemplate` has correct fillable, casts, and relationships
  - [ ] `ServicePackageTemplate` auto-sets `organization_id` via BelongsToOrganization trait
  - [ ] `ServicePackageTemplate` soft delete works
  - [ ] `ServicePackagePurchase` has correct fillable, casts, and relationships
  - [ ] `ServicePackagePurchase` has `customer()` and `template()` relationships resolving correctly
  - [ ] `ServicePackageUsage` has correct fillable and `purchase()` relationship
  - [ ] Factory generates valid template with all required fields
  - [ ] Factory generates valid purchase linked to template and customer
- Integration tests:
  - [ ] Model relations chain correctly (template → purchase → usage)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- Models have correct relationships and behavior
- Factories generate valid test data
- Test coverage >=80%