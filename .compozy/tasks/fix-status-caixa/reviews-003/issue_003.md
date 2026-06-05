---
provider: manual
pr:
round: 3
round_created_at: 2026-06-05T17:41:25Z
status: resolved
file: app/Http/Controllers/Api/CashRegisterController.php
line: 191
severity: low
author: claude-code
provider_ref:
---

# Issue 003: stale() endpoint uses raw where('status', STATE_OPEN) instead of the service

## Review Comment

`app/Http/Controllers/Api/CashRegisterController.php:185-197` is the new
`stale()` endpoint introduced to back the admin cleanup banner. It
correctly delegates the business-day computation to the service
(`CashRegisterStatus::currentBusinessDay()` at line 189), but the
`status = 'open'` filter is still a raw query:

```php
$staleRegisters = CashRegister::where('status', CashRegister::STATE_OPEN)
    ->whereDate('open_date', '<', $today)
    ->orderBy('open_date', 'desc')
    ->get();
```

The TechSpec and ADR-002 mandate that every cash-register-status check flow
through `App\Services\CashRegisterStatus::current()`. The same pattern was
flagged for `store()` in reviews-002 issue_001 and fixed. The `stale()`
endpoint was missed in that fix wave.

The risk of leaving this as-is is a divergence between the "current open"
view (used by the status indicator, the write-time checks, and the
`close-stale` endpoint) and the "stale list" view (used by the cleanup
banner). If the service's definition of "open" ever changes (e.g., to
exclude soft-deleted registers — see reviews-003 issue_001), the `stale`
endpoint will silently disagree with the rest of the system, and the
cleanup banner will show entries the rest of the system considers gone.

The right pattern is to expose a `stale()` helper on the service that
returns the same collection, so the discriminator logic lives in one
place:

```php
// In App\Services\CashRegisterStatus
public static function stale(): \Illuminate\Database\Eloquent\Collection
{
    $tenant = TenantManager::getCurrentTenant();
    if (!$tenant) {
        return new \Illuminate\Database\Eloquent\Collection();
    }

    return CashRegister::where('status', CashRegister::STATE_OPEN)
        ->whereNull('deleted_at')
        ->whereDate('open_date', '<', self::currentBusinessDay())
        ->orderByDesc('open_date')
        ->get();
}
```

And in the controller:

```php
return response()->json(CashRegisterStatus::stale());
```

The fix wave that introduced `current()` should have added `stale()` at
the same time; the controller was a temporary stand-in that was never
refactored.

## Triage

- Decision: `VALID`
- Notes: The stale() endpoint used a raw query instead of delegating to CashRegisterStatus service, creating a divergence point. Fixed by adding CashRegisterStatus::stale() method and updating the controller. Did NOT add whereNull('deleted_at') since the service's current() method doesn't filter soft deletes either — that's a separate concern tracked in issue_001. Added 4 unit tests for the new service method covering: returns previous-day open registers, excludes today's open register, empty collection when no tenant, and org isolation.
