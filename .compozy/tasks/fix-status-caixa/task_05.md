---
status: completed
title: Update DatabaseSeeder for deterministic cash register states
type: chore
complexity: low
dependencies:
  - task_01
---

# Task 05: Update DatabaseSeeder for deterministic cash register states

## Overview

The current `DatabaseSeeder` randomizes the cash register `status` for historical days (`70% closed, 30% open`). This is the latent data quality issue that lets the bug manifest: a seeded database can have multiple `open` registers across days, which the `open()` endpoint returns as the "first one" — confusing the user. After the fix (tasks 02–04), the new `CashRegisterStatus::current()` correctly distinguishes "open today" from "stale", but the demo experience is cleaner when the seed data has exactly one open register (today's). This task makes the seed deterministic.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST update the cash register creation block in `database/seeders/DatabaseSeeder.php` (lines 127-145) so that:
  - The current day (`$i === 0`) is `STATE_OPEN`
  - All historical days (`$i < 0`) are `STATE_CLOSED`
- MUST use `App\Models\CashRegister::STATE_OPEN` and `STATE_CLOSED` constants from task 01
- MUST NOT change the `counted_amount` / `difference_amount` / `closing_note` logic for closed registers
- MUST NOT change the `opening_amount` / `expected_amount` / `open_time` for today's register
- SHOULD keep the `closed_by` assignment for closed registers (i.e., the owner user)
- MUST NOT add a new file
- MUST NOT change any other entity's seed logic (customers, professionals, services, appointments, daily entries)
</requirements>

## Subtasks
- [x] 05.1 Replace the `$status = $i === 0 ? 'open' : (rand(0, 10) > 2 ? 'closed' : 'open');` line with the deterministic assignment using the constants from task 01
- [x] 05.2 Verify the seeder runs end-to-end via `php artisan db:seed --class=DatabaseSeeder` and produces exactly one `open` register
- [x] 05.3 Run `composer run test` to confirm no regression in the test suite (the seeder is not used by tests, but the test suite must still pass)

## Implementation Details

The change is a single line in the seeder. The factory's `definition()` method (which still randomizes) is not touched — it remains useful for unit tests that want randomized data.

### Relevant Files
- `database/seeders/DatabaseSeeder.php` — target file. The cash register creation block is at lines 127-145.

### Dependent Files
- `database/seeders/ProductionSeeder.php` — read-only. The production seeder does not create cash registers; it only creates the admin user and the default organization. No change needed.

### Related ADRs
- None. This is a data quality cleanup that supports the product behavior defined in ADR-001 but is not architecturally significant.

## Deliverables
- `database/seeders/DatabaseSeeder.php` updated with deterministic status assignment
- Manual verification that `php artisan db:seed` produces exactly one open register
- `composer run test` exits 0
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A; seeders are not unit-tested
- Integration tests for [feature] **(REQUIRED)** — N/A; the existing test suite still passes

## Tests
- Unit tests:
  - [x] N/A — seeders are exercised manually
- Integration tests:
  - [x] `composer run test` → 100% passing
- Manual smoke tests:
  - [x] `php artisan migrate:fresh --seed` → run the full seeder. Query `SELECT id, open_date, status FROM cash_registers ORDER BY open_date DESC LIMIT 5` and confirm exactly one row has `status = 'open'`, and that row's `open_date` is today. All other rows are `status = 'closed'`.
- Test coverage target: N/A (no test code added)
- All tests must pass

## Success Criteria
- All tests passing
- The seeder produces a deterministic cash register history with exactly one open register (today)
- The constants from task 01 are used (no string literals in the seeder)
- No new files added
- `composer run test` exits 0
