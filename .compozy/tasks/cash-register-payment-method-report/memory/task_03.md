# Task Memory: task_03.md

Keep only task-local execution context here. Do not duplicate facts that are obvious from the repository, task file, PRD documents, or git history.

## Objective Snapshot

Task 03: Replace 4 duplicated `Rule::in([...])` literals + 2 string-form `'sometimes|in:...'` calls with `Rule::in(PaymentMethod::ALL)`. Update existing test. Add regression coverage.

## Important Decisions

- Regression tests for "succeeds" (credit/debit accepted) use FormRequest-level validation (Validator::make) instead of POST-based HTTP tests, because SQLite's `enum()` CHECK constraint blocks inserting the new values before the DDL migration (task 07).

## Learnings

- SQLite `$table->enum()` creates a CHECK constraint enforced at the DB level. The new values (`credit`, `debit`, `mixed`) cannot be inserted until the constraint is updated (task 07).
- The `card` → 422 POST test works fine because validation happens before DB insert and the error response prevents the INSERT.

## Files / Surfaces

- `app/Http/Requests/StoreCashTransactionRequest.php` — L19: `Rule::in(PaymentMethod::ALL)`
- `app/Http/Requests/UpdateCashTransactionRequest.php` — L19: `Rule::in(PaymentMethod::ALL)`
- `app/Http/Requests/StoreServicePackagePurchaseRequest.php` — L20: `Rule::in(PaymentMethod::ALL)`, updated PT-BR message
- `app/Http/Controllers/Api/DailyServiceEntryController.php` — L74, L212: `['sometimes', 'string', Rule::in(PaymentMethod::ALL)]`
- `tests/Feature/Api/ServicePackageFormRequestTest.php` — L167: `'card'` → `'credit'`
- `tests/Feature/Api/CashTransactionTest.php` — 5 new validation-level tests (accepts credit/debit, rejects card)
- `tests/Feature/Api/DailyEntryApiTest.php` — 4 new tests (3 validation-level, 1 POST-level card→422)

## Errors / Corrections

- Initial POST-based `test_create_with_payment_method_credit_succeeds` failed with PDOException / CHECK constraint. Rewrote as FormRequest validation test.

## Ready for Next Run

Task 03 complete. All 663 tests pass (6 added). No DB migration applied.
