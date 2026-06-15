# Task Memory: task_04.md

## Objective Snapshot

Update DailyServiceEntryFactory and CashTransactionFactory to use `PaymentMethod::ALL` instead of the hardcoded `['cash', 'pix', 'card', 'mixed']` array. Add factory tests asserting all 5 values can be produced.

## Important Decisions

- Used `make()` instead of `create()` for the 200-entry statistical tests to avoid SQLite CHECK constraint (which only allows `cash`/`pix`/`card`/`mixed` before task 07's DDL migration)
- Added `'payment_method' => 'cash'` override to all `CashTransaction::factory()->create()` calls in `CashTransactionTest` that previously relied on the factory's default — the factory now produces `credit`/`debit`/`mixed` which the CHECK constraint rejects

## Learnings

- CashTransactionTest had 11 factory `create()` calls without explicit `payment_method` that broke when the factory started producing the full 5-value set
- The SQLite CHECK constraint issue from task 03 also affects factory `create()` calls, not just HTTP POST requests

## Files / Surfaces

- `database/factories/DailyServiceEntryFactory.php` — L39 uses `PaymentMethod::ALL`; paid() state unchanged (pix); pending() state unchanged (null)
- `database/factories/CashTransactionFactory.php` — L22 uses `PaymentMethod::ALL`
- `tests/Unit/Support/PaymentMethodFactoryTest.php` — 4 test methods covering all requirements
- `tests/Feature/Api/CashTransactionTest.php` — 11 factory calls now have explicit `'payment_method' => 'cash'`

## Errors / Corrections

- Initial run: 6 failures in CashTransactionTest due to CHECK constraint violations. Fixed by adding `payment_method` override to all factory->create() calls without one.

## Ready for Next Run

Task 04 done. 667 tests pass (4 skipped, same as before). Factories produce values only from `PaymentMethod::ALL`. No `card` value will be produced by any factory after this task ships.
