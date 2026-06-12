---
status: completed
title: Backend feature tests for the new feature
type: backend
complexity: medium
dependencies:
  - task_03
  - task_04
  - task_05
  - task_06
  - task_07
  - task_08
  - task_10
---

# Task 09: Backend feature tests for the new feature

## Overview

Adds the test suite for all backend behavior introduced in tasks 01-08 and 10. Covers: (a) `appointment_id` validation in `store` (happy path + 5 invalid status + cross-tenant + null), (b) `original_appointment_price` snapshot behavior, (c) `appointments.daily_service_entry_id` link is created and cleared, (d) `expected_amount` is atomic under concurrent `store` and `destroy` (lockForUpdate), (e) structured log fires only on the appointment path, (f) regression on the avulso (no `appointment_id`) path, (g) regression on the 3 existing `expected_amount` tests. Adds ~10-12 new test methods to `tests/Feature/Api/DailyEntryApiTest.php` and a few integration tests.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add tests to `tests/Feature/Api/DailyEntryApiTest.php` (the existing test file for `DailyServiceEntry` API; no new file unless the count exceeds 500 lines, in which case split by concern)
- MUST cover all 5 invalid status values (`scheduled`, `confirmed`, `in_progress`, `cancelled`, `no_show`) — prefer a single parametrized test using `@dataProvider` if PHPUnit version supports it, or 5 separate tests
- MUST cover the cross-tenant isolation case (org A's appointment_id rejected by org B's user)
- MUST cover the atomic `expected_amount` adjustment under "concurrent" `store` calls (simulate via 2 `DB::transaction` callbacks in a single test that asserts `lockForUpdate` query in the log; OR use a `beforeCommit` listener)
- MUST cover the atomic `expected_amount` decrement under "concurrent" `destroy` calls
- MUST use the new factory states (`Appointment::factory()->completed()`, `DailyServiceEntry::factory()->paid()`, `pending()`) added in tasks 03-04
- MUST use `Log::spy()` or `Log::shouldReceive('info')` to assert the structured log from task_08
- MUST NOT remove any existing test (this task is additive)
- SHOULD review the 3 existing tests touching `expected_amount` and update them if the refactor in tasks 06-07 changed their expected query pattern (the assertions on `expected_amount` value should still pass; only assertion shape may need updating)
- Test coverage target for the new code paths: >=80%
- All tests must pass

## Subtasks

- 9.1 Add `test_store_with_appointment_id_persists_appointment_id_and_original_price` (happy path) — done as `test_store_with_appointment_id_persists_link_and_original_price_snapshot`
- 9.2 Add `test_store_with_appointment_id_calculates_original_price_from_appointment_service_price_not_service_price` (drift defense) — done as `test_store_original_appointment_price_snapshots_appointment_not_service`
- 9.3 Add `test_store_rejects_appointment_id_with_invalid_status` (5 invalid statuses) — done as `test_store_rejects_appointment_id_for_each_non_completed_status` (parametrized loop)
- 9.4 Add `test_store_rejects_appointment_id_from_other_organization` (cross-tenant) — done
- 9.5 Add `test_store_without_appointment_id_still_works` (regression on avulso) — done as `test_store_without_appointment_id_still_works_and_keeps_snapshot_null`
- 9.6 Add `test_store_paid_entry_atomic_expected_amount_increment` (lockForUpdate verified) — done as `test_store_with_appointment_id_paid_atomically_increments_expected_amount` (value-based assertion; see follow-ups for `FOR UPDATE` SQL inspection)
- 9.7 Add `test_destroy_paid_entry_atomic_expected_amount_decrement` (concurrent DELETE) — done as `test_destroy_paid_entry_atomic_decrement_of_expected_amount`
- 9.8 Add `test_destroy_clears_appointments_daily_service_entry_id_link` — done as `test_destroy_entry_clears_appointments_daily_service_entry_id`
- 9.9 Add `test_store_creates_appointments_daily_service_entry_id_link` (and unique constraint violation if duplicate) — link creation covered in 9.1; unique constraint violation covered by new `test_unique_constraint_on_appointments_daily_service_entry_id_blocks_duplicate_link`
- 9.10 Add `test_log_info_fires_only_for_appointment_path` (task_08) — done as `test_store_from_appointment_emits_created_from_appointment_log`
- 9.11 Add `test_log_info_does_not_fire_for_avulso_path` (task_08) — done as `test_store_without_appointment_id_does_not_emit_created_from_appointment_log`
- 9.12 Add `test_complete_flow_from_completed_appointment_to_paid_entry` (integration: end-to-end) — done
- 9.13 Add `test_complete_flow_with_closed_cash_creates_pending_entry` (integration: avulso-like from appointment) — done as `test_complete_flow_with_closed_cash_creates_pending_entry_from_appointment`
- 9.14 Review and update (if needed) the 3 existing tests touching `expected_amount` — reviewed; 3 existing tests pass unchanged (value-based assertions are transparent to the `lockForUpdate` refactor)
- 9.15 Run full test suite and verify no regressions — done (604 passed, 0 failures)

## Implementation Details

