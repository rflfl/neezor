---
status: completed
title: "Add backfill migrations: `card` → `credit`"
type: backend
complexity: low
dependencies:
  - task_01
  - task_04
---

# Task 06: Add backfill migrations: `card` → `credit`

## Overview
Adds two new migration files — one per affected table — that backfill historical `payment_method = 'card'` rows to `'credit'`, which is the most defensible default per ADR-002. The backfill is safe to re-run (it only touches rows that still have `'card'`) and is the first half of ADR-005's two-migration deploy. The schema change (`ALTER TABLE ... MODIFY`) ships separately in task 07.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add two new migration files under `database/migrations/`, one per affected table, with a single-purpose `UPDATE` each
- MUST backfill `daily_service_entries.payment_method = 'card'` to `'credit'`
- MUST backfill `cash_transactions.payment_method = 'card'` to `'credit'` (no-op on fresh installs per ADR-002)
- MUST emit `Log::info('Backfilled N payment_method rows from card to credit', ['count' => N, 'table' => '...'])` per table so the deploy log shows the migration actually did something (per TechSpec monitoring section)
- MUST include a `down()` method that re-runs the inverse update (`credit` → `card`) for reversibility
- MUST NOT touch the `ALTER TABLE` statement; that ships in task 07
- MUST NOT change the column type or add an index
- MUST work in both MySQL and SQLite without branching
- MUST use the timestamp-prefix ordering convention; the new migrations must sort after `2026_06_11_212159_add_unique_index_to_daily_service_entries_appointment_id.php` (the most recent)
- MUST ship with a migration test asserting the backfill runs, counts match, and is reversible
</requirements>

## Subtasks
- [x] 6.1 Create `database/migrations/2026_06_12_000001_backfill_payment_method_card_to_credit_on_daily_service_entries.php` with `up()` UPDATE and `down()` reverse UPDATE
- [x] 6.2 Create `database/migrations/2026_06_12_000002_backfill_payment_method_card_to_credit_on_cash_transactions.php` with `up()` UPDATE and `down()` reverse UPDATE
- [x] 6.3 Add `Log::info` per table with the affected row count
- [x] 6.4 Add a `PaymentMethodBackfillTest` (in `tests/Feature/Api/`) that seeds `'card'` rows, runs the migration, asserts they become `'credit'`, runs `down()`, asserts they revert
- [x] 6.5 Run `php artisan migrate:fresh` in the dev environment and confirm both migrations run cleanly
- [x] 6.6 Run `composer run test` and confirm all green

## Implementation Details
See TechSpec "Development Sequencing" step 6 and ADR-005. Each migration file is single-purpose: a single `DB::table('...')->where('payment_method', 'card')->update(['payment_method' => 'credit'])` plus a `Log::info`. Laravel's chronological filename ordering guarantees backfill runs before the DDL (task 07). Per AGENTS.md, the project uses SQLite in dev/test and MySQL in prod — both drivers support raw `UPDATE`.

### Relevant Files
- `database/migrations/YYYY_MM_DD_HHMMSS_backfill_payment_method_card_to_credit_on_daily_service_entries.php` — new
- `database/migrations/YYYY_MM_DD_HHMMSS_backfill_payment_method_card_to_credit_on_cash_transactions.php` — new
- `database/migrations/2026_04_24_023822_create_daily_service_entries_table.php` — reference (current enum on L25)
- `database/migrations/2026_04_29_203909_create_cash_transactions_table.php` — reference (current enum on L17)

### Dependent Files
- `app/Support/PaymentMethod.php` — provides the `'credit'` constant; not directly imported by the migration (it uses the string literal to avoid the migration depending on a class that may not exist at migration time) but the value MUST match `PaymentMethod::ALL[2]`
- `database/factories/DailyServiceEntryFactory.php`, `database/factories/CashTransactionFactory.php` — updated in task 04 to stop producing `'card'`; the backfill handles the historical data
- Task 07 migrations — read the same backfilled rows; the column still allows `'card'` at this stage

### Related ADRs
- [ADR-002: Split payment_method.card into credit and debit](../adrs/adr-002.md) — the backfill is a direct implementation of the "backfill `card` to `credit`" decision
- [ADR-005: Two-migration enum change (backfill then ALTER)](../adrs/adr-005.md) — this task is the backfill half

## Deliverables
- 2 new migration files (backfill only, no DDL)
- 1 new migration test (`PaymentMethodBackfillTest`)
- Unit + integration tests with 80%+ coverage **(REQUIRED)**

## Tests
- Unit tests:
  - [ ] `PaymentMethodBackfillTest::test_backfill_converts_card_to_credit_on_daily_service_entries` — seed 3 `'card'` rows and 2 `'pix'` rows; run `up()`; assert the 3 became `'credit'`, the 2 are untouched
  - [ ] `PaymentMethodBackfillTest::test_backfill_is_idempotent` — run `up()` twice; assert the second run affects 0 rows (no remaining `'card'`)
  - [ ] `PaymentMethodBackfillTest::test_backfill_is_reversible` — run `up()` then `down()`; assert rows revert to `'card'`
  - [ ] `PaymentMethodBackfillTest::test_backfill_runs_on_cash_transactions` — same pattern for the second table
  - [ ] `PaymentMethodBackfillTest::test_log_info_is_emitted` — assert `Log::info` is called with the expected count
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- Both new migrations exist and run cleanly under `php artisan migrate:fresh`
- Migration test passes for both tables
- `composer run test` (97 + new) is green
- `Log::info` line is emitted with the correct count
- Schema (column type) is NOT changed in this task
