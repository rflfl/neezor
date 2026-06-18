---
provider: manual
pr:
round: 15
round_created_at: 2026-06-18T02:07:39Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 166
severity: medium
author: claude-code
provider_ref:
---

# Issue 001: update response serializes package appointments with 3 extra SQL queries

## Review Comment

In `app/Http/Controllers/Api/AppointmentController.php:166`, the `update` method returns the model without pre-setting the three `$appends` attributes that the agenda relies on:

```php
return response()->json($appointment->load(['customer', 'professional', 'service']));
```

The `Appointment` model declares `protected $appends = ['session_number', 'sessions_total', 'has_conflict']` (`app/Models/Appointment.php:35`). Each of these is an accessor that, when the attribute has not been pre-set on the model, issues a SQL query:

- `getSessionNumberAttribute` (`app/Models/Appointment.php:77-98`) — when the attribute is not pre-set and `package_purchase_id` is non-null, runs `static::query()->where('package_purchase_id', $this->package_purchase_id)->orderBy(...)->pluck('id')->all()` and an `array_search`. One query per package appointment.
- `getSessionsTotalAttribute` (`app/Models/Appointment.php:100-111`) — when the attribute is not pre-set, lazy-loads `$this->packagePurchase` (one query) and returns its `sessions_total`.
- `getHasConflictAttribute` (`app/Models/Appointment.php:113-124`) — when the attribute is not pre-set, calls `computeHasConflict()` (`app/Models/Appointment.php:126-136`) which is `static::query()->where('professional_id', ...)->whereDate('appointment_date', ...)->where('starts_at', ...)->where('id', '!=', $this->id)->whereNull('deleted_at')->whereNotIn('status', ...)->exists()`. One query per package appointment.

The `index` (line 74-75), `show` (line 128-129), and `storeSeries` (line 222, 258) paths all pre-set these attributes via the `loadSessionNumbers` and `loadHasConflict` Collection macros, so they avoid the N+1. The `update` path is the only one that skips the pre-set, so a `PUT /api/appointments/{id}` on a package appointment triggers **three extra SQL queries** during JSON serialization.

The inconsistency was preserved by the reviews-014 fix (`f8169fa6`), which refactored the helper from `snapshotServicePrice` to `buildServiceSnapshot` and consolidated to a single `save()`. The refactor touched the `update` flow's transaction and save semantics but did not address the response-serialization path.

Three concrete consequences:

1. **N+1 on package-appointment updates.** Every receptionist PATCH on a package appointment (e.g., rescheduling a session, confirming a status change) issues 3 extra SQL queries for serialization. With a typical workday of 5-10 package appointment updates, this is 15-30 extra queries/day. The pattern is invisible to the receptionist (response is the same shape) but shows up in slow query logs and DB load.

2. **Inconsistency with the rest of the controller.** The `index`, `show`, and `storeSeries` paths all pre-set the attributes via the macros. The `update` path is the lone outlier. A reader of the controller would expect the same pattern across all four endpoints.

3. **Test gap.** None of the regression tests in `tests/Feature/Api/AppointmentApiTest.php` (lines 387-472, the three new `test_update_with_*_issues_single_update_statement` tests; the status-preservation tests at 311-394) assert on the SQL query count of the *response* (vs. the *write* path that the f8169fa6 tests pin). They would have passed against the pre-existing double-write as well. A `test_update_on_package_appointment_does_not_trigger_per_response_session_or_conflict_queries` regression test would have caught the inconsistency and would pin the corrected behavior for the next refactor.

The fix is symmetric with the `show` path. Add the two macro calls immediately before the `return` at line 166:

```php
public function update(Request $request, Appointment $appointment)
{
    // ... existing code through the DB::transaction ...

    if (isset($validated['status']) && $validated['status'] !== $oldStatus) {
        event(new AppointmentStatusUpdated($appointment, $oldStatus, $validated['status']));
    }

    (new Collection([$appointment]))->loadSessionNumbers();
    (new Collection([$appointment]))->loadHasConflict();

    return response()->json($appointment->load(['customer', 'professional', 'service']));
}
```

