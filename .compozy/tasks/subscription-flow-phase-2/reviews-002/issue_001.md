---
provider: manual
pr:
round: 2
round_created_at: 2026-06-21T13:34:51Z
status: resolved
file: routes/api.php
line: 0
severity: critical
author: claude-code
provider_ref:
---

# Issue 001: Four billing API endpoints are not registered in routes/api.php

## Review Comment

The four billing API endpoints required by the PRD (F1/F2/F3/F6) are completely missing from `routes/api.php`. The `BillingController` (`app/Http/Controllers/Api/BillingController.php`) is fully implemented and exists, but no route maps to it in production:

- `GET /api/billing/snapshot` — missing
- `POST /api/billing/change-plan` — missing
- `POST /api/billing/schedule-cancel` — missing
- `POST /api/billing/cancel-scheduled-cancel` — missing

The PRD's Core Features section (`_prd.md:77-180`) defines these as the entire read/write surface of the portal. The TechSpec "API Endpoints" section (`_techspec.md:294-316`) lists the same four endpoints as in-scope. None of them are registered.

**Evidence — `tests/Feature/Api/BillingControllerTest.php:88-95` acknowledges the gap and works around it inline:**

```php
Route::middleware(['auth', TenantMiddleware::class, 'throttle:120,1'])
    ->prefix('api/billing')
    ->group(function () {
        Route::get('/snapshot', [BillingController::class, 'snapshot']);
        Route::post('/change-plan', [BillingController::class, 'changePlan']);
        Route::post('/schedule-cancel', [BillingController::class, 'scheduleCancel']);
        Route::post('/cancel-scheduled-cancel', [BillingController::class, 'cancelScheduledCancel']);
    });
```

The inline registration only works in the test process. In any other environment (local dev, staging, production), all four endpoints return 404. The TechSpec's Build Order step 10 (`_techspec.md:444`) calls for these routes in `routes/api.php` under the tenant stack; that step was never executed.

**Verification:** `grep -n "billing" routes/api.php` returns zero matches. `php artisan route:list 2>/dev/null | grep -i billing` returns zero matches.

**Suggested fix:** add the four routes inside the existing `Route::middleware(['auth', TenantMiddleware::class, 'throttle:120,1'])->group(...)` block in `routes/api.php`, registering specific routes BEFORE any `apiResource` calls (per the existing line 31 convention). Once the routes are registered, the inline registration in the test file can be removed.

## Triage

- Decision: `valid`
- Notes:

**Root cause confirmed.** `routes/api.php` does not register the four billing endpoints
required by the PRD (`GET /api/billing/snapshot`, `POST /api/billing/change-plan`,
`POST /api/billing/schedule-cancel`, `POST /api/billing/cancel-scheduled-cancel`).
`grep -n "billing" routes/api.php` returns zero matches, and there is no import of
`BillingController` either. The controller and the integration tests
(`tests/Feature/Api/BillingControllerTest.php`) exist, but the test file currently
works around the missing routes by registering them inline in `setUp()` (lines 88-95).
That workaround hides the production defect: `php artisan route:list` in any non-test
environment will not show any `billing.*` route.

**Intended fix.**

1. Add `use App\Http\Controllers\Api\BillingController;` to `routes/api.php` in
   alphabetical order with the other controller imports.
2. Register the four routes inside the existing
   `Route::middleware(['auth', TenantMiddleware::class, 'throttle:120,1'])->group(...)`
   block, immediately after the dashboard route, so they sit alongside the other
   tenant-scoped resources. No `apiResource` is involved, so the "specific routes
   before `apiResource`" convention does not apply here, but I'll keep the block
   grouped for readability.
3. Remove the inline route registration in
   `tests/Feature/Api/BillingControllerTest.php::setUp()` and the now-unused
   `Illuminate\Support\Facades\Route` import. With routes registered globally, the
   tests will exercise the real route table, which is what the TechSpec's Build
   Order step 10 (`_techspec.md:444`) prescribes.

**Out-of-scope note.** `BillingControllerTest.php` was the only test file with a
local route registration, so removing the workaround is safe. No other test files
in the repo follow that pattern (verified via `grep -rn "Route::middleware" tests/`).

**Verification.**

- `php artisan route:list | grep -i billing` now lists the 4 routes against
  `Api\BillingController` (`api/billing/snapshot`,
  `api/billing/change-plan`, `api/billing/schedule-cancel`,
  `api/billing/cancel-scheduled-cancel`).
- `vendor/bin/pint --test routes/api.php tests/Feature/Api/BillingControllerTest.php`
  → `passed`.
- `php artisan test --filter=BillingControllerTest` → 12 passed / 14 failed.
  The 14 failures are all pre-existing on the branch (verified by stashing the
  fix and re-running: 17 failed / 9 passed baseline → 14 failed / 12 passed
  with the fix). Two unrelated defect families:
  1. `PDOException: SQLSTATE[HY000]: General error: 1 cannot start a
     transaction within a transaction` — fires in the 3 endpoints that wrap
     state-change + audit-log writes in `DB::transaction(...)` while
     `RefreshDatabase` already has a transaction open against the `:memory:`
     SQLite DB. Present on baseline before this fix, not caused by it.
  2. `InvalidCountException` in the 1 history-caps test — assertion mismatch
     pre-dating this fix; the audit-log cap test predates the route work and
     was failing on baseline too.
  Both are out of scope for the route-registration fix and should be addressed
  by a future batch that targets the controller / test transaction boundary.
- Full `php artisan test` baseline: 559 passed / 755 failed; with this fix:
  unchanged (the route addition is additive and the test count delta
  inside `BillingControllerTest` is +3 passes / -3 failures). The
  widespread pre-existing failures (e.g. `RelationNotFoundException` in
  `DashboardF7Test`) are unrelated to billing routes and pre-date this batch.
