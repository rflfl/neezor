---
status: completed
title: Add CashRegisterStatus service class + unit test
type: backend
complexity: medium
dependencies:
    - task_01
---

# Task 02: Add CashRegisterStatus service class + unit test

## Overview

Introduce `App\Services\CashRegisterStatus`, a new static service class that returns a discriminated union describing the current cash register state for the current tenant. This service is the single source of truth for the open/closed/stale discriminator; every controller that previously ran an ad-hoc `where('status', 'open')->first()` will delegate to it in tasks 03 and 04. The accompanying unit test pins the three branches, the business-day boundary (03:00), and the multi-tenant scope.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create the file `app/Services/CashRegisterStatus.php` with the public static method `current(): array` returning a discriminated union
- MUST use `App\Models\CashRegister::STATE_OPEN` and `STATE_CLOSED` constants from task 01 (no bare string literals)
- MUST respect the `BelongsToOrganization` global scope (i.e., the query must NOT call `withoutGlobalScopes()`)
- MUST define a `BUSINESS_DAY_BOUNDARY_HOUR` constant (default 3) and a private static `currentBusinessDay(): string` helper that returns the current business day as `Y-m-d`
- MUST return one of three shapes:
  - `['state' => 'open', 'register' => CashRegister]`
  - `['state' => 'stale', 'register' => CashRegister]`
  - `['state' => 'closed']`
- MUST return `['state' => 'closed']` when `TenantManager::getCurrentTenant()` is null
- MUST return `['state' => 'stale', 'register' => $stale]` when the most recent `open` register's `open_date` is strictly before the current business day
- MUST order the candidate query by `open_date DESC, id DESC` to be deterministic when more than one row matches
- MUST create the unit test file `tests/Unit/Services/CashRegisterStatusTest.php` with the cases listed in the Tests section
- MUST NOT add a constructor (the class is purely static, like `TenantManager`)
- MUST NOT call `request()->input()` or otherwise depend on the HTTP request — the boundary is product-defined
- SHOULD add a `state` for `'stale'` literal string only as a local const (not a model const) since `stale` is a derived discriminator and is not a stored column value
</requirements>

## Subtasks
- [ ] 02.1 Create `app/Services/CashRegisterStatus.php` with the three-state public API, the `BUSINESS_DAY_BOUNDARY_HOUR` constant, and the `currentBusinessDay()` private helper
- [ ] 02.2 Create `tests/Unit/Services/CashRegisterStatusTest.php` with the cases enumerated in the Tests section
- [ ] 02.3 Verify the test runs in isolation via `php artisan test tests/Unit/Services/CashRegisterStatusTest.php`
- [ ] 02.4 Run the full backend suite to confirm no regression

## Implementation Details

The service body is sketched in the TechSpec "Core Interfaces" section (do not duplicate verbatim — see TechSpec for the exact reference). The unit test must construct the tenant state explicitly via `TenantManager::setCurrentTenant($org)` and clear it in `tearDown()` to avoid leaking state between tests.

The `currentBusinessDay()` helper computes the current business date in PHP's local time zone. The boundary is `now()->setTime(3, 0)`. If `now()` is before 03:00 today, the "current business day" is yesterday's date string.

The `CashRegister` model has the `BelongsToOrganization` trait, which adds a global scope. The service must NOT call `withoutGlobalScopes()` — multi-tenant safety is structural. The unit test asserts the cross-tenant isolation case explicitly.

### Relevant Files
- `app/Services/CashRegisterStatus.php` — new file (~50 lines)
- `tests/Unit/Services/CashRegisterStatusTest.php` — new file (~100 lines)
- `app/Services/TenantManager.php` — read-only reference (existing static singleton at lines 1-35)
- `app/Models/CashRegister.php` — read-only reference (the `BelongsToOrganization` trait at line 13)
- `tests/TestCase.php` — read-only reference (the `setUp` at lines 14-23 that auto-creates a tenant)
- `app/Models/Concerns/BelongsToOrganization.php` — read-only reference (the global scope at lines 14-19)

### Dependent Files
- `app/Http/Controllers/Api/CashRegisterController.php` — will delegate to the new service in task 03
- `app/Http/Controllers/Api/DailyServiceEntryController.php` — will delegate in task 04
- `app/Http/Controllers/Api/CashTransactionController.php` — will delegate in task 04
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php` — will delegate in task 04
- `app/Http/Controllers/Api/DashboardController.php` — may delegate in a follow-up (not in scope)

### Related ADRs
- [ADR-001: Single Source of Truth for Cash Register Status](../adrs/adr-001.md) — the product decision that this service implements
- [ADR-002: CashRegisterStatus Service as the Single Source of Truth](../adrs/adr-002.md) — the design rationale, the rejected alternatives, and the implementation notes

## Deliverables
- `app/Services/CashRegisterStatus.php` with `current()` and the business-day helper
- `tests/Unit/Services/CashRegisterStatusTest.php` with at least 8 cases
- `php artisan test tests/Unit/Services/CashRegisterStatusTest.php` exits 0
- `composer run test` exits 0
- Unit tests with 80%+ coverage **(REQUIRED)** — the new unit test file targets 100% line coverage of the new service
- Integration tests for [feature] **(REQUIRED)** — N/A; integration coverage is added in tasks 03 and 04 (which depend on this task)

## Tests
- Unit tests:
  - [ ] `test_returns_state_closed_when_no_tenant_set` — `TenantManager::clearCurrentTenant()`; `current()` returns `['state' => 'closed']`
  - [ ] `test_returns_state_closed_when_no_open_register_exists`
  - [ ] `test_returns_state_open_when_open_register_exists_for_today`
  - [ ] `test_returns_state_stale_when_open_register_exists_for_yesterday`
  - [ ] `test_prefers_state_open_over_state_stale_when_both_exist` — open register for today AND stale register for yesterday → `open` wins
  - [ ] `test_business_day_boundary_before_0300_returns_previous_day` — when `now()` is 02:30, the boundary is "yesterday" (so today's `open_date` rows are considered stale)
  - [ ] `test_business_day_boundary_at_0300_returns_today` — when `now()` is exactly 03:00, the boundary is today
  - [ ] `test_business_day_boundary_after_0300_returns_today` — when `now()` is 03:01, the boundary is today
  - [ ] `test_does_not_leak_across_tenants` — create an open register in tenant A; set the current tenant to B; `current()` returns `closed`
  - [ ] `test_returns_state_open_with_full_register_payload` — assert the returned `register` object carries `id`, `open_date`, `expected_amount`, `status`
- Integration tests:
  - [ ] `composer run test` → 100% passing (no regression)
  - [ ] `php artisan test tests/Unit/Services/CashRegisterStatusTest.php` → 100% passing
- Test coverage target: >=80% (the new unit test file targets 100% of the new service)
- All tests must pass

## Success Criteria
- All tests passing (the full suite of 353+ existing tests + the new unit test file)
- Test coverage >=80% on the new service (target 100%)
- The service is the only entry point any new code uses to ask "what is the current open register?"
- No controller queries `CashRegister::where('status', 'open')` directly without delegating to the service (verified by a `grep` in code review)
- `composer run test` exits 0
