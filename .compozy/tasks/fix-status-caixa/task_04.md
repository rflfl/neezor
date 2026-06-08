---
status: completed
title: Update 3 write controllers to delegate + emit cash_register_state on 422
type: backend
complexity: high
dependencies:
    - task_02
---

# Task 04: Update 3 write controllers to delegate + emit cash_register_state on 422

## Overview

Update the three controllers that require an open cash register for certain write operations — `DailyServiceEntryController`, `CashTransactionController`, and `ServicePackagePurchaseController` — to (a) replace their ad-hoc `where('status', 'open')->first()` queries with `App\Services\CashRegisterStatus::current()`, and (b) augment every 422 response in the cash-register-related failure path with a top-level `cash_register_state` field whose value is the same discriminated union. This is the front-end-facing half of the trust boundary fix: when the UI and the backend disagree at write time, the UI gets the backend's authoritative state in the same response.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST update `app/Http/Controllers/Api/DailyServiceEntryController.php`:
  - In `store()` (lines 53-61) and `update()` (lines 128-138), replace `CashRegister::where('status', 'open')->first()` with `CashRegisterStatus::current()` and inspect `$result['state']` to decide whether the open register exists
  - In the two 422 responses that fire when no open register exists, add the top-level `cash_register_state` field with the full result of `CashRegisterStatus::current()`
- MUST update `app/Http/Controllers/Api/CashTransactionController.php`:
  - In `store()` (lines 42-47), `update()` (lines 72-77), and `destroy()` (lines 97-99), apply the same delegation pattern
  - The destroy path currently does not return a 422 (it silently no-ops if the register is closed). Preserve that behavior; only augment 422 responses on `store` and `update`
- MUST update `app/Http/Controllers/Api/ServicePackagePurchaseController.php`:
  - In `store()` (lines 31-37), apply the same delegation pattern
  - Add `cash_register_state` to the 422 response
- MUST keep the `errors.cash_register` array (the user-facing Portuguese string) intact
- MUST keep the `message` field intact
- MUST NOT add a new `cash_register_state` field to non-cash-register-related 422 responses (e.g., 422 for invalid `amount` or `customer_id`)
- MUST keep the existing authorization (`$this->authorize(...)`) calls and the `BelongsToOrganization` global scope behavior intact
- MUST update the existing test files to assert on the new field where applicable
- MUST add new test cases asserting the 422 response includes `cash_register_state` in all three states (`open`, `closed`, `stale`)
</requirements>

## Subtasks
- [ ] 04.1 Modify `DailyServiceEntryController::store()` to use `CashRegisterStatus::current()` and add `cash_register_state` to the 422 response
- [ ] 04.2 Modify `DailyServiceEntryController::update()` to use `CashRegisterStatus::current()` and add `cash_register_state` to the 422 response
- [ ] 04.3 Modify `CashTransactionController::store()` to use `CashRegisterStatus::current()` and add `cash_register_state` to the 422 response
- [ ] 04.4 Modify `CashTransactionController::update()` to use `CashRegisterStatus::current()` and add `cash_register_state` to the 422 response
- [ ] 04.5 Confirm `CashTransactionController::destroy()` still works (it does not return 422; verify it still uses the loaded `$cashRegister` for the expected_amount reversion)
- [ ] 04.6 Modify `ServicePackagePurchaseController::store()` to use `CashRegisterStatus::current()` and add `cash_register_state` to the 422 response
- [ ] 04.7 Update `tests/Feature/Api/DailyServiceEntryPackageSuggestionTest.php` to add 422-with-state test cases
- [ ] 04.8 Update `tests/Feature/Api/CashTransactionTest.php` to add 422-with-state test cases for `store` and `update`
- [ ] 04.9 Add a new test file (or extend existing) for `ServicePackagePurchase` with 422-with-state test cases
- [ ] 04.10 Run the full backend test suite to confirm no regression

## Implementation Details

The replacement pattern is uniform across the three controllers. Where the code currently reads:

```php
$openCashRegister = CashRegister::where('status', 'open')->first();
if (!$openCashRegister) {
    return response()->json([
        'message' => 'Não há caixa aberto...',
        'errors' => ['cash_register' => ['Não há caixa aberto']],
    ], 422);
}
$validated['cash_register_id'] = $openCashRegister->id;
```

It becomes:

```php
$status = CashRegisterStatus::current();
if ($status['state'] !== CashRegisterStatus::STATE_OPEN) {
    return response()->json([
        'message' => 'Não há caixa aberto. Abra o caixa primeiro.',
        'errors' => ['cash_register' => ['Não há caixa aberto']],
        'cash_register_state' => $status,
    ], 422);
}
$validated['cash_register_id'] = $status['register']->id;
```

(The exact code shape is in the TechSpec; do not duplicate it here.)

