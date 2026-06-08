---
provider: manual
pr:
round: 1
round_created_at: 2026-06-05T16:36:26Z
status: resolved
file: app/Http/Controllers/Api/CashRegisterController.php
line: 124
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: closeStale does not emit the mandated audit log line

## Review Comment

The TechSpec "Monitoring and Observability" section explicitly requires:

> Structured log line on every `close-stale` call:
> `Log::info('cash_register.force_close', ['register_id' => ..., 'actor_id' => ..., 'reason' => ..., 'open_date' => ..., 'expected_amount' => ...])`

`CashRegisterController::closeStale()` (lines 124-130) updates the row and fires
the `CashRegisterClosed` event, but never emits a `Log::info` line. The
existing `SendCashRegisterClosedSummary` listener does send an email, but the
log line is the durable audit trail for finance and support and is required by
the TechSpec as well as the security-hardening baseline (which already uses
the `security` log channel for similar events).

Add a single `Log::channel('security')->info('cash_register.force_close', [...])`
call right before the `event(new CashRegisterClosed(...))` line:

```php
Log::channel('security')->info('cash_register.force_close', [
    'register_id' => $cashRegister->id,
    'actor_id' => $request->user()->id,
    'reason' => $validated['reason'],
    'open_date' => $cashRegister->open_date,
    'expected_amount' => $cashRegister->expected_amount,
    'organization_id' => $cashRegister->organization_id,
]);
```

This pairs with Issue 004 to close the observability gaps.

## Triage

- Decision: `valid`
- Notes: The `closeStale()` method (originally lines 106-135) was later rewritten with `DB::transaction()` + `lockForUpdate()` to handle race conditions, but the old method body was left as orphan dead code (lines 159-180). The new method at lines 108-158 dispatches `CashRegisterClosed` at line 155 but never emits the required audit log line. Fix: add `use Illuminate\Support\Facades\Log;` import, insert `Log::channel('security')->info('cash_register.force_close', [...])` before the event call on line 155, and remove the orphan dead code at lines 159-180.