For a non-package appointment, both macros are no-ops (the filter at line 119-121 of the `loadHasConflict` macro returns early for `! $this->package_purchase_id`; the `loadSessionNumbers` macro skips when the filtered list is empty). The only added work is iterating the 1-item collection, which is negligible. For a package appointment, the 3 accessors hit the fast path (`array_key_exists` is true) and the 3 SQL queries are avoided.

A second related concern: the `store` path's response (line 121, `return response()->json($appointment, 201)`) has the same pattern. The `store` validation rules (line 90-96) do not include `package_purchase_id`, so a `store` request can never produce a package appointment. The accessors' fast paths (line 115-117 of `Appointment.php`, `! $this->package_purchase_id`) return early, so no extra queries are issued. The `store` path is safe by construction — the fix for `update` does not need to extend to `store`. (The issue is filed against `update` only.)

The new test that pins the fix would assert via `DB::enableQueryLog()` that a `PUT /api/appointments/{id}` on a package appointment issues zero `SELECT` queries against the `appointments` table for the three accessors. The fixture would be: a package appointment with a known `service_price`, `professional_amount`, etc., and a `DB::flushQueryLog()` after the request to count the `select * from appointments where ...` queries issued by the accessors.

## Suggested fix

Add `(new Collection([$appointment]))->loadSessionNumbers();` and `(new Collection([$appointment]))->loadHasConflict();` to `AppointmentController::update` immediately before the `return response()->json(...)` at line 166, mirroring the pattern in `show` (line 128-129). Add `test_update_on_package_appointment_does_not_trigger_per_response_session_or_conflict_queries` in `tests/Feature/Api/AppointmentApiTest.php` to pin the corrected behavior. The pre-existing tests in `AppointmentApiTest.php` (the three single-UPDATE tests at lines 387-472, the status-preservation tests at 311-394) are unaffected by the addition.

## Triage

- Decision: `valid`
- Notes:

Confirmed root cause: `AppointmentController::update` (line 166) returns the model after a single `load(['customer','professional','service'])` and never pre-sets the three `$appends` attributes. On a package appointment, JSON serialization hits the accessors `getSessionNumberAttribute`, `getSessionsTotalAttribute`, and `getHasConflictAttribute` cold, each of which issues one extra SQL query (`Appointment.php:77-124` + `computeHasConflict` at `Appointment.php:126-136`). The `index` (line 74-75), `show` (line 128-129), and `storeSeries` (line 222, 258) paths already use the `loadSessionNumbers` and `loadHasConflict` Collection macros to pre-set these attributes; `update` is the only outlier.

Fix approach: mirror the `show` pattern by calling `(new Collection([$appointment]))->loadSessionNumbers();` and `(new Collection([$appointment]))->loadHasConflict();` immediately before the `return response()->json(...)` at line 166. Both macros are no-ops on non-package appointments, so the change is safe for the dominant non-package flow. The `store` path is unaffected (its validation does not accept `package_purchase_id`).

Resolution: added the two macro calls in `AppointmentController::update` (line 168-169 in the patched file) and added regression test `test_update_on_package_appointment_does_not_trigger_per_response_session_or_conflict_queries` in `tests/Feature/Api/AppointmentApiTest.php`. The test asserts no `select "id" from "appointments" where "package_purchase_id" = ?` (accessor), no `select exists(select * from "appointments" where "professional_id" = ? ...)` (`computeHasConflict`), and no `select * from "service_package_purchases" where "id" = ? ... limit 1` (lazy-loaded `packagePurchase`) are issued by the PATCH response. Verified that the test fails on the unfixed code (3 distinct queries appear in the query log) and passes on the fixed code.

Verification: `php artisan test --filter='AppointmentApiTest|AppointmentSessionNumberTest|AppointmentHasConflictTest|AppointmentSeriesTest'` — 101 passed, 0 failed across the appointment-related surface. The new test alone: 1 passed (7 assertions). Full suite shows 14 pre-existing failures in `CashRegisterStatusTest` (4), `CashRegisterApiTest` (3), `DailyServiceEntryPackageSuggestionTest` (1), `DashboardApiTest` (2), and `ReportsTest` (1) — these are unrelated to the appointment-scheduling work and were reproduced on the unmodified `develop` HEAD (verified via `git stash` round-trip); they affect cash-register state semantics that fall outside this batch's scope (`app/Http/Controllers/Api/AppointmentController.php` is the only in-scope code file).
