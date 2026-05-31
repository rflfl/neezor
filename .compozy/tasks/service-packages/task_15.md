---
status: completed
title: Feature Tests for Service Packages
type: test
complexity: high
dependencies:
  - task_06
  - task_07
  - task_10
  - task_11
  - task_12
---

# Feature Tests for Service Packages

## Overview

Create comprehensive feature tests that cover the complete service package flow: template management, package sale, package suggestion at scheduling, and session use confirmation. These tests complement the unit tests embedded in individual tasks and provide end-to-end coverage.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for testing approach — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- Test file `tests/Feature/Api/ServicePackageApiTest.php` MUST cover: template CRUD, package sale with cash integration, customer package ledger, package suggestion at appointment/entry
- Test file `tests/Feature/Api/AppointmentPackageTest.php` MUST cover: package suggestion in appointment response, confirm/decline package use, session decrement after confirmation
- All tests MUST use `RefreshDatabase` trait with SQLite in-memory
- All tests MUST use `actingAs()` with admin user
- Each test MUST set up required data: organization, open cash register, customer, template
- Tests MUST verify multi-tenant isolation at key points
</requirements>

## Subtasks
- [x] 15.1 Create `tests/Feature/Api/ServicePackageApiTest.php`
- [x] 15.2 Create `tests/Feature/Api/AppointmentPackageTest.php`
- [x] 15.3 Write template CRUD test methods
- [x] 15.4 Write package sale test methods with cash transaction
- [x] 15.5 Write customer ledger test methods
- [x] 15.6 Write appointment package suggestion test methods
- [x] 15.7 Write session use confirmation test methods
- [x] 15.8 Run tests and ensure all pass with >=80% coverage

## Implementation Details

See TechSpec "Testing Approach" section for specific test cases. Follow existing test patterns from `tests/Feature/Api/ServiceApiTest.php` or `tests/Feature/Api/CashRegisterApiTest.php`.

### Relevant Files
- `tests/Feature/Api/ServiceApiTest.php` — test pattern to follow
- `tests/Feature/Api/CashRegisterApiTest.php` — cash integration test pattern
- `tests/TestCase.php` — base test class with setUp
- `database/factories/ServicePackageTemplateFactory.php` — factory being used (task 02)
- `database/factories/ServicePackagePurchaseFactory.php` — factory being used (task 02)

### Related ADRs
- [ADR-001: Pacotes de Serviços Completos](../adrs/adr-001.md) — defines the feature scope

## Deliverables
- Two feature test files with comprehensive coverage
- All tests passing
- Test coverage >=80%

## Tests
- Unit tests: N/A (this task IS the test task)
- Integration tests:
  - [x] Template CRUD end-to-end
  - [x] Package sale creates purchase + cash transaction + correct sessions
  - [x] Sell without open cash register returns 422
  - [x] Customer ledger returns all purchases with correct data
  - [x] Appointment for customer with package returns suggestion
  - [x] Appointment for customer without package returns null suggestion
  - [x] Confirm package use decrements counter and creates usage
  - [x] Decline package use leaves counter unchanged
  - [x] Multi-tenant isolation: templates/purchases from other org not accessible
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- [x] All tests passing
- [x] Test coverage >=80%
- [x] Complete end-to-end coverage of package feature