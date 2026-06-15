---
status: completed
title: Align `DashboardController` and `ReportsController` with `CashRegisterStatus::current()` + fix `opened_at` bug
type: backend
complexity: medium
dependencies: []
---

# Task 04: Align `DashboardController` and `ReportsController` with `CashRegisterStatus::current()` + fix `opened_at` bug

## Overview
Replaces the legacy `where('status', 'open')` queries in `DashboardController` and `ReportsController` with `CashRegisterStatus::current()`, so the dashboard's `open_cash_register` field uses the canonical state machine (open / stale / closed) and matches the shape returned by `/api/cash-registers/open`. Also fixes the latent `latest('opened_at')` bug in `ReportsController` that referenced a non-existent column and silently broke the reports endpoint.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST replace the legacy query in `DashboardController::__invoke` at `app/Http/Controllers/Api/DashboardController.php:22-23` (`CashRegister::where('status', 'open')->first()`) with `CashRegisterStatus::current()` (or a direct call to the service's `current()` method)
- MUST set the `open_cash_register` response key at `app/Http/Controllers/Api/DashboardController.php:101-105` to the new shape: the full `{ state, register? }` object returned by `CashRegisterStatus::current()`. When the state is `'closed'`, the value is `{ state: 'closed' }` (no `register` key). When the state is `'open'` or `'stale'`, the value is `{ state, register: { ...full CashRegister row... } }`
- MUST NOT keep the legacy `id / opening_amount / expected_amount` shape — the new shape is the only one returned
- MUST replace the broken query in `ReportsController::__invoke` at `app/Http/Controllers/Api/ReportsController.php:142-144` (`CashRegister::where('status', 'open')->latest('opened_at')->first()`) with `CashRegisterStatus::current()` — this fixes a SQLSTATE[42S22] error (the `opened_at` column does not exist) that was silently breaking the reports endpoint
- MUST set the `open_cash_register` response key in `ReportsController` to the same `{ state, register? }` shape as the dashboard
- MUST NOT add a `register` key when the state is `'closed'` (matches `/api/cash-registers/open` response shape)
- MUST NOT change any other response key in either controller
- MUST NOT add a new Composer dependency
- MUST respect the tenant boundary (the `CashRegisterStatus::current()` helper already does this via the `BelongsToOrganization` global scope and `TenantManager`)
- MUST ship feature tests asserting: the dashboard returns `state = 'stale'` when an open register is from a previous business day, the dashboard returns `state = 'open'` for a current-day register, the dashboard returns `state = 'closed'` when no open register exists, the reports endpoint returns 200 (no SQL error from the `opened_at` bug) and the `open_cash_register` field is present in the new shape (2 test methods)
</requirements>

## Subtasks
- [ ] 4.1 Refactor `DashboardController::__invoke` to call `CashRegisterStatus::current()` and assign the result directly to the `open_cash_register` response key
- [ ] 4.2 Refactor `ReportsController::__invoke` at L142-144 to call `CashRegisterStatus::current()` and assign to `open_cash_register`
- [ ] 4.3 Verify with `php artisan route:list` that no new routes are added
- [ ] 4.4 Add `tests/Feature/Api/DashboardApiTest.php` (if it does not exist) or extend it with 3 new test methods asserting the new shape for the 3 states
- [ ] 4.5 Add `tests/Feature/Api/ReportsTest.php` (if it does not exist) or extend it with 1 new test method asserting the `open_cash_register` field shape
- [ ] 4.6 Run `php artisan test --filter=DashboardApiTest` and `--filter=ReportsTest` and confirm all tests pass

## Implementation Details
See TechSpec "API Endpoints" section for the new shape and the response examples. The `CashRegisterStatus::current()` helper at `app/Services/CashRegisterStatus.php:11-37` already returns the correct shape; the controllers just need to forward it. The `latest('opened_at')` fix is critical: the column does not exist, so the reports endpoint currently throws `SQLSTATE[42S22]: Column not found: 1054 Unknown column 'opened_at' in 'order clause'` on every call. The fix changes the order from undefined to `open_date desc` (per the service's internal ordering).

### Relevant Files
- `app/Http/Controllers/Api/DashboardController.php:22-23, 101-105` — modify
- `app/Http/Controllers/Api/ReportsController.php:142-144` — modify
- `app/Services/CashRegisterStatus.php:11-37` — provides the `current()` helper (unchanged)
- `resources/js/Pages/Dashboard.vue:161-172` — consumes the new `open_cash_register` shape (refactored in task 11)
- `tests/Feature/Api/DashboardApiTest.php` — add or extend tests
- `tests/Feature/Api/ReportsTest.php` — add or extend tests

### Dependent Files
- `resources/js/Pages/Dashboard.vue:161-172` — local status alert removed in task 11; the page stops reading `open_cash_register` for status
- `resources/js/Pages/Dashboard.vue` day/month stats — the day-stats card does not read `open_cash_register` directly; it reads `dashboard.day.*` and `dashboard.month.*` which are unaffected

### Related ADRs
- [ADR-003: Promote the cash register status banner to a global single source of truth](../adrs/adr-003-global-status-banner.md) — drives the alignment of dashboard and reports with `CashRegisterStatus::current()`

## Deliverables
- `app/Http/Controllers/Api/DashboardController.php` updated
- `app/Http/Controllers/Api/ReportsController.php` updated (including the `opened_at` bug fix)
- `tests/Feature/Api/DashboardApiTest.php` extended (or created) with 3 new test methods
- `tests/Feature/Api/ReportsTest.php` extended (or created) with 1 new test method
- Unit + integration tests with 80%+ coverage **(REQUIRED)**

## Tests
- Unit tests:
  - [ ] (Controller alignment is exercised through feature tests; no separate unit test is required)
- Integration tests (in `tests/Feature/Api/DashboardApiTest.php`):
  - [ ] `test_dashboard_open_cash_register_state_open_for_today` — seed a register with `open_date = today` and `status = 'open'`; assert `dashboard.open_cash_register.state = 'open'` and `register.id` matches
  - [ ] `test_dashboard_open_cash_register_state_stale_for_yesterday` — seed a register with `open_date = yesterday` and `status = 'open'`; assert `dashboard.open_cash_register.state = 'stale'` and `register.id` matches
  - [ ] `test_dashboard_open_cash_register_state_closed_when_no_open_register` — no open register; assert `dashboard.open_cash_register.state = 'closed'` and no `register` key
- Integration tests (in `tests/Feature/Api/ReportsTest.php`):
  - [ ] `test_reports_open_cash_register_uses_business_day_filter` — seed a stale register; assert the response is 200 (no SQL error), `open_cash_register.state = 'stale'`, and `register.id` matches
  - [ ] `test_reports_endpoint_returns_200` — minimal fixture; assert the response is 200 (this is a regression for the `opened_at` bug; if the bug returns, the response is 500)
  - [ ] All existing tests in `DashboardApiTest.php` and `ReportsTest.php` (if any) continue to pass; if a test reads the legacy `id / opening_amount / expected_amount` shape, update the assertion to the new `{ state, register? }` shape
- Test coverage target: >=80%
- All tests must pass (`php artisan test --filter=DashboardApiTest` and `php artisan test --filter=ReportsTest`)

## Success Criteria
- `GET /api/dashboard` returns `open_cash_register` in the `{ state, register? }` shape for all 3 states
- `GET /api/reports` returns 200 (no SQL error from the `opened_at` bug) and `open_cash_register` in the same shape
- 3 new dashboard tests pass
- 1 new reports test passes
- The reports endpoint no longer throws `SQLSTATE[42S22]`
- No other response keys are changed in either controller
