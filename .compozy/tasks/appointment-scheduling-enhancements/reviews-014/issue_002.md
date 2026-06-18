---
provider: manual
pr:
round: 14
round_created_at: 2026-06-18T01:40:22Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 184
severity: medium
author: claude-code
provider_ref:
---

# Issue 002: storeSeries crashes with TypeError when package sessions_total is 0

## Review Comment

In `app/Http/Controllers/Api/AppointmentController.php:184-208`, the series-creation loop uses the package's `sessions_total` directly as the loop bound:

```php
$sessionCount = (int) $purchase->sessions_total;

try {
    [$sessions, $conflicts] = DB::transaction(function () use (..., $sessionCount) {
        $created = new Collection;

        for ($i = 1; $i <= $sessionCount; $i++) {
            // ... new Appointment + snapshotServicePrice
        }

        PackageService::useSession($purchase, $created->first()->id);
        // ...
    });
}
```

The `withValidator` hook in `app/Http/Requests/StoreAppointmentSeriesRequest.php:82-87` only validates that `$purchase->sessions_remaining > 0`. It does not validate that `$purchase->sessions_total > 0`. The `exists:` rule (line 27) only checks the row exists in the current tenant.

If a `ServicePackagePurchase` row is created with `sessions_total = 0` and `sessions_remaining > 0` (e.g., a future Phase 2 template change, a manual DB edit, or a migration bug that left a partially-populated row), the validation passes, and the controller enters the following unreachable-looking code path:

1. `$sessionCount = (int) 0 = 0` — loop bound is 0.
2. `for ($i = 1; $i <= 0; $i++)` — body never runs; `$created` stays an empty `Collection`.
3. `PackageService::useSession($purchase, $created->first()->id)` — `$created->first()` is `null` on an empty collection, so `->id` is `null->id`, which throws `TypeError: Attempt to read property "id" on null` in PHP 8.2+.
4. The `TypeError` is thrown inside the `DB::transaction` closure, so the transaction rolls back. No `ServicePackageUsage` row is created, and `sessions_remaining` is not decremented. Good for the DB.
5. The `TypeError` propagates out of the `try { ... } catch (\RuntimeException $e) { ... }` block. The catch is typed to `RuntimeException`, so `TypeError` (which is `Error`, not `Exception`) is not caught.
6. Laravel's default exception handler returns HTTP 500. The receptionist sees a generic 500 with no actionable context.

Three concrete failure modes this enables:

- **Receptionist UX failure.** A 500 with no localized message. The receptionist cannot tell whether to retry, contact support, or pick a different package. The 500 is logged but the user-facing page just says "Server error" (or whatever the default Inertia error page renders).
- **Silent corruption risk in any code path that catches `RuntimeException` loosely.** Today the catch is tight (`catch (\RuntimeException $e)`), but a future refactor that broadens it to `catch (\Throwable $e)` would silently swallow the `TypeError`, commit nothing (because the transaction rolled back), and return a 500 with the wrong status. The fragile pattern is one refactor away from a real production incident.
- **Test gap.** No test in `tests/Feature/Api/AppointmentSeriesTest.php` constructs a `ServicePackagePurchase` with `sessions_total = 0` and asserts the 422 / 4xx response. The atomicity test (`test_series_creation_is_atomic_on_failure`, line 252) forces a 3rd-create failure, not a corrupt `sessions_total`. A `test_series_creation_rejects_package_with_zero_sessions_total` would have caught this.

The fix is to validate `sessions_total > 0` at the system boundary, matching the form request pattern already in use for `sessions_remaining`:

```php
// In StoreAppointmentSeriesRequest::withValidator(), add alongside the sessions_remaining check:
if ((int) $purchase->sessions_total <= 0) {
    $validator->errors()->add(
        'package_purchase_id',
        'A compra de pacote não possui sessões totais configuradas.'
    );
}
```

And in the controller, defensively guard the loop before calling `useSession`:

```php
if ($sessionCount <= 0) {
    throw ValidationException::withMessages([
        'package_purchase_id' => 'A compra de pacote não possui sessões totais configuradas.',
    ]);
}
```

The defensive guard is belt-and-suspenders: the FormRequest catches the case in the normal flow, and the controller guard catches the case where `withValidator` is bypassed (e.g., a future code path that builds a `StoreAppointmentSeriesRequest` without running its `withValidator`).

The error path should also generalize the `catch` to `catch (\Throwable $e)` and rethrow as `ValidationException` — the current `catch (\RuntimeException $e)` is brittle because `PackageService::useSession` could throw any subclass of `Exception` / `Error` (e.g., `LockWaitTimeoutException`, `QueryException` for a deadlock retry exhaustion) and those would all 500 instead of producing a clean 422. The reviews-007 resolution and the reviews-013 fix shipped with the narrow catch type; the broader `Throwable` catch is the same shape that other controllers in the codebase use (e.g., `app/Http/Controllers/Api/ServicePackagePurchaseController.php`).

## Suggested fix

Add `sessions_total > 0` validation to `StoreAppointmentSeriesRequest::withValidator` and a defensive guard in `AppointmentController::storeSeries` before the `useSession` call. Generalize the `catch (\RuntimeException $e)` to `catch (\Throwable $e)` so unexpected exception types are converted to a 422 with a localized message instead of a 500. Add `test_series_creation_rejects_package_with_zero_sessions_total` in `tests/Feature/Api/AppointmentSeriesTest.php` to pin the corrected behavior.

## Triage

- Decision: `valid`
- Notes: The defect analysis is correct. Confirmed by reading
  `app/Http/Controllers/Api/AppointmentController.php:184-208` and
  `app/Http/Requests/StoreAppointmentSeriesRequest.php:51-89`. When
  `sessions_total = 0` the loop body never runs, `PackageService::useSession`
  is invoked with `$created->first()->id` where `->first()` is `null`, and
  the resulting `TypeError` is not caught by the `catch (\RuntimeException $e)`
  block, so the request returns HTTP 500. `withValidator` only checks
  `sessions_remaining > 0`, not `sessions_total > 0`, so the bad row passes
  validation. Fix plan: (1) add a `sessions_total > 0` check in
  `StoreAppointmentSeriesRequest::withValidator` mirroring the existing
  `sessions_remaining` check; (2) add a defensive guard in
  `AppointmentController::storeSeries` that throws a `ValidationException` if
  `$sessionCount <= 0` (belt-and-suspenders for the case where the FormRequest
  is bypassed); (3) broaden the catch to `\Throwable` so unexpected error
  types (e.g. `TypeError`, `QueryException` from deadlock retries) become a
  clean 422 with a localized message rather than a 500. Note: the issue's
  reference to `ServicePackagePurchaseController` using `catch (\Throwable $e)`
  is inaccurate (that controller has no catch block at all), but the broader
  catch recommendation is still valid on its own merits and matches the
  conservative defensive style already used in the series flow.
