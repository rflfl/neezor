---
status: completed
title: Update factories to the new value set
type: backend
complexity: low
dependencies:
    - task_01
---

# Task 04: Update factories to the new value set

## Overview
Swaps the `randomElement(['cash','pix','card','mixed'])` literals in the two factories to use the new 5-value set from `App\Support\PaymentMethod::ALL`, and updates the `paid` state of the `DailyServiceEntryFactory` to use a value still in the new set. This stops seeders and test fixtures from creating `card` rows going forward, simplifying the backfill in task 06.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST replace the literal `['cash','pix','card','mixed']` in `database/factories/DailyServiceEntryFactory.php:38` with `PaymentMethod::ALL`
- MUST replace the literal `['cash','pix','card','mixed']` in `database/factories/CashTransactionFactory.php:21` with `PaymentMethod::ALL`
- MUST update the `paid()` state in `DailyServiceEntryFactory.php:47` from the literal `'pix'` to one of the new values (keep `'pix'` for minimal change — it remains valid in the new set)
- MUST keep the `pending()` state (`'payment_method' => null` on L56) unchanged
- MUST add a factory test asserting every value in `PaymentMethod::ALL` is producible by the factory
- MUST NOT add new factory states or methods
</requirements>

## Subtasks
- [ ] 4.1 Update `DailyServiceEntryFactory.php:38` to use `PaymentMethod::ALL`
- [ ] 4.2 Verify `DailyServiceEntryFactory.php:47` (`paid()` state) still uses a valid new-set value (`pix`)
- [ ] 4.3 Update `CashTransactionFactory.php:21` to use `PaymentMethod::ALL`
- [ ] 4.4 Add a `PaymentMethodFactoryTest` (or extend an existing test) asserting the factory produces every value in `PaymentMethod::ALL` over a sample of 200 rows
- [ ] 4.5 Run `composer run test` and confirm all green

## Implementation Details
See TechSpec "Impact Analysis" rows for `DailyServiceEntryFactory` and `CashTransactionFactory`. The change is minimal: one line per factory file. The `mixed` value is now in the random pool, which slightly increases the variety of test fixtures.

### Relevant Files
- `database/factories/DailyServiceEntryFactory.php` — modify L38 (and verify L47)
- `database/factories/CashTransactionFactory.php` — modify L21

### Dependent Files
- All existing tests that create paid daily-service-entries or cash-transactions indirectly through the factory — they will start producing `credit`/`debit`/`mixed` rows in addition to the old `cash`/`pix`/`card`. This is intentional and improves test coverage.
- `ProductionSeeder` (`database/seeders/ProductionSeeder.php`) — uses these factories; will produce only new-set values going forward (relevant for the backfill in task 06 — no `card` rows in fresh installs).

### Related ADRs
- [ADR-002: Split payment_method.card into credit and debit](../adrs/adr-002.md) — defines the new value set the factory now produces
- [ADR-003: Add a shared `App\Support\PaymentMethod` class](../adrs/adr-003.md) — provides the constant

## Deliverables
- 2 factory files updated to use `PaymentMethod::ALL`
- 1 new factory test (`PaymentMethodFactoryTest` or equivalent) asserting the 5-value pool
- Unit tests with 80%+ coverage **(REQUIRED)**

## Tests
- Unit tests:
  - [ ] `PaymentMethodFactoryTest::test_daily_service_entry_factory_produces_all_payment_methods` — generate 200 entries, assert every value in `PaymentMethod::ALL` appears at least once (statistical, 200 trials)
  - [ ] `PaymentMethodFactoryTest::test_cash_transaction_factory_produces_all_payment_methods` — same for cash transactions
  - [ ] `PaymentMethodFactoryTest::test_daily_service_entry_paid_state_uses_valid_payment_method` — `DailyServiceEntry::factory()->paid()->create()->payment_method` is in `PaymentMethod::ALL`
  - [ ] `PaymentMethodFactoryTest::test_daily_service_entry_pending_state_has_null_payment_method` — `DailyServiceEntry::factory()->pending()->create()->payment_method` is `null`
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- Both factories produce values only from `PaymentMethod::ALL`
- New factory test passes
- All existing 97 tests still pass (some now produce a wider variety of `payment_method` values; none should fail)
- No `card` value is produced by any factory after this task ships
