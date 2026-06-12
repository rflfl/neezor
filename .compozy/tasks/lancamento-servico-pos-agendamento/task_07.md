---
status: completed
title: Wrap DailyServiceEntryController destroy in DB::transaction and lockForUpdate
type: backend
complexity: medium
dependencies:
  - task_02
---

# Task 07: Wrap DailyServiceEntryController destroy in DB::transaction and lockForUpdate

## Overview

Wraps the `expected_amount` decrement in `DailyServiceEntryController::destroy` in the same `DB::transaction` + `lockForUpdate` pattern introduced in task_06, using the shared `adjustCashRegisterExpectedAmount` helper. This fixes the pre-existing race condition where two concurrent DELETE requests could each read the same `expected_amount`, decrement independently, and the second one would persist a stale value. Per ADR-003, both `store` and `destroy` paths must use the same atomic pattern.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST reuse the `adjustCashRegisterExpectedAmount` helper added in task_06
- MUST wrap the `expected_amount` decrement AND the `$dailyServiceEntry->delete()` in a single `DB::transaction` callback
- Inside the transaction, the lock MUST be acquired on the `CashRegister` row, then the entry deleted, then the adjustment committed
- MUST handle the case where the cash register has already been closed between the entry creation and deletion: the helper silently no-ops (already enforced in task_06)
- MUST NOT change the public behavior: HTTP 204 on success, soft-delete the entry
- The operation MUST be reversible in the sense that, if the lock fails or the transaction is rolled back, the entry is NOT deleted
- The `appointments.daily_service_entry_id` link MUST be cleared (set to `null`) on delete (so the appointment becomes eligible for a new launch — Phase 2 may re-think this; MVP behavior: clear the link)
- SHOULD keep the existing behavior that the decrement only happens if `cash_register_id` is set AND `payment_status='paid'` (already enforced; just preserve)
</requirements>

## Subtasks

- 7.1 Wrap the decrement + delete in `DB::transaction` using `adjustCashRegisterExpectedAmount` ✅
- 7.2 Inside the transaction, acquire the `CashRegister` row lock via the helper, then delete the entry ✅
- 7.3 After commit, set `appointments.daily_service_entry_id` to `null` (so the appointment is no longer marked as having a launch) ✅
- 7.4 Verify the existing 3 tests touching `expected_amount` still pass (regression: `test_increments_expected_amount_on_paid`, `test_decrements_expected_amount_on_delete`, and any direct tests of `destroy`) ✅
- 7.5 Verify concurrent DELETE requests do not corrupt `expected_amount` (covered by task_09) ✅

## Implementation Details

See TechSpec "API Endpoints > `POST /api/daily-service-entries` (extended)" and "Implementation Design > Data Models" sections. The current `destroy` is at `app/Http/Controllers/Api/DailyServiceEntryController.php:179-194`. The `CashRegisterController::update` (lines 76-97) is the reference pattern.

The new helper signature (from task_06) is `adjustCashRegisterExpectedAmount(int $cashRegisterId, string $operation, float $amount): void` where `$operation` is `'increment' | 'decrement'`. The destroy path uses `'decrement'`.

### Relevant Files

- `app/Http/Controllers/Api/DailyServiceEntryController.php:179-194` — file and method to modify
- `app/Http/Controllers/Api/DailyServiceEntryController.php` (other parts) — task_06 added the `adjustCashRegisterExpectedAmount` helper to the same class
- `app/Http/Controllers/Api/CashRegisterController.php:76-97` — reference pattern for `DB::transaction` + `lockForUpdate`
- `tests/Feature/Api/DailyEntryApiTest.php` — task_09 may add a concurrent DELETE test; existing tests touching `destroy` are reviewed here

### Dependent Files

- `tests/Feature/Api/DailyEntryApiTest.php` — task_09 verifies the atomic DELETE behavior; this task updates the controller logic

### Related ADRs

- [ADR-003: Correção de race condition no ajuste de `expected_amount` via `DB::transaction` + `lockForUpdate`](adrs/adr-003.md) — Mandates that `destroy` uses the same atomic pattern as `store`

## Deliverables

- Updated `DailyServiceEntryController::destroy` using `DB::transaction` + `lockForUpdate`
- Reuse of the `adjustCashRegisterExpectedAmount` helper from task_06 (no duplication)
- `appointments.daily_service_entry_id` cleared on delete
- All existing 3+ tests touching `expected_amount` and `destroy` pass

## Tests

- Unit tests (covered by task_09):
  - [ ] `DELETE /api/daily-service-entries/{id}` on a paid entry: `expected_amount` decrements by `salon_amount`
  - [ ] `DELETE` on a paid entry whose cash register is already closed: `expected_amount` is NOT decremented (no-op, matches existing behavior, now race-safe)
  - [ ] `DELETE` on a pending entry: no `expected_amount` change
  - [ ] After `DELETE`, `appointments.daily_service_entry_id` is `null` for the linked appointment
  - [ ] Concurrent `DELETE` requests on the same entry: the second one returns 404 (the row is gone); `expected_amount` is decremented exactly once
- Integration tests (task_09):
  - [ ] Regression: existing `test_increments_expected_amount_on_paid`, `test_decrements_expected_amount_on_delete` still pass after the refactor
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- `destroy` uses the same atomic pattern as `store` (no drift between paths)
- `expected_amount` is race-safe under concurrent DELETEs
- The `appointments.daily_service_entry_id` link is cleared on delete
- No regression in any existing test
