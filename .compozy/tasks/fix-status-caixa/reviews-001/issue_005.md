---
provider: manual
pr:
round: 1
round_created_at: 2026-06-05T16:36:26Z
status: resolved
file: app/Http/Controllers/Api/DailyServiceEntryController.php
line: 153
severity: medium
author: claude-code
provider_ref:
---

# Issue 005: DailyServiceEntryController::destroy still uses string literal 'open'

## Review Comment

`app/Http/Controllers/Api/DailyServiceEntryController.php:153` compares the
status of the cash register with the bare string `'open'`:

```php
if ($cashRegister && $cashRegister->status === 'open') {
    $cashRegister->expected_amount -= $dailyServiceEntry->salon_amount;
    $cashRegister->save();
}
```

The TechSpec and the new constants established in task_01 mandate that every
`status` comparison use `CashRegister::STATE_OPEN` (and `STATE_CLOSED`). All
the other controllers (CashRegisterController, CashTransactionController,
ServicePackagePurchaseController) already use the constants; this one
stragglers is the only place in the affected controllers that still uses the
bare literal.

The risk of leaving the literal is silent: if the schema's enum ever gains a
new value (e.g., `'archived'`), this comparison would silently keep matching
`'open'` and continue to revert the expected_amount for archived registers.
Using the constant makes the comparison explicit and searchable.

Replace the literal with the constant:

```php
if ($cashRegister && $cashRegister->status === CashRegister::STATE_OPEN) {
    $cashRegister->expected_amount -= $dailyServiceEntry->salon_amount;
    $cashRegister->save();
}
```

## Triage

- Decision: `valid`
- Root cause: `destroy()` method at line 153 uses bare string literal `'open'` instead of the `CashRegister::STATE_OPEN` constant mandated by the TechSpec.
- Fix: replace `$cashRegister->status === 'open'` with `$cashRegister->status === CashRegister::STATE_OPEN`.
- Test coverage: existing `test_deletes_entry_and_adjusts_cash_register` in `DailyEntryApiTest.php` exercises this code path and will validate the fix with no behavior change.
