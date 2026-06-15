# Task Memory: task_06.md

## Objective Snapshot

Two backfill migrations (card -> credit) + PaymentMethodBackfillTest. Complete.

## Important Decisions

- SQLite `enum()` creates DB-level CHECK constraints on tables that have NOT been altered by subsequent migrations. `daily_service_entries` LOST its CHECK constraint due to later migrations (table rebuild). `cash_transactions` still HAS its CHECK constraint. Backfill on `cash_transactions` would fail on SQLite without constraint bypass.
- Added `withoutCheckConstraints()` helper to both migrations using `PRAGMA ignore_check_constraints = ON` (SQLite) and `SET @@sql_mode = ''` (MySQL) to bypass ENUM/CHECK constraints during the backfill UPDATE. Required because backfill writes 'credit' before the DDL migration (task 07) changes the allowed values.
- Used `require`-then-`->up()` pattern in test to invoke migrations directly (not Artisan), giving precise control over up/down without affecting migration batch state.

## Learnings

- ADR-005's "backfill before ALTER" ordering is technically impossible on SQLite tables with CHECK constraints and MySQL ENUM columns. The backfill writes a value ('credit') that the constraint blocks. Constraint bypass (PRAGMA/sql_mode) is required for the migration to actually work.
- The key difference between daily_service_entries (no CHECK constraint) and cash_transactions (has CHECK constraint) on SQLite is that subsequent ALTER migrations on daily_service_entries caused a table rebuild that dropped the original CHECK constraint. cash_transactions hasn't been modified, so its CHECK survived.

## Files / Surfaces

- `database/migrations/2026_06_12_000001_backfill_payment_method_card_to_credit_on_daily_service_entries.php` (new)
- `database/migrations/2026_06_12_000002_backfill_payment_method_card_to_credit_on_cash_transactions.php` (new)
- `tests/Feature/Api/PaymentMethodBackfillTest.php` (new)

## Errors / Corrections

- Initial `cash_transactions` backfill test failed with CHECK constraint violation. Fixed by adding `withoutCheckConstraints()` helper to bypass PRAGMA/sql_mode.
- Both migrations use the same helper for consistency across drivers.
- `PaymentMethod::ALL = ['cash', 'pix', 'credit', 'debit', 'mixed']` — 'card' is NOT in this list (removed in task 01). Test seeds 'card' rows as explicit overrides bypassing the factory default.

## Ready for Next Run

- Task 06 complete. All 5 new tests pass. 672 total tests green.
- Task 07 (DDL migrations) must handle the column MODIFY separately; the backfill now has the data ready.
- The `withoutCheckConstraints()` approach in the backfill migrations is safe because it only affects the current connection/session.
