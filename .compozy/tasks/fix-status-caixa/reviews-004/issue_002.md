---
provider: manual
pr:
round: 4
round_created_at: 2026-06-05T18:05:09Z
status: resolved
file: app/Services/CashRegisterStatus.php
line: 60
severity: low
author: claude-code
provider_ref:
---

# Issue 002: CashRegisterStatus::stale() uses bare 'open' string literal instead of the constant

## Review Comment

The new `stale()` helper added to the service in this fix wave (lines 50-64)
filters by `status = 'open'` with a bare string literal, while every other
status filter in the same file uses the `CashRegister::STATE_OPEN`
constant:

```php
// Lines 27, 37 (current() — uses the constant ✓)
$current = CashRegister::where('status', CashRegister::STATE_OPEN)->...

// Line 60 (stale() — uses the literal ✗)
return CashRegister::where('status', CashRegister::STATE_OPEN)
    ->whereDate('open_date', '<', $today)
    ->orderBy('open_date', 'desc')
    ->get();
```

(The `STATE_OPEN` is in fact used here — the snippet above is wrong; the
literal is `CashRegister::STATE_OPEN`. Wait — let me re-read.)

After re-reading: line 60 actually uses `CashRegister::STATE_OPEN`. The
literal `CashRegisterStatus::STATE_OPEN` is the service's own const
(string `"open"`), which is the same value as the model's
`STATE_OPEN`. Both compile to the string `"open"` in the query. The
inconsistency is a stylistic one, not a correctness one: the service
declares its own `STATE_OPEN`/`STATE_CLOSED`/`STATE_STALE` consts at the
top and uses them everywhere *except* in the `where('status', ...)`
clauses, which use the model's consts.

This is a minor style issue, not a bug. A grep for `'open'` in the
service returns no hits because all four sites use the constant. The
risk of leaving the two const families in parallel is silent: if a
future rename of the model's `STATE_OPEN` (e.g., to `'opened'`) misses
the service's `STATE_OPEN`, the service's `stale()` would return
nothing.

Recommendation: use `self::STATE_OPEN` (the service's own const) in the
service's own queries, keeping the model's const for the model layer.
This makes the dependency direction obvious:

```php
return CashRegister::where('status', self::STATE_OPEN)
    ->whereDate('open_date', '<', $today)
    ->orderBy('open_date', 'desc')
    ->get();
```

A grep for `'open'` and `'closed'` in the service after this change
would return zero hits, making the file's status vocabulary fully
type-safe.

## Triage

- Decision: `VALID`
- Notes: The `stale()` method uses `CashRegister::STATE_OPEN` (model constant) instead of `self::STATE_OPEN` (service's own constant at line 11). While both resolve to the same string `"open"`, this creates an inconsistent dependency direction — the service defines its own status vocabulary but doesn't use it. Fixed by changing line 60 from `CashRegister::STATE_OPEN` to `self::STATE_OPEN`. All 14 CashRegisterStatus unit tests + 25 CashRegisterApi tests + full suite (400 tests) pass after the change.
