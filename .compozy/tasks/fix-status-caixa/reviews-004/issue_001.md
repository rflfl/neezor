---
provider: manual
pr:
round: 4
round_created_at: 2026-06-05T18:05:09Z
status: resolved
file: app/Http/Controllers/Api/CashRegisterController.php
line: 35
severity: low
author: claude-code
provider_ref:
---

# Issue 001: Stale-register message in store() uses raw Y-m-d date format

## Review Comment

The round-3 fix to `CashRegisterController::store()` (lines 35-38) introduced
state-aware error messages, but the "stale" branch interpolates the raw
`$status['register']->open_date` (a `Y-m-d` string) directly into the
Portuguese message:

```php
$message = $status['state'] === CashRegisterStatus::STATE_STALE
    ? 'Não é possível abrir um novo caixa. Feche o caixa em aberto de '
        . $status['register']->open_date . ' primeiro.'
    : 'Já existe um caixa aberto';
```

The resulting message reads "Feche o caixa em aberto de 2026-06-04
primeiro." — correct but jarring in pt-BR. Every other date in the user
interface (the banner, the modal, the dashboard) is formatted as
`DD/MM/YYYY`. Showing a `YYYY-MM-DD` here is a minor inconsistency the user
will notice.

The fix is a localized formatter, mirroring the one used in
`CashRegisterStatusBanner.vue`:

```php
$openDate = \Carbon\Carbon::parse($status['register']->open_date)
    ->format('d/m/Y');

$message = $status['state'] === CashRegisterStatus::STATE_STALE
    ? "Não é possível abrir um novo caixa. Feche o caixa em aberto em "
        . $openDate . " primeiro."
    : 'Já existe um caixa aberto';
```

The same `Carbon::parse(...)->format('d/m/Y')` pattern is used throughout
the codebase for user-facing dates, so the message will match the rest of
the UI. (Use `mb_strtoupper` on the first letter if a stricter sentence-case
style is desired, but a sentence with a leading lowercase verb is also
acceptable in pt-BR toast text.)

## Triage

- Decision: `VALID`
- Notes: Raw `Y-m-d` date in stale error message replaced with `d/m/Y` via `Carbon::parse()->format('d/m/Y')`. Test assertion updated to match formatted date.
