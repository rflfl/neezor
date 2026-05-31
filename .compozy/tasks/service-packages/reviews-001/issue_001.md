---
provider: manual
pr:
round: 1
round_created_at: 2026-05-29T12:00:00Z
status: resolved
file: app/Http/Controllers/Api/ServicePackagePurchaseController.php
line: 73
severity: high
author: claude-code
provider_ref:
---

# Issue 001: Non-atomic cash register `expected_amount` update

## Review Comment

In `ServicePackagePurchaseController::store()` (line 73), the cash register's `expected_amount` is updated using a non-atomic read-modify-write pattern:

```php
$openCashRegister->expected_amount += $template->price;
$openCashRegister->save();
```

If two admins sell packages simultaneously, both can read the same `expected_amount` value, both add their respective amounts, and both save — resulting in one addition being silently lost. This is a classic race condition in financial data.

The same pattern appears in `DailyServiceEntryController::store()` (line 76) and `DailyServiceEntryController::destroy()` (line 152).

**Fix:** Replace the read-modify-write with Eloquent's atomic `increment()` method:

```php
$openCashRegister->increment('expected_amount', $template->price);
```

This generates a single `UPDATE cash_registers SET expected_amount = expected_amount + ?` SQL statement with row-level locking, eliminating the race condition entirely.

## Triage

- Decision: `valid`
- Notes: Race condition confirmed. Fix: `$openCashRegister->increment('expected_amount', $template->price)` replaces read-modify-write with atomic SQL. Note: same pattern exists in `DailyServiceEntryController` (line 76) but that file is outside this batch scope — documented for future remediation.