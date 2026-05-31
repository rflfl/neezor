---
provider: manual
pr:
round: 1
round_created_at: 2026-05-29T12:00:00Z
status: resolved
file: app/Services/PackageService.php
line: 36
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: Missing row lock in `useSession` transaction

## Review Comment

In `PackageService::useSession()` (line 36), the code wraps `refresh()` → check → `decrement()` inside a database transaction, but does not acquire a row-level lock via `lockForUpdate()`. This creates a time-of-check-time-of-use (TOCTOU) window:

```php
return DB::transaction(function () use ($purchase, $appointmentId, $dailyEntryId) {
    $purchase->refresh();                            // line 36
    if ($purchase->sessions_remaining <= 0) {        // line 37
        throw new \RuntimeException('...');
    }
    $purchase->decrement('sessions_remaining');     // line 39
    return ServicePackageUsage::create([...]);
});
```

Between `refresh()` and `decrement()`, another concurrent request could have already consumed the last session. The unsigned integer constraint on `sessions_remaining` prevents negative values at the database level, but the second request will receive an unhandled SQL error ("Out of range value") rather than a graceful 422 response. Under load, this causes intermittent 500 errors.

**Fix:** Lock the purchase row before checking and decrementing:

```php
return DB::transaction(function () use ($purchase, $appointmentId, $dailyEntryId) {
    $purchase = ServicePackagePurchase::lockForUpdate()->find($purchase->id);
    if ($purchase->sessions_remaining <= 0) {
        throw new \RuntimeException('Nenhuma sessão disponível neste pacote.');
    }
    $purchase->decrement('sessions_remaining');
    return ServicePackageUsage::create([...]);
});
```

This ensures the second concurrent request blocks until the first completes and commits, then correctly sees `sessions_remaining = 0` and throws the expected `RuntimeException` (handled by `UsePackageSessionController` as a 422).

## Triage

- Decision: `valid`
- Notes: TOCTOU race condition confirmed. Replaced `$purchase->refresh()` with `ServicePackagePurchase::lockForUpdate()->find($purchase->id)` inside the transaction. Second concurrent request will block and see `sessions_remaining = 0`, throwing expected RuntimeException. Verified by `use session is atomic` test passing.