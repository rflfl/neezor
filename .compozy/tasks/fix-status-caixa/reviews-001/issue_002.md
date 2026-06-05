---
provider: manual
pr:
round: 1
round_created_at: 2026-06-05T16:36:26Z
status: resolved
file: app/Http/Controllers/Api/CashRegisterController.php
line: 114
severity: medium
author: claude-code
provider_ref:
---

# Issue 002: closeStale has a TOCTOU race that lets a second admin overwrite the first

## Review Comment

`CashRegisterController::closeStale()` (lines 106-135) reads
`CashRegisterStatus::current()` and then calls `$cashRegister->update(...)` in
two separate round trips. Between the read and the write, another admin (or
the same admin in a second tab) can close the same register. The second
write silently overwrites the first admin's `closed_by` and `closing_note` —
the first admin's reason is lost, and the audit trail is corrupted.

The current guard at line 116 only checks the *id* matches the register the
service considers stale, not that the register is *still* open:

```php
if ($state['state'] !== CashRegisterStatus::STATE_STALE
    || $state['register']->id !== $cashRegister->id) {
    return 422;
}
$cashRegister->update([...]);
```

Fix: gate the update on the still-open status using a conditional update, or
wrap the read and the write in a transaction with a row lock:

```php
DB::transaction(function () use ($cashRegister, $validated, $request, $state) {
    $fresh = CashRegister::whereKey($cashRegister->id)
        ->where('status', CashRegister::STATE_OPEN)
        ->lockForUpdate()
        ->first();
    if (!$fresh) {
        return response()->json([...422 with $state...], 422);
    }
    $fresh->update([...]);
    event(new CashRegisterClosed($fresh));
});
```

The event should fire on the *freshly loaded* model so listeners see the
consistent state.

## Triage

- Decision: `VALID` — TOCTOU race in `closeStale()` confirmed.
- Notes:
  - `CashRegisterStatus::current()` and `$cashRegister->update()` were separate round trips with no locking.
  - Fix wraps the close operation in `DB::transaction()` with `lockForUpdate()`, re-querying the register with `->where('status', CashRegister::STATE_OPEN)` so already-closed registers are rejected with a 422.
  - Event now fires on the freshly-loaded model after the transaction commits.
  - Added test `test_close_stale_endpoint_returns_422_when_register_already_closed` to simulate the race condition.
