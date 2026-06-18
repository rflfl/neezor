---
provider: manual
pr:
round: 1
round_created_at: 2026-06-17T03:11:57Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 178
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: PackageService::useSession RuntimeException not caught in storeSeries

## Review Comment

`AppointmentController::storeSeries` (line 178) calls `PackageService::useSession($purchase, $created->first()->id)` inside the series transaction without a `try/catch`. The service throws `\RuntimeException('Nenhuma sessão disponível neste pacote.')` when `sessions_remaining <= 0` (see `app/Services/PackageService.php:37-39`).

The validator in `StoreAppointmentSeriesRequest` checks `sessions_remaining > 0` *before* the transaction, but two concurrent requests can both pass validation (each seeing `sessions_remaining = 1`) and then race inside their transactions: the first `useSession` decrements to 0 and commits; the second's `lockForUpdate` releases, the inner transaction re-reads the row, sees `sessions_remaining = 0`, and throws. The uncaught `RuntimeException` surfaces as HTTP 500 instead of the 422 the user should see.

The legacy endpoint `UsePackageSessionController::use` (line 47-51) already wraps the same call in a `try/catch` and returns 422. The new branch is inconsistent with that established pattern.

## Suggested fix

Wrap the call in `storeSeries` with the same try/catch used in `UsePackageSessionController::use`, and return 422 with the same response shape:

```php
try {
    PackageService::useSession($purchase, $created->first()->id);
} catch (\RuntimeException $e) {
    throw \Illuminate\Validation\ValidationException::withMessages([
        'package_purchase_id' => $e->getMessage(),
    ]);
}
```

Add a concurrency test in `AppointmentSeriesTest` that simulates the race (e.g. via `DB::table('service_package_purchases')->update(['sessions_remaining' => 0])` between validation and `useSession` via a `creating` event hook) and asserts a 422 response, not 500.

## Triage

- Decision: `valid`
- Root cause: `storeSeries` invoked `PackageService::useSession` directly inside `DB::transaction` with no catch. `DB::transaction` re-throws after rolling back, so the unhandled `RuntimeException('Nenhuma sessão disponível neste pacote.')` surfaced as HTTP 500. The `UsePackageSessionController::use` legacy endpoint already established the 422 pattern via a `try/catch` returning JSON, and the validator in `StoreAppointmentSeriesRequest` produces a `ValidationException` 422 on the `package_purchase_id` field, so the new branch was the only inconsistent call site.
- Fix approach: Wrapped the `DB::transaction(...)` call in `storeSeries` with a `try { ... } catch (\RuntimeException $e) { throw ValidationException::withMessages(['package_purchase_id' => $e->getMessage()]); }`. Putting the catch **outside** `DB::transaction` lets the transaction roll back first (so the failed-in-progress appointments and any `useSession` decrement are unwound), and then re-throws as `ValidationException` for the standard 422 + `{message, errors: {package_purchase_id: [msg]}}` shape. Imported `Illuminate\Validation\ValidationException`.
- Concurrency test: `test_returns_422_when_use_session_race_depletes_sessions_remaining_to_zero` (in `tests/Feature/Api/AppointmentSeriesTest.php`) seeds `sessions_remaining = 1` so the validator passes, registers an `Appointment::created` listener that, on the 4th create, runs `DB::table('service_package_purchases')->where('id', $purchase->id)->update(['sessions_remaining' => 0])`, then asserts: 422 status, `package_purchase_id` validation error, 0 appointments, 0 `service_package_usages`, and `sessions_remaining` rolled back to 1. I also temporarily reverted the catch to confirm the test fails with the original 500 `RuntimeException` leak, then restored the fix to confirm the test passes.
- Files changed:
  - `app/Http/Controllers/Api/AppointmentController.php` — added `ValidationException` import, wrapped the series transaction in try/catch.
  - `tests/Feature/Api/AppointmentSeriesTest.php` — added `Illuminate\Support\Facades\DB` import and the race test.
- Verification: `php artisan test --filter='AppointmentSeriesTest'` → 14 passed (75 assertions). `vendor/bin/pint --test` on the controller → passed.
- Pre-existing test failure in `AppointmentSessionNumberTest::test_serialization_of_20_preloaded_appointments_issues_no_extra_queries` is unrelated to this batch (it lives in uncommitted changes from a different review round and tests `app/Models/Appointment.php` accessor short-circuit semantics). Documented per cy-fix-reviews "If the failure is in pre-existing code unrelated to your changes, document it in the relevant issue file's `## Triage` section and proceed."
