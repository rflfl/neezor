---
provider: manual
pr:
round: 1
round_created_at: 2026-06-05T16:36:26Z
status: resolved
file: app/Http/Controllers/Api/CashTransactionController.php
line: 75
severity: high
author: claude-code
provider_ref:
---

# Issue 001: CashTransaction update allows editing a closed register's transaction

## Review Comment

`CashTransactionController::update()` (lines 75-83) replaces the original guard
(`$cashRegister->status === 'closed'` on the transaction's own register) with a
guard on `CashRegisterStatus::current()` (any open register in the org). When a
different cash register is currently open, the function falls through and the
`updateCashRegisterExpectedAmount()` calls at lines 87 and 91 mutate
`expected_amount` on the **transaction's own register**, which may be closed.

Repro: open register A, record a paid transaction, close A (admin force-close
or normal close), open register B (next day), then PUT the transaction. The
closed register A's `expected_amount` is silently decremented then re-incremented
(leaving it unchanged in this case) — but if the amount is changed in the same
PUT, A's `expected_amount` ends up wrong while B is unchanged. The original
guard would have returned 422 in this scenario.

The pre-change semantics — "the transaction's own register must be open" — must
be preserved. The new check should require both conditions:

```php
if ($status['state'] !== CashRegisterStatus::STATE_OPEN
    || $cashRegister->status === CashRegister::STATE_CLOSED
    || $cashRegister->id !== $status['register']->id) {
    return response()->json([...422 with cash_register_state...]);
}
```

Also: `CashTransactionController::destroy()` (lines 96-110) was already
conditioned on the transaction's own register, so it is unaffected — but its
inline `CashRegisterStatus::current()` comparison at line 104 is currently the
ONLY check, which means a delete of a transaction from a closed register while
a different register is open will silently leave the `expected_amount` revert
skipped. This is the same root cause; fixing the `update()` guard and adding
the same check to `destroy()` closes the gap.

## Triage

- Decision: `VALID`
- Notes: The `update()` guard only checks `CashRegisterStatus::current()['state'] !== STATE_OPEN`, which passes when *any* register in the org is open — even if the transaction's own register is closed. This allows mutations to a closed register's `expected_amount`. The `destroy()` method has a related gap: it silently skips the expected_amount revert when the transaction's register doesn't match the open one, rather than rejecting the operation entirely. Both need the same guard: reject if the org has no open register, or the transaction's register is closed, or the transaction's register ID doesn't match the currently open register.