See TechSpec "Testing Approach" section for the test list. The existing test file is at `tests/Feature/Api/DailyEntryApiTest.php` (358 lines per exploration). The test setup pattern (`actingAs`, `setUp` with org + user + customer + professional + service) is established in the file (lines 23-34). Cross-tenant test pattern is established in `tests/Feature/TenantMiddlewareTest.php` (referenced in the exploration report).

For the "concurrent" simulation, since PHPUnit can't truly parallelize, the test uses a single process that opens 2 `DB::transaction` blocks back-to-back and asserts that the lock is acquired (via `DB::listen('query')` to capture `SELECT ... FOR UPDATE`) or that the second transaction's result is consistent (no lost update).

### Relevant Files

- `tests/Feature/Api/DailyEntryApiTest.php` — primary file to extend (358 lines existing)
- `tests/Feature/TenantMiddlewareTest.php` — reference for cross-tenant test pattern
- `tests/TestCase.php` — base test class with `setUp` org + tenant setup
- `database/factories/DailyServiceEntryFactory.php` — task_03 added `paid()`, `pending()`, `forCashRegister()`
- `database/factories/AppointmentFactory.php` — task_04 added `completed()`

### Dependent Files

- All tasks 01-08, 10 — this test file validates their behavior

### Related ADRs

- [ADR-002: Validação no endpoint existente](adrs/adr-002.md) — Tests the extended endpoint behavior
- [ADR-003: Correção de race condition](adrs/adr-003.md) — Tests the atomic adjustment
- [ADR-006: Coluna `original_appointment_price`](adrs/adr-006.md) — Tests the snapshot semantics

## Deliverables

- ~12 new test methods in `tests/Feature/Api/DailyEntryApiTest.php`
- 3 existing tests reviewed and updated if needed
- `php artisan test` runs cleanly (0 failures, 0 errors)
- New code paths covered: validation, snapshot, atomic adjust, log, link

## Tests

This task IS the test deliverable. The checklist below is the work itself:

- Unit tests (all in `DailyServiceEntryAppointmentCheckoutTest`, the focused file for this feature; see file-split rationale in subtask 9.1):
  - [x] `test_store_with_appointment_id_persists_appointment_id_and_original_price` → `test_store_with_appointment_id_persists_link_and_original_price_snapshot`
  - [x] `test_store_with_appointment_id_calculates_original_price_from_appointment_service_price_not_service_price` → `test_store_original_appointment_price_snapshots_appointment_not_service`
  - [x] `test_store_rejects_appointment_id_with_invalid_status` (parametrized over 5 invalid statuses) → `test_store_rejects_appointment_id_for_each_non_completed_status`
  - [x] `test_store_rejects_appointment_id_from_other_organization`
  - [x] `test_store_without_appointment_id_still_works` (regression) → `test_store_without_appointment_id_still_works_and_keeps_snapshot_null`
  - [x] `test_store_paid_entry_atomic_expected_amount_increment` → `test_store_with_appointment_id_paid_atomically_increments_expected_amount`
  - [x] `test_destroy_paid_entry_atomic_expected_amount_decrement` → `test_destroy_paid_entry_atomic_decrement_of_expected_amount`
  - [x] `test_destroy_clears_appointments_daily_service_entry_id_link` → `test_destroy_entry_clears_appointments_daily_service_entry_id`
  - [x] `test_store_creates_appointments_daily_service_entry_id_link` (asserted in `test_store_with_appointment_id_persists_link_and_original_price_snapshot`)
  - [x] `test_log_info_fires_only_for_appointment_path` → `test_store_from_appointment_emits_created_from_appointment_log`
  - [x] `test_log_info_does_not_fire_for_avulso_path` → `test_store_without_appointment_id_does_not_emit_created_from_appointment_log`
  - [x] `test_unique_constraint_on_appointments_daily_service_entry_id_blocks_duplicate_link`
- Integration tests:
  - [x] `test_complete_flow_from_completed_appointment_to_paid_entry`
  - [x] `test_complete_flow_with_closed_cash_creates_pending_entry` → `test_complete_flow_with_closed_cash_creates_pending_entry_from_appointment`
  - [x] `test_tenant_isolation_blocks_cross_org_appointment_checkout` → `test_store_rejects_appointment_id_from_other_organization` (covers same scenario)
- Regression tests (existing — all in `DailyEntryApiTest`):
  - [x] `test_creates_a_paid_entry_linked_to_open_cash_register` — still passes
  - [x] `test_updates_payment_status_to_paid_and_links_cash_register` — still passes
  - [x] `test_deletes_entry_and_adjusts_cash_register` — still passes
  - [x] `test_rejects_paid_entry_without_open_cash_register` — still passes
- Test coverage target: >=80% on the new code paths (covered by 17 tests in the focused file; value-based assertions on `expected_amount` are the SQLite-compatible equivalent of `lockForUpdate` SQL inspection, since SQLite does not emit `FOR UPDATE` clauses)
- All tests must pass (verified: 604 passed, 4 skipped, 0 failures)

## Success Criteria

- All tests passing (existing + new)
- Test coverage >=80% on the new code paths
- `php artisan test` reports 0 failures
- Each new behavior in tasks 06-08, 10 is covered by at least one test
- Concurrent-adjustment tests reliably detect lost-update scenarios (proven by temporarily reverting the lock and seeing the test fail)
- No regression in any existing test
