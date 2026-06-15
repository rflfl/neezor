---
status: pending
title: "Wire drill-down: `DailyEntries.vue` + `DailyServiceEntryController` filter"
type: frontend
complexity: medium
dependencies:
  - task_05
  - task_07
---

# Task 10: Wire drill-down: `DailyEntries.vue` + `DailyServiceEntryController` filter

## Overview
Closes the drill-down loop: the `DailyServiceEntryController::index` action gains a `payment_method` (and optional date-range) filter, and `DailyEntries.vue` reads `payment_method`, `start_date`, and `end_date` from the URL via `useRoute()` and forwards them to the API call. Clicking a row in the new "Pagamentos" tab (task 09) now lands on a pre-filtered list. The `CashTransactionController::index` filter (L28–29) is left as-is — it does not validate and the Form Request already gates input.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add an `if ($request->payment_method)` filter to `app/Http/Controllers/Api/DailyServiceEntryController.php::index` (placement: parallel to the existing `payment_status` filter on L48–50) that scopes the query to the given value, validated against `PaymentMethod::ALL` (silent ignore if invalid)
- MUST add an `if ($request->start_date && $request->end_date)` range filter on `service_date` (placement: parallel to the existing `date` equality filter on L25–42), so the drill-down preserves the report's date range
- MUST read `payment_method`, `start_date`, `end_date` from the URL in `resources/js/Pages/DailyEntries.vue` via `useRoute()` and append them to the existing `api.get('/daily-service-entries?...')` call (L68)
- MUST keep the existing single-day mode working (when no `start_date`/`end_date` is present, the existing `date` param is used as today; the report's drill-down will pass `start_date`/`end_date` and the controller MUST switch to range mode)
- MUST keep the existing prev/next-day buttons (L289, L295) working — they continue to update `selectedDate`; the URL query params are only used as the initial state
- MUST keep the new payment-method filter hidden from the existing UI (no new filter control on `DailyEntries.vue`); the page just honours the URL when navigated from the report
- MUST NOT break the `/today-entries` alias (`routes/api.php:35-36`) — it must continue to work without a `start_date`/`end_date` range
- MUST ship with back-end tests for the new filters and a manual smoke check for the front-end
- MUST pass `composer run test` and `npm run check:imports`
</requirements>

## Subtasks
- [ ] 10.1 Add `if ($request->payment_method) { $query->where('payment_method', $request->payment_method); }` to `DailyServiceEntryController::index` (after the existing `payment_status` block, L48–50)
- [ ] 10.2 Add `if ($request->start_date && $request->end_date) { $query->whereBetween('service_date', [$request->start_date, $request->end_date]); }` to `DailyServiceEntryController::index` (before the single-day block, with `if/elseif` so the range takes precedence)
- [ ] 10.3 In `DailyEntries.vue`, add `import { useRoute, useRouter } from 'vue-router';` (or the Inertia equivalent) and read `route.query.payment_method`, `route.query.start_date`, `route.query.end_date`
- [ ] 10.4 Build a query string that merges the URL params with the existing `date` param; pass to the API call on L68
- [ ] 10.5 On mount, if `route.query.payment_method` is present, update the `selectedDate` initialization logic so the day buttons still work
- [ ] 10.6 Add 4 back-end tests in `DailyEntryApiTest`: `test_index_filters_by_payment_method`, `test_index_filters_by_date_range`, `test_index_rejects_invalid_payment_method_silently`, `test_index_falls_back_to_date_when_no_range`
- [ ] 10.7 Run `composer run test` and `npm run check:imports`; confirm all green

## Implementation Details
See TechSpec "Data Flow" step 5 and the exploration findings on `DailyServiceEntryController::index` (L21–53 — no `payment_method` filter today) and `DailyEntries.vue` (L19, L68 — does not read URL params today). The controller's existing `payment_status` filter is the structural pattern to follow. The drill-down URL shape is `?payment_method=credit&start_date=2026-06-01&end_date=2026-06-07`.

### Relevant Files
- `app/Http/Controllers/Api/DailyServiceEntryController.php` — modify; add 2 filter blocks in `index()`
- `resources/js/Pages/DailyEntries.vue` — modify; read URL query params, forward to API
- `routes/api.php:35-36` — reference (`/today-entries` alias; must keep working)
- `tests/Feature/Api/DailyEntryApiTest.php` — add 4 new tests

### Dependent Files
- `app/Support/PaymentMethod.php` — provides the valid set; the controller silently ignores invalid values (do not 422 from `index`)
- `app/Http/Controllers/Api/ReportsController.php` (task 08) — provides the `payment_methods` data; the drill-down target honours the same values
- `resources/js/Pages/Reports.vue` (task 09) — source of the drill-down click; its row click builds the URL this task now honours

### Related ADRs
- [ADR-001: Add a dedicated "Pagamentos" tab on the Reports page](../adrs/adr-001.md) — the drill-down is part of the tab's user flow
- [ADR-002: Split payment_method.card into credit and debit](../adrs/adr-002.md) — the new `payment_method` values are the valid drill-down filters

## Deliverables
- `app/Http/Controllers/Api/DailyServiceEntryController.php` extended with `payment_method` and `start_date`/`end_date` range filters in `index()`
- `resources/js/Pages/DailyEntries.vue` updated to read URL query params and forward them to the API
- 4 new back-end tests in `DailyEntryApiTest`
- Verification: `composer run test` passes (106 + 4 = 110 tests) **(REQUIRED)**
- Verification: `npm run check:imports` passes **(REQUIRED)**
- Manual smoke check: click a row in the new Pagamentos tab, confirm the daily-entries listing is pre-filtered to the chosen method and date range

## Tests
- Unit tests:
  - [ ] (No new unit tests; the back-end filter is integration-tested end-to-end)
- Integration tests (in `tests/Feature/Api/DailyEntryApiTest.php`):
  - [ ] `test_index_filters_by_payment_method` — seed 3 paid entries with `payment_method = 'credit'`, 2 with `'cash'`; GET `/api/daily-service-entries?payment_method=credit`; assert only the 3 are returned
  - [ ] `test_index_filters_by_date_range` — seed 3 paid entries on `2026-06-01`, 2 on `2026-06-08`; GET `/api/daily-service-entries?start_date=2026-06-01&end_date=2026-06-07`; assert only the 3 are returned
  - [ ] `test_index_rejects_invalid_payment_method_silently` — GET `/api/daily-service-entries?payment_method=bitcoin`; assert HTTP 200 with an empty result (no 422 from `index`)
  - [ ] `test_index_falls_back_to_date_when_no_range` — GET `/api/daily-service-entries?date=2026-06-01` (no `start_date`/`end_date`); assert the single-day behaviour is preserved
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- Clicking a row in the Pagamentos tab lands on `/lancamentos-diarios?payment_method=credit&start_date=...&end_date=...` and the listing shows only the matching entries
- The prev/next-day buttons on `DailyEntries.vue` continue to work (the URL params are used only as initial state)
- `/today-entries` alias still works (no `start_date`/`end_date`)
- All 110 back-end tests pass
- `npm run check:imports` passes
- No new npm dependency
- The end-to-end drill-down is verifiable in the dev environment
