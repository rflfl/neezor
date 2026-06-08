---
provider: manual
pr:
round: 5
round_created_at: 2026-06-05T18:25:48Z
status: resolved
file: app/Http/Controllers/Api/CashTransactionController.php
line: 99
severity: low
author: claude-code
provider_ref:
---

# Issue 001: CashTransactionController::destroy() does not call authorize('update', $cashRegister) like store/update do

## Review Comment

The fix wave added the new state-and-register check to
`CashTransactionController::destroy()` (lines 99-122) so the controller
correctly rejects deletion when the current cash register is closed or
points to a different register. The check is correct, but the controller
still omits the `update` policy check that the other mutating methods
call.

`store()` at line 52:

```php
$cashRegister = $status['register'];
$this->authorize('update', $cashRegister);
```

`update()` at line 74 (relies on the model-route-binded register being
authorized at the parent policy level, but the equivalent pattern holds):

```php
$this->authorize('update', $cashRegister);
```

`destroy()` at line 99-122 (the new code):

```php
public function destroy(CashTransaction $cashTransaction)
{
    $this->authorize('delete', $cashTransaction);

    $cashRegister = $cashTransaction->cashRegister;
    // ... new state/register check ...
    $this->updateCashRegisterExpectedAmount($cashRegister, $cashTransaction->type, -$cashTransaction->amount);
    $cashTransaction->delete();
}
```

`destroy()` only calls `authorize('delete', $cashTransaction)`. It does
**not** call `authorize('update', $cashRegister)` before mutating
`expected_amount` via the atomic SQL helper.

In practice the user is in the same org as the register (else they
couldn't have created the transaction), so the `update` policy would
pass — the behavior is correct, but the explicit check is missing.
Two reasons to add it for defense-in-depth:

1. **Code review clarity**: A future developer reading `destroy()` sees
   that `expected_amount` is being mutated on a `CashRegister` and would
   look for the corresponding `authorize('update', $cashRegister)` call.
   Not finding it, they might assume the controller has a bug or that
   the mutation is un-gated. The explicit call makes the security
   contract visible at the call site.

2. **Consistency**: `store()` and `update()` both call it. `destroy()`
   should too, so the three mutating methods read uniformly.

The fix is one line, placed right after the `cashRegister` is loaded:

```php
public function destroy(CashTransaction $cashTransaction)
{
    $this->authorize('delete', $cashTransaction);

    $cashRegister = $cashTransaction->cashRegister;
    $this->authorize('update', $cashRegister);

    $status = CashRegisterStatus::current();
    // ... rest unchanged ...
}
```

This is a low-severity issue — the runtime behavior is correct today.
The value is in making the security model explicit and uniform.

## Triage

- Decision: `VALID`
- Root cause: `destroy()` was missing `$this->authorize('update', $cashRegister)` before mutating `expected_amount` on the cash register. `store()` and `update()` both have this check.
- Fix: Added `$this->authorize('update', $cashRegister)` right after loading the cash register in `destroy()`. This is defense-in-depth — both the `delete` (transaction) and `update` (register) policies check the same org membership, so runtime behavior is unchanged. The value is code clarity and consistency across the three mutating methods.
- No test changes needed: the `test_deletes_a_transaction()` test already covers successful deletion, and multi-tenant isolation is enforced by the existing `delete` policy on the transaction. Both policies check the same condition (`belongsToOrganization`).
