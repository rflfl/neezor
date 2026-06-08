---
provider: manual
pr:
round: 2
round_created_at: 2026-06-05T17:17:39Z
status: resolved
file: app/Http/Controllers/Api/CashRegisterController.php
line: 32
severity: medium
author: claude-code
provider_ref:
---

# Issue 001: CashRegisterController::store uses raw where('status','open') instead of the service

## Review Comment

`app/Http/Controllers/Api/CashRegisterController.php:32-33` checks for an
existing open register with a raw query:

```php
$openCashRegister = CashRegister::where('status', 'open')
    ->first();

if ($openCashRegister) {
    return response()->json([...422 "Já existe um caixa aberto"...]);
}
```

This is exactly the kind of ad-hoc query that the TechSpec mandates must go
through `App\Services\CashRegisterStatus::current()`. The fix in this round
correctly migrated `open()`, `update()`, `closeStale()`, and `stale()` to the
service (or to a state-aware equivalent), but `store()` was missed.

The risk of leaving this as-is is a divergence between the "you cannot open
because one is already open" check and the "current open" check used by every
other endpoint. If the service's definition of "current" ever changes (e.g.,
per-org time-zone, configurable business-day boundary), this raw query will
silently disagree with the service and the user will see "Já existe um caixa
aberto" on the create endpoint while the open endpoint shows no register.

The fix mirrors the same pattern used in `closeStale()`:

```php
$status = CashRegisterStatus::current();
if ($status['state'] === CashRegisterStatus::STATE_OPEN) {
    return response()->json([
        'message' => 'Já existe um caixa aberto',
        'errors' => ['opening_amount' => ['Já existe um caixa aberto']],
        'cash_register_state' => $status,
    ], 422);
}
```

Adding `cash_register_state` to the 422 is the right move: it gives the
front-end the same authoritative state the rest of the system uses, and
keeps the discriminated-union contract uniform.

## Triage

- Decision: `VALID`
- Root cause: `store()` method used raw `CashRegister::where('status', 'open')->first()` instead of `CashRegisterStatus::current()`, creating divergence from other endpoints that use the business-day-aware service.
- Fix: Replaced raw query with `CashRegisterStatus::current()` check for `STATE_OPEN`, matching the pattern used in `closeStale()`. Added `cash_register_state` to the 422 response for frontend consistency.
- Tests: Updated `test_prevents_opening_when_already_open` to use `openToday()` factory state (guarantees business-day alignment) and assert `cash_register_state` in response. Added `test_allows_opening_when_only_stale_register_exists` to verify that old behavior allowing stale register creation is now properly supported.
- Verification: All 396 tests pass (4 pre-existing skips), 25 CashRegisterApiTest assertions pass.
