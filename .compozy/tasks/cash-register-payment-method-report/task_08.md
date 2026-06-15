---
status: completed
title: "Extend `ReportsController` with `payment_methods` aggregation"
type: backend
complexity: high
dependencies:
    - task_01
    - task_07
---

# Task 08: Extend `ReportsController` with `payment_methods` aggregation

## Overview
Adds a `GROUP BY payment_method` aggregation over paid `daily_service_entries` to `ReportsController::__invoke`, post-processes the rows (label map, zero-fill for missing methods, percentage rounding, sort descending), and exposes a new `payment_methods` array in the JSON response. Implements the server half of the Pagamentos feature (ADR-006) and ships with a new `tests/Feature/Api/ReportsTest.php` covering 9 cases from the TechSpec testing section.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add a `payment_methods` key to the response of `GET /api/reports?start_date=...&end_date=...` (no new route, no new endpoint)
- MUST run the aggregation as a `GROUP BY payment_method` over paid `daily_service_entries` with `whereBetween('service_date', [$start, $end])`, `where('payment_status', 'paid')`, `whereNotNull('payment_method')`, tenant-scoped via the existing `BelongsToOrganization` global scope
- MUST post-process the rows server-side: map `method` → `label` via `PaymentMethod::LABELS`, compute `percentage` against the period total, fill in zero rows for any of the 5 methods absent from the SQL result, sort descending by `total` (ties broken alphabetically by method)
- MUST return rows with the shape `{ method, label, count, total, percentage }` per ADR-006
- MUST round `percentage` to 1 decimal place; the sum of all `percentage` values MUST be in the inclusive range `[99.5, 100.0]` for any fixture (the bound test asserts this)
- MUST keep the existing 9 response keys (`day`, `period`, `open_cash_register`, `top_services`, `top_professionals`, `chart`, `expenses`, `stats`, plus the new `payment_methods`) unchanged in shape and order
- MUST respect the tenant boundary — entries in another tenant are never visible (asserted via test)
- MUST NOT introduce a new query helper class; the aggregation lives inside `__invoke` for now (consistent with the existing controller style)
- MUST NOT add the `start_date` / `end_date` range filter to the drill-down target in this task (that is task 10)
- MUST ship with `tests/Feature/Api/ReportsTest.php` covering the 9 cases listed in the Tests section
- MUST NOT include a `payment_method` field on the `period` key (it is not part of the existing schema; the new array is the right place for it)
</requirements>

## Subtasks
- [ ] 8.1 Add the `payment_methods` aggregation query to `app/Http/Controllers/Api/ReportsController.php::__invoke` (placement: between the `top_professionals` and `chart` blocks, or at the end before the response is returned)
- [ ] 8.2 Add a private method `buildPaymentMethodBreakdown(Collection $rows, float $periodRevenue): array` that post-processes the rows (label map, zero-fill, percentage rounding, sort)
- [ ] 8.3 Add the `payment_methods` key to the response array
- [ ] 8.4 Create `tests/Feature/Api/ReportsTest.php` with the 9 test cases listed in the Tests section
- [ ] 8.5 Run `composer run test` and confirm 97 + 9 = 106 tests pass
- [ ] 8.6 Run `php artisan route:list` and confirm no new routes were added

## Implementation Details
See TechSpec "API Endpoints" and "Testing Approach" sections. The query is auto-tenant-scoped via the `BelongsToOrganization` trait on `DailyServiceEntry`; no explicit `where('organization_id', ...)` is needed. The composite index added in task 07 covers the query (organization_id, payment_status, service_date, payment_method).

### Relevant Files
- `app/Http/Controllers/Api/ReportsController.php` — modify; add aggregation, post-processing helper, response key
- `tests/Feature/Api/ReportsTest.php` — new (9 test cases)
- `app/Models/DailyServiceEntry.php` — unchanged (global scope on the trait)
- `app/Support/PaymentMethod.php` — provides `LABELS` constant used by the post-processing

### Dependent Files
- `resources/js/Pages/Reports.vue` (task 09) — consumes the new `payment_methods` response key
- `app/Models/Concerns/BelongsToOrganization.php` — provides the tenant scope (unchanged)
- `database/factories/DailyServiceEntryFactory.php` — provides the `paid()` and `pending()` states used by the test fixtures

### Related ADRs
- [ADR-001: Add a dedicated "Pagamentos" tab on the Reports page](../adrs/adr-001.md) — drives the requirement for the new key
- [ADR-006: Server-computed `payment_methods` response with labels and percentages](../adrs/adr-006.md) — direct implementation; defines the response shape, the percentage rounding, and the zero-fill behaviour

## Deliverables
- `app/Http/Controllers/Api/ReportsController.php` extended with the new aggregation, post-processing, and response key
- `tests/Feature/Api/ReportsTest.php` (new) with 9 feature tests
- Unit + integration tests with 80%+ coverage **(REQUIRED)**

## Tests
- Unit tests:
  - [ ] (Controller post-processing is exercised by the feature tests below; no separate unit test is required for the helper)
- Integration tests (in `tests/Feature/Api/ReportsTest.php`, `actingAs($user)->getJson('/api/reports?start_date=...&end_date=...')`):
  - [ ] `test_payment_methods_groups_by_payment_method` — seed 6 paid entries across 3 methods, assert 3 rows with correct counts and totals
  - [ ] `test_payment_methods_excludes_pending_entries` — pending entries (status ≠ paid) are excluded
  - [ ] `test_payment_methods_excludes_null_method` — paid entries with `payment_method = null` are excluded
  - [ ] `test_payment_methods_respects_date_range` — entries outside the range are not counted
  - [ ] `test_payment_methods_respects_tenant_boundary` — entries in another tenant are not visible
  - [ ] `test_payment_methods_includes_zero_count_methods` — when no entries for `debit`, the row is still present with `count: 0, total: 0, percentage: 0`
  - [ ] `test_payment_methods_orders_by_total_desc` — `mixed` (zero) is the last row; the rest are in descending `total` order
  - [ ] `test_payment_methods_percentages_sum_to_within_one_percent` — sum of all `percentage` values is in `[99.5, 100.0]`
  - [ ] `test_payment_methods_uses_pt_br_labels` — labels match `PaymentMethod::LABELS`
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- `GET /api/reports?start_date=...&end_date=...` returns the new `payment_methods` array with the correct shape, sorting, labels, and percentage bound
- All 9 new feature tests pass
- `composer run test` is green (97 + 9 = 106 tests)
- No new routes added
- Existing 8 response keys remain unchanged in shape
- Aggregation is tenant-scoped (verified by `test_payment_methods_respects_tenant_boundary`)
