---
status: completed
title: Update CashRegisterController + add closeStale + stale list + policy + routes + tests
type: backend
complexity: high
dependencies:
  - task_02
---

# Task 03: Update CashRegisterController + add closeStale + stale list + policy + routes + tests

## Overview

Update `App\Http\Controllers\Api\CashRegisterController` so that `open()` and `update()` delegate to the new `CashRegisterStatus::current()` service, and add two new endpoints: `PUT /api/cash-registers/{cashRegister}/close-stale` (admin-only, requires a reason) and `GET /api/cash-registers/stale` (admin-only, lists all stale open registers for the data-cleanup banner in task 10). The new policy method `closeStale` on `App\Policies\CashRegisterPolicy` gates the close-stale action to admins. The `routes/api.php` file gains the two new routes. The test file is updated and expanded.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST modify `app/Http/Controllers/Api/CashRegisterController.php`:
  - `open()` (lines 100-107) MUST delegate to `CashRegisterStatus::current()` and return its result verbatim (the discriminated union)
  - `update()` (lines 58-89) MUST use `App\Models\CashRegister::STATE_OPEN` and `STATE_CLOSED` constants from task 01 (replace string literals)
  - `update()` MUST continue to set `status = STATE_CLOSED` on successful close
  - Add a new public method `closeStale(Request $request, CashRegister $cashRegister)` that:
    - Calls `$this->authorize('closeStale', $cashRegister)`
    - Validates `reason` (string, min 5 chars, max 500)
    - Verifies the cash register is in the stale state by calling `CashRegisterStatus::current()` and checking the returned register's id matches
    - On success: sets `status = STATE_CLOSED`, `closed_by = $request->user()->id`, `closing_note = $reason`, `counted_amount = expected_amount`, `difference_amount = 0`, and `updated_at = now()` (the existing columns carry the close time)
    - Fires the `CashRegisterClosed` event
    - Returns 200 with the closed register
  - Add a new public method `stale(Request $request)` that:
    - Calls `$this->authorize('viewAny', CashRegister::class)` (or a new policy method `viewStale`)
    - Returns a JSON array of stale open registers (status = open AND open_date < current business day), ordered by `open_date DESC`
- MUST add `closeStale` and `viewStale` methods to `App\Policies\CashRegisterPolicy`:
  - `closeStale(User $user, CashRegister $cashRegister): bool` → returns true only if `$user->isAdmin($cashRegister->organization_id)`
  - `viewStale(User $user): bool` → returns true only if `$user->isAdmin(TenantManager::getTenantId())`
- MUST add the two new routes in `routes/api.php` inside the auth + TenantMiddleware group:
  - `Route::get('/cash-registers/stale', [CashRegisterController::class, 'stale'])->name('cash-registers.stale');` — MUST be placed BEFORE the `apiResource('cash-registers', ...)` line to avoid being swallowed by the `{cashRegister}` route-model binding
  - `Route::put('/cash-registers/{cashRegister}/close-stale', [CashRegisterController::class, 'closeStale'])->name('cash-registers.close-stale');` — same constraint
- MUST update `tests/Feature/Api/CashRegisterApiTest.php`:
  - Update `test_returns_open_cash_register` (line 134) to assert on the new discriminated union shape
  - Update `test_returns_null_when_no_open_cash_register` (line 150) to assert `cash_register_state.state === 'closed'` is NOT returned (still returns 200 with the closed shape)
  - Add `test_open_endpoint_returns_state_stale_when_previous_day_register_open`
  - Add `test_open_endpoint_returns_state_open_for_today`
  - Add `test_close_stale_endpoint_succeeds_for_admin` — admin user, stale register, valid reason → 200, register is closed, closing_note equals reason
  - Add `test_close_stale_endpoint_returns_403_for_attendant` — non-admin user → 403
  - Add `test_close_stale_endpoint_returns_422_for_short_reason` — admin, stale register, reason "x" (1 char) → 422
  - Add `test_close_stale_endpoint_returns_422_for_non_stale_register` — admin, today's open register → 422 (cannot force-close today)
  - Add `test_stale_endpoint_returns_stale_registers_for_admin` — admin → 200 with the list
  - Add `test_stale_endpoint_returns_403_for_attendant`
