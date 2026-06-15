---
status: completed
title: Refactor `CashRegisterController::update()` + emit unified audit log + add `STATE_STALE` to model
type: backend
complexity: medium
dependencies:
    - task_01
---

# Task 02: Refactor `CashRegisterController::update()` + emit unified audit log + add `STATE_STALE` to model

## Overview
Wires `CashRegisterController::update()` to the new `CloseCashRegisterRequest`, replaces the inline validation, and emits the unified `cash_register.closed` audit log line on every successful close with a `force_close` boolean derived from `open_date` (ADR-002, ADR-004). Adds the `STATE_STALE` constant to the `CashRegister` model for symmetry with the service.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST replace the inline `$request->validate([...])` call at `app/Http/Controllers/Api/CashRegisterController.php:71-74` with a `CloseCashRegisterRequest` type-hint on the `update()` method
- MUST preserve the existing closing transaction (`DB::transaction`, `lockForUpdate`, status check) at `app/Http/Controllers/Api/CashRegisterController.php:76-95` unchanged in semantics
- MUST compute `force_close = $fresh->open_date->lt(CashRegisterStatus::currentBusinessDay())` after the transaction commits, using the `Carbon` cast on `open_date`
- MUST emit the audit log via `Log::channel('security')->info('cash_register.closed', $context)` with the full field set: `register_id`, `actor_id`, `force_close`, `counted_amount`, `expected_amount`, `difference_amount`, `closing_note`, `open_date`, `organization_id` (ADR-004)
- MUST NOT emit the audit log on validation failure, on a 4xx response, or on a double-close race
- MUST dispatch the existing `App\Events\CashRegisterClosed` event unchanged
- MUST add `public const STATE_STALE = 'stale';` to `app/Models/CashRegister.php` next to the existing `STATE_OPEN` and `STATE_CLOSED` constants
- MUST keep the `update()` controller signature `(Request $request, CashRegister $cashRegister)` working for any future non-close update payload (the method falls through to `return response()->json($cashRegister)` if no `closing_amount` is present)
- MUST keep the `cash_register_state` envelope in 422 responses (per `cash_register_state` key in the existing 422 paths at `app/Http/Controllers/Api/CashRegisterController.php:108-114`)
- MUST ship feature tests asserting: current-day close emits the log with `force_close=false`; stale close emits the log with `force_close=true`; validation failure does NOT emit; double-close race does NOT emit a second log line
</requirements>

## Subtasks
- [ ] 2.1 Add `public const STATE_STALE = 'stale';` to `app/Models/CashRegister.php` (between `STATE_OPEN` and `STATE_CLOSED`)
- [ ] 2.2 Refactor `CashRegisterController::update()` to type-hint `CloseCashRegisterRequest` instead of `Request`
- [ ] 2.3 Inject the `CloseCashRegisterRequest` validated data into the existing transaction (replace `$validated` with `$request->validated()`)
- [ ] 2.4 After the transaction commits, compute `$forceClose = $fresh->open_date->lt(CashRegisterStatus::currentBusinessDay())` and emit the audit log via `Log::channel('security')->info('cash_register.closed', [...])`
- [ ] 2.5 Add the audit log emission only to the success path (the `if (!$closed) { return ...; }` early return does NOT emit)
- [ ] 2.6 Add feature tests in `tests/Feature/Api/CashRegisterApiTest.php` covering: current-day close audit shape, stale close audit shape, no audit on 422, no audit on double-close race
- [ ] 2.7 Run `php artisan test --filter=CashRegisterApiTest` and confirm all existing tests + 4 new tests pass

## Implementation Details
See TechSpec "Core Interfaces" and "API Endpoints" sections. The `closing_transaction` block in `update()` is unchanged in this task — only the validation source and the log line change. The `STATE_STALE` constant on the model mirrors the constant on `App\Services\CashRegisterStatus`; the service constant is the existing one, the model constant is added for symmetry with `STATE_OPEN` and `STATE_CLOSED`.

