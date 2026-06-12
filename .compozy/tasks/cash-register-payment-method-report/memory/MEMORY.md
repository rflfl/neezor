# Workflow Memory

Keep only durable, cross-task context here. Do not duplicate facts that are obvious from the repository, PRD documents, or git history.

## Current State

Task 01-10 complete. All 10 tasks in the payment-method breakdown project are complete. `PaymentMethod::ALL` is used in all 4 PHP validation call sites and both factories. DDL migrations (000003, 000004) are in place: `daily_service_entries` and `cash_transactions` ENUMs expanded to 5 values (`cash`, `pix`, `credit`, `debit`, `mixed`) on MySQL, no-op on SQLite. Composite index `(organization_id, payment_status, service_date, payment_method)` exists on `daily_service_entries`. DailyServiceEntryController::index now supports `payment_method` and `start_date`/`end_date` range filters. DailyEntries.vue reads URL query params and forwards them to the API. The drill-down from the Pagamentos tab on Reports.vue lands on a pre-filtered daily-entries listing.

## Shared Decisions

- Task 06 backfill migrations use a `withoutCheckConstraints()` helper that sets `PRAGMA ignore_check_constraints = ON` on SQLite and `SET @@sql_mode = ''` on MySQL. This is required because the backfill writes 'credit' to columns that still have ENUM/CHECK constraints allowing only 'cash','pix','card','mixed'. Task 07 must remove 'card' from the ENUM after the backfill completes.

## Shared Learnings

- SQLite `enum()` creates a DB-level CHECK constraint that blocks inserting `credit`/`debit`/`mixed` before the DDL migration (task 07). Task 03 regression tests for "succeeds" scenarios use FormRequest-level validation (Validator::make) instead of POST-based HTTP tests to work around this. Task 04 fixes for the same issue: factory statistical tests use `make()` (no persist), and `CashTransactionTest` factory calls pass explicit `'payment_method' => 'cash'` to stay within the current CHECK constraint. Task 07 must update the ENUM/CHECK constraints before any code path that inserts new values can be tested end-to-end.

## Open Risks

## Shared Learnings (cont.)

- `Schema::hasIndex()` works on both SQLite and MySQL. MySQL-specific ENUM MODIFY must be wrapped in `if (DB::getDriverName() === 'mysql')`. Anonymous class `require` pattern for loading migration files in tests is the convention used by PaymentMethodBackfillTest and PaymentMethodEnumChangeTest.

## Handoffs

- Task 03 complete. `Rule::in(PaymentMethod::ALL)` is in place on all 4 validation call sites. The API now rejects `card` with 422 on cash-transactions, daily-service-entries, and service-package-purchases. Task 05 (Vue forms) must update all front-end code that still sends `card` to avoid 422 errors.
- Task 02 (task_02.md) complete. `resources/js/lib/paymentMethod.ts` is ready for tasks 05 (Vue forms) and 09 (Reports tab).
- Task 04 complete. Both factories now use `PaymentMethod::ALL`. No `card` value will be produced by any factory going forward. `PaymentMethodFactoryTest` (4 tests) added. Task 05 (Vue forms) must update front-end code to use the TS mirror.
- Task 09 (Reports.vue pagamentos tab) complete. The drill-down row click navigates to `/lancamentos?payment_method={method}&start_date={start}&end_date={end}` via `router.visit`.
- Task 10 complete. `DailyServiceEntryController::index` now has `start_date`/`end_date` range filter (takes precedence over single-day `date`) and `payment_method` filter (validated against `PaymentMethod::ALL`, silently ignored if invalid). `DailyEntries.vue` reads URL query params via `usePage()` and forwards them to the API; prev/next buttons clear the range mode and restore single-day navigation. 4 new back-end tests added to `DailyEntryApiTest`.
