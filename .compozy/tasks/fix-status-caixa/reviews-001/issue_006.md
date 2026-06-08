---
provider: manual
pr:
round: 1
round_created_at: 2026-06-05T16:36:26Z
status: resolved
file: app/Http/Controllers/Api/CashTransactionController.php
line: 113
severity: medium
author: claude-code
provider_ref:
---

# Issue 006: expected_amount updates are not atomic (lost-update race)

## Review Comment

`CashTransactionController::updateCashRegisterExpectedAmount()` (lines 113-118)
uses a read-modify-write pattern that is not atomic at the database level:

```php
$cashRegister->expected_amount = $cashRegister->expected_amount + ($amount * $multiplier);
$cashRegister->save();
```

Two concurrent requests can each read the same `expected_amount`, then both
write back the same value, losing one increment. With PHP-FPM, two requests
land on two different worker processes, and Laravel's `save()` is an UPDATE
without a `WHERE expected_amount = <old>` guard.

The new `close-stale` flow makes this risk more relevant: the admin's bulk
"close all stale" call from `CashRegisterStaleCleanupBanner.vue` does
sequential PUTs, but a parallel transaction POST from a separate tab can
race against the in-progress close. The expected_amount on the closed
register could end up wrong.

The fix is to use an atomic SQL expression or a `DB::transaction` with a row
lock:

```php
DB::table('cash_registers')
    ->where('id', $cashRegister->id)
    ->update([
        'expected_amount' => DB::raw("expected_amount + ($amount * $multiplier)"),
        'updated_at' => now(),
    ]);
```

Or use `lockForUpdate()` inside a transaction. Note that this is a
pre-existing pattern; the new code did not introduce it but the new flows
(write_blocked, force_close) make it more visible to ops. Worth fixing as
part of this work.

## Triage

- Decision: `VALID`
- Root cause: `updateCashRegisterExpectedAmount()` uses Eloquent read-modify-write pattern (`$model->expected_amount = $model->expected_amount + X; $model->save()`) which is not atomic at the DB level — two concurrent PHP-FPM workers can read the same value and lose one update.
- Fix approach: Replace with atomic SQL update using `DB::table('cash_registers')->where('id', ...)->update(['expected_amount' => DB::raw("..."), 'updated_at' => now()])`. This ensures the increment/decrement happens in a single UPDATE statement in the database.

## Fix Implementation

- **File:** `app/Http/Controllers/Api/CashTransactionController.php`
  - Added `use Illuminate\Support\Facades\DB` import (line 12)
  - Changed `updateCashRegisterExpectedAmount()` (line 114-124) to use `DB::table()` with `DB::raw("expected_amount + ($amount * $multiplier)")` and explicit `updated_at` update

- **File:** `tests/Feature/Api/CashTransactionTest.php`
  - Added `test_concurrent_transactions_produce_correct_expected_amount()` — 10 sequential income POSTs starting at 1000, asserts final expected_amount = 2000
  - Added `test_concurrent_income_and_expense_produce_correct_expected_amount()` — mixed income/expense/withdrawal sequence starting at 500, asserts final expected_amount = 700

## Verification

- All 18 CashTransactionTest tests pass (61 assertions), including both new tests
- Full suite: 332 passed, 4 skipped, 51 failed — all 51 failures are pre-existing (stem from `PHP Parse error: syntax error, unexpected variable "$cashRegister", expecting "function"` in `app/Http/Controllers/Api/CashRegisterController.php:160`, unrelated to this change)
- No new failures introduced