- MUST NOT change the existing `index`, `store`, `show`, `update`, `destroy` controller methods' semantics (only the string-literal replacements and the `open()` delegation)
- MUST NOT introduce a new column or table
- MUST NOT change the `CashRegister` model's `$fillable` or `$casts`
</requirements>

## Subtasks
- [x] 03.1 Update `CashRegisterController::open()` to delegate to `CashRegisterStatus::current()` and return the result
- [x] 03.2 Update `CashRegisterController::update()` to use the `STATE_*` constants (replace string literals)
- [x] 03.3 Add the `closeStale` controller method with validation, authorization, the state-transition, and the event
- [x] 03.4 Add the `stale` controller method
- [x] 03.5 Add `closeStale` and `viewStale` methods to `CashRegisterPolicy`
- [x] 03.6 Add the two new routes in `routes/api.php` (BEFORE the apiResource)
- [x] 03.7 Update the three existing test cases that assert on the old response shape
- [x] 03.8 Add the seven new test cases listed above
- [x] 03.9 Run `php artisan test --filter=CashRegisterApiTest` and confirm 100% pass (20/20)
- [x] 03.10 Run `composer run test` to confirm no regression (374 passed, 1051 assertions, 0 regressions)

## Implementation Details

The `closeStale` method writes the audit reason to the existing `closing_note` column (per the user's technical-clarification answer). The `counted_amount` is set to `expected_amount` because a force-close is an admin override; there is no counted cash to compare against. The `difference_amount` is 0.

The `stale` endpoint uses the same `CashRegisterStatus::currentBusinessDay()` helper indirectly by filtering `open_date < $today`. The list is returned as a JSON array (not paginated) since the count of stale registers per organization is expected to be small (typically 0-3). If the count grows beyond 20, a follow-up should paginate.

The two new routes MUST be placed BEFORE the `apiResource('cash-registers', CashRegisterController::class)` line, otherwise Laravel will match `GET /cash-registers/stale` against the `show` route with `cashRegister = 'stale'`. The current file already has a precedent: `Route::get('/cash-registers/open', ...)` is placed at line 30, before the apiResource at line 42.

### Relevant Files
- `app/Http/Controllers/Api/CashRegisterController.php` — target file (108 lines). Add 2 new methods, modify `open()` and `update()`.
- `app/Policies/CashRegisterPolicy.php` — target file (33 lines). Add 2 new methods.
- `routes/api.php` — target file (69 lines). Add 2 new routes.
- `tests/Feature/Api/CashRegisterApiTest.php` — target file (173 lines). Update 3 existing tests, add 7 new tests.
- `app/Services/CashRegisterStatus.php` — read-only (introduced in task 02).
- `app/Models/CashRegister.php` — read-only (the constants from task 01).
- `app/Models/User.php` — read-only (the `isAdmin()` method at line 93).

### Dependent Files
- `app/Events/CashRegisterClosed.php` — read-only. The `closeStale` method fires this event.
- `app/Listeners/SendCashRegisterClosedSummary.php` — read-only. The listener continues to work; it filters by `pivot->role === 'admin'` so it is unaffected.
- `resources/js/Components/CashRegisterStatusBanner.vue` (new in task 08) — calls `PUT /api/cash-registers/{id}/close-stale` from the admin action.
- `resources/js/Pages/CashRegister.vue` (modified in task 09) — calls `applyOpenChange()` after a successful close.
- `resources/js/Pages/*` (new banner in task 10) — calls `GET /api/cash-registers/stale` on mount to populate the cleanup banner.

### Related ADRs
- [ADR-001: Single Source of Truth for Cash Register Status](../adrs/adr-001.md) — the product decision that drives the close-stale action.
- [ADR-002: CashRegisterStatus Service as the Single Source of Truth](../adrs/adr-002.md) — the service used in `open()` and `closeStale()`.
- [ADR-003: 422 with cash_register_state Envelope for Write-Failure Responses](../adrs/adr-003.md) — the response shape used in `close-stale` when the register is not actually stale.

## Deliverables
- `app/Http/Controllers/Api/CashRegisterController.php` updated with 2 new methods and the `open()` / `update()` modifications
- `app/Policies/CashRegisterPolicy.php` updated with 2 new methods
- `routes/api.php` updated with 2 new routes
- `tests/Feature/Api/CashRegisterApiTest.php` updated with 7 new tests and 3 modified tests
- `composer run test` exits 0
- `php artisan test --filter=CashRegisterApiTest` exits 0
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A; the new logic is exercised via the new feature tests
- Integration tests for [feature] **(REQUIRED)** — the 7 new test cases listed in the Tests section

## Tests
- Unit tests:
  - [ ] N/A — controllers and policies are tested via feature tests in this project
- Integration tests:
  - [ ] `test_open_endpoint_returns_state_open_for_today` — create today's open register; assert `response.state === 'open'` and `response.register.id` matches
  - [ ] `test_open_endpoint_returns_state_stale_when_previous_day_register_open` — create yesterday's open register; assert `response.state === 'stale'` and `response.register.id` matches
  - [ ] `test_open_endpoint_returns_state_closed_when_no_open_register` — no open register; assert `response.state === 'closed'` (and no `register` field)
  - [ ] `test_close_stale_endpoint_succeeds_for_admin` — admin user, stale register, `reason: 'Esqueci de fechar ontem'`; assert 200, register is now `STATE_CLOSED`, `closing_note` equals the reason, `closed_by` is the actor
  - [ ] `test_close_stale_endpoint_returns_403_for_attendant` — non-admin user, stale register; assert 403
  - [ ] `test_close_stale_endpoint_returns_422_for_short_reason` — admin, stale register, `reason: 'x'`; assert 422 with validation error
  - [ ] `test_close_stale_endpoint_returns_422_for_non_stale_register` — admin, today's open register; assert 422 (cannot force-close today)
  - [ ] `test_close_stale_endpoint_does_not_leak_across_tenants` — admin in org A, stale register in org B; assert 404 (route-model binding) or 403
  - [ ] `test_close_stale_fires_cash_register_closed_event` — admin, stale register; assert the event was dispatched (use `Event::fake`)
  - [ ] `test_stale_endpoint_returns_stale_registers_for_admin` — admin, 2 stale registers; assert response is a JSON array of length 2
  - [ ] `test_stale_endpoint_returns_403_for_attendant` — non-admin; assert 403
  - [ ] `test_stale_endpoint_returns_empty_array_for_admin_with_no_stale_registers` — admin, only today's open; assert `[]`
- Manual smoke tests:
  - [ ] As admin, open a stale register scenario (manually update the DB to set `open_date` to yesterday); call `PUT /api/cash-registers/{id}/close-stale` with a reason; confirm 200, the register is closed, and the event is fired
  - [ ] As attendant, call `PUT /api/cash-registers/{id}/close-stale`; confirm 403
- Test coverage target: >=80% (PHPUnit API, unchanged)
- All tests must pass

## Success Criteria
- All tests passing (the new 10 test cases plus the modified 3 existing cases, on top of the 353-test baseline)
- Test coverage >=80% (unchanged)
- The two new endpoints are reachable by admins and forbidden to attendants
- The `open()` endpoint returns the discriminated union
- The `close-stale` action writes the reason to `closing_note`, sets the actor as `closed_by`, and fires the event
- `composer run test` exits 0
