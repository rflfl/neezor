---
provider: manual
pr:
round: 3
round_created_at: 2026-06-05T17:41:25Z
status: resolved
file: app/Http/Controllers/Api/CashRegisterController.php
line: 35
severity: low
author: claude-code
provider_ref:
---

# Issue 002: store() returns the same message for open and stale states

## Review Comment

`app/Http/Controllers/Api/CashRegisterController.php:32-40` rejects a new
register when the current state is either `'open'` or `'stale'`, but the
response message is the same for both:

```php
if ($status['state'] === CashRegisterStatus::STATE_OPEN) {
    return response()->json([
        'message' => 'Já existe um caixa aberto',
        'errors' => ['opening_amount' => ['Já existe um caixa aberto']],
        'cash_register_state' => $status,
    ], 422);
}
```

For a `'stale'` state, the message is technically true (a register is open)
but misleading — the user thinks they can use the open register, when in
fact the back-end returns `'stale'` and the front-end renders the amber
banner with the "ask the admin to close" wording. The mismatch between the
toast ("Já existe um caixa aberto") and the banner ("Existe um caixa em
aberto de ontem… Peça ao administrador para fechá-lo") is jarring.

The fix is a small branch on the discriminator:

```php
if ($status['state'] !== CashRegisterStatus::STATE_CLOSED) {
    $message = $status['state'] === CashRegisterStatus::STATE_STALE
        ? 'Não é possível abrir um novo caixa. Feche o caixa em aberto de '
            . $status['register']->open_date . ' primeiro.'
        : 'Já existe um caixa aberto';

    return response()->json([
        'message' => $message,
        'errors' => ['opening_amount' => [$message]],
        'cash_register_state' => $status,
    ], 422);
}
```

The same shape applies to other 422 paths that currently use a single
message regardless of the discriminator. The front-end renders the right
banner based on `cash_register_state`, but the toast-level message is what
the user sees if the page is mid-render or the banner is below the fold.

## Triage

- Decision: `VALID`
- Notes: Fixed `store()` to reject both OPEN and STALE states with distinct messages. OPEN returns "Já existe um caixa aberto", STALE returns "Não é possível abrir um novo caixa. Feche o caixa em aberto de {date} primeiro." Updated test `test_prevents_opening_when_stale_register_exists` to assert the stale-specific message.