### Relevant Files
- `app/Http/Controllers/Api/CashRegisterController.php:66-113` — modify `update()`
- `app/Models/CashRegister.php:11-14` — add `STATE_STALE` constant
- `app/Http/Requests/CloseCashRegisterRequest.php` — produced by task 01, consumed here
- `app/Services/CashRegisterStatus.php:78-90` — `currentBusinessDay()` for the `force_close` derivation
- `app/Events/CashRegisterClosed.php` — dispatched unchanged
- `config/logging.php:130-136` — `security` channel configuration
- `tests/Feature/Api/CashRegisterApiTest.php` — add 4 new test methods

### Dependent Files
- `app/Http/Controllers/Api/CashRegisterController.php:129-188` — `closeStale()` method (deleted in task 03)
- `routes/api.php:33` — `close-stale` route (removed in task 03)
- `resources/js/Components/CashRegisterStaleCleanupBanner.vue` — refactored in task 08 to call the unified close
- `tests/Feature/Api/CashRegisterApiTest.php:285-469` — existing `close-stale` tests (removed in a later test sweep; the cleanup is task 03 + the test file refactor)

### Related ADRs
- [ADR-002: Unify the normal and stale close flows](../adrs/adr-002-unify-close-flow.md) — drives the `update()` refactor
- [ADR-004: Unify the cash register audit log on the `cash_register.closed` event](../adrs/adr-004-audit-log-shape.md) — defines the event name, field set, and emission rule
- [ADR-001: Permit attendants to close stale cash registers](../adrs/adr-001-permit-attendants-close-stale.md) — `force_close=true` is the audit signal for the new attendant capability

## Deliverables
- `app/Http/Controllers/Api/CashRegisterController.php` refactored (validation via FormRequest, audit log emitted)
- `app/Models/CashRegister.php` updated with `STATE_STALE` constant
- `tests/Feature/Api/CashRegisterApiTest.php` extended with 4 new test methods
- Unit + integration tests with 80%+ coverage **(REQUIRED)**

## Tests
- Unit tests:
  - [ ] (Controller is exercised through the feature tests below; no separate unit test is required)
- Integration tests (in `tests/Feature/Api/CashRegisterApiTest.php`, using `\Mockery::mock()` on `\Illuminate\Support\Facades\Log`):
  - [ ] `test_unified_close_audit_log_shape_on_stale_close` — admin closes a stale register; mock `Log::channel('security')` once; assert `info('cash_register.closed', $context)` with `force_close=true`, all 9 fields present, `counted_amount` and `expected_amount` match the request, `closing_note` persisted, `open_date` matches the row
  - [ ] `test_unified_close_audit_log_shape_on_current_day_close` — admin closes a current-day register without a note; assert `info('cash_register.closed', $context)` once with `force_close=false` and `closing_note=null`
  - [ ] `test_unified_close_audit_log_not_emitted_on_validation_failure` — send a body that fails `closing_amount` validation; assert `Log::channel('security')` is never called
  - [ ] `test_unified_close_audit_log_not_emitted_on_double_close` — close a register, then send a second close; assert `Log::channel('security')` is called exactly once
  - [ ] `test_closes_a_cash_register_audit_log_present` — creates a new test method that closes a current-day register without a note and asserts the log line is emitted (regression guard for the log emission not being silently removed)
  - [ ] All existing tests in `CashRegisterApiTest.php` continue to pass without modification, except for `test_close_stale_*` tests which are removed in task 03
- Test coverage target: >=80%
- All tests must pass (`php artisan test --filter=CashRegisterApiTest`)

## Success Criteria
- `CashRegisterController::update()` uses the new FormRequest and emits the unified audit log on success only
- `STATE_STALE` constant exists on the `CashRegister` model
- The 4 new test methods pass
- All existing `CashRegisterApiTest` tests (excluding `close-stale` tests) continue to pass
- No audit log emission on validation failure, double-close race, or 4xx responses
- The `force_close` boolean is correctly derived from `open_date < currentBusinessDay()` at the time of the close
