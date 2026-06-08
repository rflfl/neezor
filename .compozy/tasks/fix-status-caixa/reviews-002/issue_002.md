---
provider: manual
pr:
round: 2
round_created_at: 2026-06-05T17:17:39Z
status: resolved
file: app/Http/Controllers/Api/CashRegisterController.php
line: 80
severity: medium
author: claude-code
provider_ref:
---

# Issue 002: CashRegisterController::update (normal close) has same TOCTOU race as closeStale

## Review Comment

The `closeStale` method in this controller was fixed in reviews-001 to use
`DB::transaction` + `lockForUpdate()` (lines 126-145). The normal close path
at `app/Http/Controllers/Api/CashRegisterController.php:80-86` was not given
the same treatment:

```php
$cashRegister->update([
    'counted_amount' => $validated['closing_amount'],
    'difference_amount' => $difference,
    'closing_note' => $validated['closing_note'] ?? null,
    'closed_by' => $request->user()->id,
    'status' => CashRegister::STATE_CLOSED,
]);
```

Two concurrent PUT requests to close the same register can both pass the
`$cashRegister->status === CashRegister::STATE_CLOSED` check at line 65, and
both `$cashRegister->update(...)` calls will silently overwrite each other. The
first admin's `closed_by` and `closing_note` are lost, the second admin's
reason and timestamp win, and the audit trail is corrupted.

The fix mirrors what was already done for `closeStale`:

```php
[$closed, $fresh] = DB::transaction(function () use ($cashRegister, $validated, $request) {
    $fresh = CashRegister::whereKey($cashRegister->id)
        ->where('status', CashRegister::STATE_OPEN)
        ->lockForUpdate()
        ->first();
    if (!$fresh) {
        return [false, null];
    }
    $fresh->update([...same fields...]);
    return [true, $fresh];
});

if (!$closed) {
    return response()->json([
        'message' => 'Caixa já está fechado',
        'errors' => ['status' => ['Caixa já está fechado']],
        'cash_register_state' => CashRegisterStatus::current(),
    ], 422);
}

event(new CashRegisterClosed($fresh));
```

Note that the regular close path does NOT need the audit log line (that's a
force-close-specific concern), only the race protection.

## Triage

- Decision: `VALID`
- Root cause: `update` method at line 61-92 had TOCTOU race — two concurrent PUT requests could both pass the pre-update status check and silently overwrite each other's close data.
- Fix: Wrapped close logic in `DB::transaction` with `lockForUpdate()` + pessimistic re-read with `where('status', CashRegister::STATE_OPEN)`, mirroring the `closeStale` fix from reviews-001. No audit log line (force-close-specific concern). Used `$fresh->expected_amount` inside transaction for correctness.
- Tests: Added `test_close_fires_cash_register_closed_event` and `test_prevents_race_condition_double_close`.
