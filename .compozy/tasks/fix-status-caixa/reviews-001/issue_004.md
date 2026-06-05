---
provider: manual
pr:
round: 1
round_created_at: 2026-06-05T16:36:26Z
status: resolved
file: app/Http/Controllers/Api/DailyServiceEntryController.php
line: 57
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: Missing cash_register.write_blocked log on 422 paths

## Review Comment

The TechSpec "Monitoring and Observability" section requires a structured log
line on every 422 caused by a cash register mismatch. The five new
`cash_register_state` 422 paths in the controllers do not emit that log.

Affected files and lines (representative file is the first one):

- `app/Http/Controllers/Api/DailyServiceEntryController.php:57-61, 132-136` —
  two paths (`store`, `update`).
- `app/Http/Controllers/Api/CashTransactionController.php:43-47, 77-82` —
  two paths (`store`, `update`).
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php:34-38` —
  one path (`store`).

For each path, add a `Log::channel('security')->warning('cash_register.write_blocked', [...])`
call before the `return response()->json(...)`. The payload should include
`endpoint`, `http_method`, `actor_id`, `organization_id`, and the
`cash_register_state` discriminator value (`open | closed | stale`) and the
offending register id when present:

```php
Log::channel('security')->warning('cash_register.write_blocked', [
    'endpoint' => 'daily-service-entries.store',
    'method' => 'POST',
    'actor_id' => $request->user()->id,
    'organization_id' => TenantManager::getTenantId(),
    'cash_register_state' => $status['state'],
    'cash_register_id' => $status['register']->id ?? null,
]);

return response()->json([
    'message' => '...',
    'errors' => [...],
    'cash_register_state' => $status,
], 422);
```

These lines are the basis for the "Reliability" success metric in the PRD
(zero "Caixa aberto shown but write blocked" incidents) and feed any future
detection of drift between the UI and the backend.

## Triage

- Decision: `VALID`
- Notes: Both `store` (line 58) and `update` (line 142) 422 paths in DailyServiceEntryController now emit `Log::channel('security')->warning('cash_register.write_blocked', [...])` before returning the 422 response. Added `use Illuminate\Support\Facades\Log` and `use App\Services\TenantManager` imports. All 380 tests pass (1070 assertions).
