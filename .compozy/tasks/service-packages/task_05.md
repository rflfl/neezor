---
status: completed
title: PackageService Business Logic
type: backend
complexity: medium
dependencies:
  - task_02
---

# PackageService Business Logic

## Overview

Create the `PackageService` class that centralizes all business logic for the service package feature: detecting active package purchases for a customer, decrementing session counters atomically, and creating usage history records. This service is the single source of truth for package business rules and will be used by controllers in tasks 06-12.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TechSpec "Core Interfaces" section for PackageService definition
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- `PackageService::getActivePurchaseForCustomer(Customer $customer): ?ServicePackagePurchase` MUST query purchases with `sessions_remaining > 0`, ordered by `sessions_remaining DESC`, return first or null
- `PackageService::useSession(ServicePackagePurchase $purchase, ?int $appointmentId, ?int $dailyEntryId): ServicePackageUsage` MUST atomically decrement `sessions_remaining`, validate counter > 0 before decrement, create `ServicePackageUsage` record with link to appointment or entry, throw exception if counter is 0
- `PackageService::sellPackage(Customer $customer, ServicePackageTemplate $template): ServicePackagePurchase` MUST create purchase with `sessions_total = template.sessions_quantity`, `sessions_remaining = template.sessions_quantity`, `purchase_date = today`, return created purchase; this method handles ONLY the purchase record, NOT the cash transaction (controller handles that)
- All methods MUST be static for easy calling without dependency injection
- Service MUST NOT use soft delete on purchases (purchases are immutable financial records)
</requirements>

## Subtasks
- [x] 5.1 Create `app/Services/PackageService.php`
- [x] 5.2 Implement `getActivePurchaseForCustomer` method
- [x] 5.3 Implement `sellPackage` method
- [x] 5.4 Implement `useSession` method
- [x] 5.5 Write comprehensive unit tests for all methods

## Implementation Details

See TechSpec "Core Interfaces" section for PackageService definition. Use Eloquent's `decrement()` for atomic counter updates. Use DB transaction for `useSession` to ensure atomicity.

### Relevant Files
- `app/Models/ServicePackagePurchase.php` — model being queried and modified
- `app/Models/ServicePackageUsage.php` — model being created
- `app/Models/ServicePackageTemplate.php` — template being used in sell
- `app/Models/Customer.php` — customer being queried

### Dependent Files
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php` — uses service (task 07)
- `app/Http/Controllers/Api/AppointmentController.php` — uses service (task 10)
- `app/Http/Controllers/Api/DailyServiceEntryController.php` — uses service (task 11)
- `app/Http/Controllers/Api/UsePackageSessionController.php` — uses service (task 12)

### Related ADRs
- [ADR-001: Pacotes de Serviços Completos](../adrs/adr-001.md) — defines the business logic requirements

## Deliverables
- PackageService class with 3 public static methods
- Comprehensive unit tests covering happy paths, edge cases, and error conditions

## Tests
- Unit tests:
  - [ ] `getActivePurchaseForCustomer` returns null when customer has no purchases
  - [ ] `getActivePurchaseForCustomer` returns null when all purchases have 0 remaining
  - [ ] `getActivePurchaseForCustomer` returns purchase with most sessions when multiple exist
  - [ ] `getActivePurchaseForCustomer` returns only purchases from current organization (multi-tenant)
  - [ ] `sellPackage` creates purchase with correct sessions_total and sessions_remaining equal to template.sessions_quantity
  - [ ] `sellPackage` sets purchase_date to today
  - [ ] `sellPackage` links to correct customer and template
  - [ ] `useSession` decrements sessions_remaining by 1
  - [ ] `useSession` creates ServicePackageUsage with correct links
  - [ ] `useSession` throws exception when sessions_remaining is 0
  - [ ] `useSession` is atomic (uses DB transaction)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- PackageService correctly implements all business rules
- Multi-tenant isolation is enforced