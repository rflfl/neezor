---
status: completed
title: Add regression test pinning the listing URL shape
type: backend
complexity: low
dependencies: []
---

# Task 01: Add regression test pinning the listing URL shape

## Overview
Add a new PHPUnit Feature test method to `tests/Feature/Api/DailyEntryApiTest.php` that calls the exact URL the Lançamentos page sends (`GET /api/daily-service-entries?date=YYYY-MM-DD`) and asserts the response contains the expected entries. The test passes today (the API endpoint is healthy) and pins the URL shape so a future regression in the page or the composable that breaks the listing is caught by CI.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add a single new test method `test_lancamentos_page_lists_entries_for_selected_date` to `tests/Feature/Api/DailyEntryApiTest.php`
- MUST use the URL shape `GET /api/daily-service-entries?date=YYYY-MM-DD` where `YYYY-MM-DD` is the current local date in the test's timezone
- MUST use the existing `actingAs($this->user)->getJson(...)` pattern from the suite
- MUST use the `DailyServiceEntry::factory()` builder; MUST override `service_date`, `payment_status` (to avoid the `'paid'` branch creating a `CashRegister` we don't need), and the `customer_id` / `professional_id` / `service_id` set up in `setUp()`
- MUST assert HTTP 200 and that `data` contains exactly 3 entries
- MUST NOT modify any existing test method or the `setUp()` method
- MUST NOT change the back-end, the controller, the model, the factory, or any other file
- MUST pass under the existing `RefreshDatabase` + SQLite in-memory configuration defined in `phpunit.xml`
</requirements>

## Subtasks
- [x] 01.1 Insert a new test method between `test_filters_entries_by_date` and `test_filters_entries_by_payment_status` in `tests/Feature/Api/DailyEntryApiTest.php`
- [x] 01.2 Inside the new method, compute `today()->format('Y-m-d')` and create 3 `DailyServiceEntry` records with `service_date = $today`, `payment_status = 'pending'` (or any non-paid value to skip the auto `CashRegister` factory)
- [x] 01.3 Send `GET /api/daily-service-entries?date={$today}` as the tenant user and assert `200` with `data` length 3
- [x] 01.4 Run the new test in isolation and confirm it passes: `php artisan test --filter=test_lancamentos_page_lists_entries_for_selected_date`
- [x] 01.5 Run the full `DailyEntryApiTest` suite and confirm all 12 tests pass: `php artisan test --filter=DailyEntryApiTest`

## Implementation Details
Insertion point and file structure are fixed; the test follows the existing patterns in the suite. No new imports, helpers, factories, or configuration are required. The `today()` helper is provided globally by Laravel's Carbon proxy and is already used 6 times in the same file. `actingAs` is the standard Laravel testing helper. `RefreshDatabase` is declared on the class.

### Relevant Files
- `tests/Feature/Api/DailyEntryApiTest.php` — insertion point between lines 287 and 289; uses existing class properties `$this->user`, `$this->customer`, `$this->professional`, `$this->service`
- `tests/TestCase.php` — base test case that sets the current tenant; the new test relies on it transparently
- `phpunit.xml` — configures SQLite in-memory + `RefreshDatabase`; no changes needed
- `database/factories/DailyServiceEntryFactory.php` — factory builder used; the test overrides `service_date` and `payment_status` to keep the data deterministic and avoid the auto `CashRegister` factory for `'paid'`
- `app/Http/Controllers/Api/DailyServiceEntryController.php` — `index()` method handles `?date=YYYY-MM-DD` exactly (line 22-23); the test exercises this branch

### Dependent Files
- None. The test is additive; it does not change any other file or test.

### Related ADRs
- [ADR-002: Inline the `/api` prefix on every `api.*` call in `DailyEntries.vue`](../adrs/adr-002.md) — the test pins the URL shape that the page fix in Task 02 must produce
- [ADR-001: Scope the Lançamentos listing fix to the page itself (inline `/api` prefix)](../adrs/adr-001.md) — context: page-only scope, single new test in the existing suite

## Deliverables
- One new test method `test_lancamentos_page_lists_entries_for_selected_date` added to `tests/Feature/Api/DailyEntryApiTest.php`
- The new test passes in isolation
- The full `DailyEntryApiTest` suite (now 12 tests) passes
- Integration test for the page's URL shape **(REQUIRED — this is the test)**

## Tests
- Integration tests:
  - [x] `test_lancamentos_page_lists_entries_for_selected_date` creates 3 entries for today in the current tenant and asserts the exact URL shape `GET /api/daily-service-entries?date={today}` returns 200 with `data` length 3
  - [x] `test_filters_entries_by_date` continues to pass (no modification)
  - [x] `test_filters_entries_by_payment_status` continues to pass (no modification)
  - [x] All other 10 `DailyEntryApiTest` cases continue to pass (no modification)
- Test coverage target: >=80% on the controller's `index` method (already at 100% via the existing 11 tests; the new test adds a fourth call shape)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80%
- The new test `test_lancamentos_page_lists_entries_for_selected_date` passes in isolation
- The full `DailyEntryApiTest` suite (12 tests) passes
- No other file in the codebase was modified

## Implementation Notes

- Test inserted at line 289 (between `test_filters_entries_by_date` and `test_filters_entries_by_payment_status`).
- **Spec deviation (user-approved):** Used `\DB::table('daily_service_entries')->insert(...)` instead of `DailyServiceEntry::factory()->count(3)->create(...)`. Reason: `DailyServiceEntry` has `'service_date' => 'date'` cast, which re-encodes any input to `'Y-m-d 00:00:00'` on storage. The controller's `?date=` filter does string equality `where('service_date', $request->date)`, so a stored `'2026-06-11 00:00:00'` does not match a query of `'2026-06-11'`. Raw `DB::table()` insert preserves the `'Y-m-d'` string. The other factory overrides (payment_status, customer/professional/service) are still applied via the insert array.
- **Latent bug surfaced:** The controller's `?date=` filter (`app/Http/Controllers/Api/DailyServiceEntryController.php:22-23`) has no existing test coverage and would return 0 rows against any data created via the factory/Eloquent. It is functionally broken in production today. Recommend a follow-up to change it to `whereDate('service_date', $request->date)` (MySQL/SQLite-compatible).
- Verification: `php artisan test --filter=DailyEntryApiTest` → 12 passed (39 assertions). Full suite: no new regressions (13 pre-existing failures in `CashRegisterStatusTest` / `CashRegisterApiTest` / `DailyServiceEntryPackageSuggestionTest` — all date-dependent, unrelated to this change; confirmed via `git stash` baseline comparison: 559→560 passed, failures count unchanged).
