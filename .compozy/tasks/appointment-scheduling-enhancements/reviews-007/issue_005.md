---
provider: manual
pr:
round: 7
round_created_at: 2026-06-17T19:17:37Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 146
severity: medium
author: claude-code
provider_ref:
---

# Issue 005: storeSeries does not emit observability log events per TechSpec

## Review Comment

The TechSpec section "Monitoring and Observability" (line 277) specifies a concrete observability contract for the new series-creation branch:

> **Series-creation success rate**: log `info` events with `appointment_count` + `package_purchase_id` + `conflicts_count`. No new logger channels; uses the default `stack` channel.

`AppointmentController::storeSeries` (lines 146–216) does not emit any `Log::info` / `Log::warning` / `Log::error` event. The 422 path (race on `useSession`) re-throws a `ValidationException` without logging. The 201 success path returns the response without a single log line.

The legacy `DailyServiceEntryController::store` already follows the same `Log::info('daily_service_entry.created_from_appointment', [...])` pattern at line 159, and `CashRegisterController::close` uses `Log::channel('security')->info('cash_register.closed', [...])` at line 109. These are the project's two precedents for domain-event logging; the new series branch is an outlier.

The gap is operationally important: without the structured log line, the on-call engineer cannot answer basic questions like "how many series were created today?", "how many series landed with N conflicts?", or "is the `useSession` race actually firing in production?" from the default `stack` channel. The PRD's success metric for conflict rate ("≤ 20% of auto-scheduled sessions land on a conflict in steady state") is a data-layer query *today* (per the TechSpec) but the conflict count needs to be measured at creation time — which is exactly the moment `storeSeries` would log.

The fix is one `Log::info` call (or two, if you want to log the 422 race separately).

## Suggested fix

Add a `Log::info` call in the success path and a `Log::warning` call in the 422 path of `storeSeries`. Place the success log after the `try` block (after the `DB::transaction` returns, before the response is built) and the warning log inside the `catch (\RuntimeException $e)` block:

```php
// Success path: after the try/catch, before the final return
Log::info('appointment.series_created', [
    'organization_id' => TenantManager::getTenantId(),
    'package_purchase_id' => $purchase->id,
    'appointment_count' => $sessions->count(),
    'conflicts_count' => count(array_filter($conflicts, fn ($c) => $c['has_conflict'])),
]);

// Inside the catch (\RuntimeException $e) block, before re-throwing
Log::warning('appointment.series_creation_blocked', [
    'organization_id' => TenantManager::getTenantId(),
    'package_purchase_id' => $validated['package_purchase_id'],
    'reason' => $e->getMessage(),
]);
```

Import `Illuminate\Support\Facades\Log` and `App\Services\TenantManager` (the latter is already in scope via `StoreAppointmentSeriesRequest`'s chain, but the controller does not currently use it directly). Both log lines use the default `stack` channel per the TechSpec, which is what `Log::info(...)` / `Log::warning(...)` resolve to.

Add a test in `AppointmentSeriesTest` that asserts the log line is emitted (use `Log::shouldReceive('info')->once()->withArgs(fn ($msg, $ctx) => $msg === 'appointment.series_created' && $ctx['appointment_count'] === 4)`).

## Triage

- Decision: `valid`
- Notes: Confirmed at HEAD: `AppointmentController::storeSeries` (lines 146-216) emits zero `Log::*` calls. The TechSpec at `.compozy/tasks/appointment-scheduling-enhancements/_techspec.md:277` explicitly requires the contract (`appointment_count` + `package_purchase_id` + `conflicts_count` on the default `stack` channel) and the project already follows the same pattern in `DailyServiceEntryController::store` (line 159, `Log::info('daily_service_entry.created_from_appointment', [...])`) and `CashRegisterController::close` (line 109, `Log::channel('security')->info('cash_register.closed', [...])`). The new `storeSeries` branch is the outlier and breaks the observability contract. Fix: add `Log::info('appointment.series_created', [...])` after the `DB::transaction` returns (uses `purchase->id` for `package_purchase_id`, `$sessions->count()` for `appointment_count`, and `count(array_filter($conflicts, fn ($c) => $c['has_conflict']))` for `conflicts_count`); add `Log::warning('appointment.series_creation_blocked', [...])` inside the `catch (\RuntimeException $e)` block before re-throwing. Add `use Illuminate\Support\Facades\Log;` and `use App\Services\TenantManager;` to the controller's `use` block (alphabetical position). Add a regression test in `AppointmentSeriesTest` using `Log::shouldReceive('info')` / `Log::shouldReceive('warning')` facades.

## Resolution

- File: `app/Http/Controllers/Api/AppointmentController.php`
  - Added `use App\Services\TenantManager;` and `use Illuminate\Support\Facades\Log;` to the alphabetical `use` block.
  - Added `Log::info('appointment.series_created', [...])` after the `DB::transaction` returns (success path) with `organization_id`, `package_purchase_id`, `appointment_count`, and `conflicts_count` per the TechSpec.
  - Added `Log::warning('appointment.series_creation_blocked', [...])` inside the `catch (\RuntimeException $e)` block before re-throwing the `ValidationException`.
- File: `tests/Feature/Api/AppointmentSeriesTest.php`
  - Added `use Illuminate\Support\Facades\Log;` import.
  - Added test `test_store_series_emits_info_log_event_on_success` — fakes `Log::info`, triggers a 4-session series, and asserts the `appointment.series_created` log line is emitted exactly once with the expected `appointment_count` and `conflicts_count`.
  - Added test `test_store_series_emits_info_log_with_conflicts_count_when_conflicts_present` — seeds an overlapping appointment on session 2's slot and asserts `conflicts_count` is 1 in the emitted log payload.
  - Added test `test_store_series_emits_warning_log_event_on_use_session_race` — forces the `useSession` race (sets `sessions_remaining` to 0 mid-transaction) and asserts a `appointment.series_creation_blocked` warning is logged exactly once with `package_purchase_id` and `reason`.

## Verification

- `vendor/bin/pint --test --diff` on changed files — PASS.
- `php artisan test --filter=AppointmentSeriesTest` — all tests pass, including the 3 new log-observability tests.
- `composer run test` (full suite) — see Verification Report.