Note: `CashRegisterStatus::current()` returns `STATE_OPEN` as a local const in the service (not a model const, because `'stale'` is a derived discriminator). The check is therefore `$status['state'] !== 'open'` or a private const inside the service.

The `DailyServiceEntryController` and `ServicePackagePurchaseController` controllers currently use a flat string in the `errors.cash_register` array. The new field `cash_register_state` is additive and does not break the existing `errors` consumer.

For the `CashTransactionController::store()`, the controller looks up the register by the `cash_register_id` provided in the request and then checks if THAT register is closed. The new pattern: look up the register, then check if `CashRegisterStatus::current()` returns the same register (i.e., the current one is the one the user is targeting). If the current is `closed` (no open register at all), reject. If the current is `open` but the user is targeting a stale one, reject with `cash_register_state.state === 'stale'`. The exact semantics are documented in the TechSpec; if the implementation needs to be more permissive, the tests will pin the chosen behavior.

### Relevant Files
- `app/Http/Controllers/Api/DailyServiceEntryController.php` — target file (161 lines). The 422 paths are at lines 57-60 and 132-135.
- `app/Http/Controllers/Api/CashTransactionController.php` — target file (112 lines). The 422 paths are at lines 43-47 and 73-77.
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php` — target file. The 422 path is at lines 34-37.
- `app/Services/CashRegisterStatus.php` — read-only (introduced in task 02).
- `tests/Feature/Api/DailyServiceEntryPackageSuggestionTest.php` — target file. Add new test cases.
- `tests/Feature/Api/CashTransactionTest.php` — target file. Add new test cases.

### Dependent Files
- `resources/js/Components/CashRegisterStatusBanner.vue` (new in task 08) — reads `e.response.data.cash_register_state` to render the error banner.
- `resources/js/composables/useCashRegisterStatus.ts` (new in task 07) — `recordFailure()` is called with the value of `e.response.data.cash_register_state`.
- `resources/js/Pages/DailyEntries.vue`, `CashTransactions.vue` (modified in task 09) — call `recordFailure()` in their `try/catch` blocks.

### Related ADRs
- [ADR-001: Single Source of Truth for Cash Register Status](../adrs/adr-001.md) — the central invariant this task enforces on the write path.
- [ADR-002: CashRegisterStatus Service as the Single Source of Truth](../adrs/adr-002.md) — the service this task delegates to.
- [ADR-003: 422 with cash_register_state Envelope for Write-Failure Responses](../adrs/adr-003.md) — the response shape this task implements; includes the alternatives considered (409, custom header).

## Deliverables
- Three controllers updated to delegate to `CashRegisterStatus::current()` and to emit `cash_register_state` on 422
- New test cases for all three failure paths (open, closed, stale)
- `composer run test` exits 0
- `php artisan test --filter='DailyServiceEntry|CashTransaction|ServicePackagePurchase'` exits 0
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A; the controllers are exercised via feature tests
- Integration tests for [feature] **(REQUIRED)** — the new test cases listed in the Tests section

## Tests
- Unit tests:
  - [ ] N/A — controllers are not unit-tested in this project
- Integration tests:
  - [ ] `test_paid_entry_blocked_when_state_closed_returns_cash_register_state_closed` — POST `/api/daily-service-entries` with `payment_status: 'paid'` and no open register; assert 422 and `cash_register_state.state === 'closed'`
  - [ ] `test_paid_entry_blocked_when_state_stale_returns_cash_register_state_stale_with_register` — create a stale open register; assert 422 and `cash_register_state.state === 'stale'` and `cash_register_state.register.id` matches
  - [ ] `test_paid_entry_succeeds_when_state_open_does_not_include_cash_register_state` — open register today; assert 201; no `cash_register_state` field
  - [ ] `test_cash_transaction_store_blocked_when_state_closed_returns_cash_register_state` — POST `/api/cash-transactions` with `cash_register_id` of a closed register; assert 422 and `cash_register_state.state === 'closed'`
  - [ ] `test_cash_transaction_update_blocked_when_state_closed_returns_cash_register_state` — PUT `/api/cash-transactions/{id}` when the cash register is closed; assert 422 and `cash_register_state`
  - [ ] `test_service_package_purchase_blocked_when_state_closed_returns_cash_register_state` — POST `/api/service-package-purchases` with no open register; assert 422 and `cash_register_state`
- Manual smoke tests:
  - [ ] Open a session, no open register; submit a paid service entry; confirm the 422 response includes the `cash_register_state` field
  - [ ] Open a session with a stale open register; submit a paid service entry; confirm the 422 response includes `cash_register_state.state === 'stale'` and the offending register's data
- Test coverage target: >=80% (PHPUnit API, unchanged)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (unchanged)
- No `CashRegister::where('status', 'open')` literal remains in the three controllers (verified by `grep`)
- Every 422 from the three controllers' cash-register-related failure paths includes the `cash_register_state` field
- `composer run test` exits 0
