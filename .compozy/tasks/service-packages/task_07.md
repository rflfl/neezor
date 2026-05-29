---
status: completed
title: ServicePackagePurchaseController (Sell + Cash Integration)
type: backend
complexity: high
dependencies:
  - task_04
  - task_05
---

# ServicePackagePurchaseController (Sell + Cash Integration)

## Overview

Create the controller that handles package sales to clients. The controller creates a `ServicePackagePurchase` record, integrates with the cash register by creating a `CashTransaction` income entry, and provides a paginated list of all purchases. This is the most complex controller in the feature due to cash register integration and open-register validation.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TechSpec "Integration Points" section for cash register details
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- `index()` MUST return paginated list of all purchases (not just active), with customer name and template name loaded, ordered by purchase_date desc
- `store(StoreServicePackagePurchaseRequest)` MUST: (1) validate request, (2) authorize via policy, (3) check for open cash register (throw 422 if none), (4) call `PackageService::sellPackage()`, (5) create `CashTransaction` income entry for the sale amount, (6) return 201 with created purchase + updated cash register status
- `CustomerController` already has `show()` method that will be extended in task 09 to include package ledger
- The `POST /api/customers/{id}/use-package` endpoint is handled by a dedicated `UsePackageSessionController` in task 12
- `package_purchase_id` and `package_session_used` columns on `daily_service_entries` and `appointments` are populated by the frontend after the backend suggests package usage; the controller does NOT auto-link sessions

</requirements>

## Subtasks
- [x] 7.1 Create `app/Http/Controllers/Api/ServicePackagePurchaseController.php`
- [x] 7.2 Implement `index()` with eager loading of customer and template
- [x] 7.3 Implement `store()` with cash register validation and PackageService integration
- [x] 7.4 Write feature tests for sell operation and cash register integration

## Implementation Details

See TechSpec "Integration Points" section. Follow `CashTransactionController.php` pattern for cash register validation. Use `CashRegister::getOpenRegister()` or similar existing method. Create `CashTransaction` with `type=income`, `amount=template.price`, `description="Venda de pacote: {template.name}"`.

### Relevant Files
- `app/Http/Controllers/Api/CashTransactionController.php` — cash register validation pattern
- `app/Models/CashRegister.php` — open register check
- `app/Models/CashTransaction.php` — transaction being created
- `app/Services/PackageService.php` — service being used (task 05)
- `app/Policies/ServicePackagePurchasePolicy.php` — policy (task 03)

### Dependent Files
- `routes/api.php` — routes registration (task 08)
- `resources/js/Pages/Packages.vue` — frontend consuming sell endpoint (task 13)

### Related ADRs
- [ADR-001: Pacotes de Serviços Completos](../adrs/adr-001.md) — defines cash register integration

## Deliverables
- ServicePackagePurchaseController with index and store
- Feature tests covering cash register integration

## Tests
- Unit tests: N/A (covered by integration tests)
- Integration tests:
  - [x] GET /api/service-package-purchases returns purchases paginated with customer and template loaded
  - [x] POST /api/service-package-purchases creates purchase with sessions_total = template.sessions_quantity, sessions_remaining = same
  - [x] POST /api/service-package-purchases creates CashTransaction income entry with correct amount
  - [x] POST /api/service-package-purchases updates cash register expected_amount
  - [x] POST /api/service-package-purchases returns 422 when no open cash register
  - [x] POST /api/service-package-purchases returns 403 for non-admin user
  - [x] POST /api/service-package-purchases returns 422 for inactive template
  - [x] POST /api/service-package-purchases returns 422 for non-existent customer
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- Cash register integration works correctly
- Package sale creates correct financial records