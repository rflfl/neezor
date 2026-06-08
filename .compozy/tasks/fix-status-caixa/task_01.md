---
status: completed
title: Add STATE_* constants to CashRegister model
type: backend
complexity: low
dependencies: []
---

# Task 01: Add STATE_* constants to CashRegister model

## Overview

Introduce the `STATE_OPEN` and `STATE_CLOSED` constants on the `App\Models\CashRegister` model. These constants replace the bare `'open'` / `'closed'` string literals that are scattered across controllers, tests, and the seeder. The constants are the building block for every subsequent task: the `CashRegisterStatus` service, the `close-stale` endpoint, the seeder cleanup, and the 422 `cash_register_state` envelope all reference them.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add `STATE_OPEN = 'open'` and `STATE_CLOSED = 'closed'` as public class constants on `App\Models\CashRegister`
- MUST NOT change any other model behavior, fillable list, or cast configuration
- MUST NOT yet replace string literals in controllers, tests, or the seeder (those are owned by later tasks)
- MUST NOT introduce a new column on the `cash_registers` table
- SHOULD add a `STATE_STALE = 'stale'` constant only if it is also persisted on the table — the TechSpec keeps `stale` as a derived discriminator, not a stored value, so this constant is OPTIONAL and not required for this task
</requirements>

## Subtasks
- [ ] 01.1 Open `app/Models/CashRegister.php` and add two public class constants `STATE_OPEN` and `STATE_CLOSED` at the top of the class body, above `$fillable`
- [ ] 01.2 Confirm the existing `$fillable` list is unchanged (no `force_close_reason`, no `closed_at` added)
- [ ] 01.3 Run `php artisan test --filter=CashRegisterApiTest` to confirm no existing test broke
- [ ] 01.4 Run `composer run test` to confirm no regression anywhere

## Implementation Details

This task is a single-file change. No new file is created. The constants are consumed by tasks 02, 03, 04, and 05.

### Relevant Files
- `app/Models/CashRegister.php` — target file (56 lines). Add the two constants above the `$fillable` array at line 15.

### Dependent Files
- `app/Http/Controllers/Api/CashRegisterController.php` — currently uses the literal `'open'` at line 29, 44, 82, 102. NOT changed in this task; replaced in task 03.
- `app/Http/Controllers/Api/DailyServiceEntryController.php` — same; replaced in task 04.
- `app/Http/Controllers/Api/CashTransactionController.php` — same; replaced in task 04.
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php` — same; replaced in task 04.
- `database/factories/CashRegisterFactory.php` — line 30 uses `'open'` / `'closed'`. Updated in task 05.
- `tests/Feature/Api/CashRegisterApiTest.php` — uses string literals; not changed in this task.

### Related ADRs
- [ADR-001: Single Source of Truth for Cash Register Status](../adrs/adr-001.md) — establishes the canonical `open` / `closed` / `stale` value set that these constants encode.
- [ADR-002: CashRegisterStatus Service as the Single Source of Truth](../adrs/adr-002.md) — the service introduced in task 02 imports these constants.

## Deliverables
- `app/Models/CashRegister.php` updated with two new public constants
- `composer run test` exits 0
- `php artisan test --filter=CashRegisterApiTest` exits 0
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A; constants are covered indirectly by every test that touches the cash register domain
- Integration tests for [feature] **(REQUIRED)** — N/A; the existing test suite already covers the affected paths and is the regression baseline

## Tests
- Unit tests:
  - [ ] N/A — no new unit test for the constants themselves; the constants are simple and covered transitively
- Integration tests:
  - [ ] `composer run test` → 100% passing (353 tests, 1006 assertions, the same baseline as before the change)
  - [ ] `php artisan test --filter=CashRegisterApiTest` → all 8 tests still passing
- Test coverage target: >=80% (PHPUnit API, unchanged)
- All tests must pass

## Success Criteria
- All tests passing (no regression)
- Test coverage >=80% (unchanged)
- `grep -n "const STATE" app/Models/CashRegister.php` returns both new constants
- No new files added
- `composer run test` exits 0
