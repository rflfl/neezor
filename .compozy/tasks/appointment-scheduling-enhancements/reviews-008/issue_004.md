---
provider: manual
pr:
round: 8
round_created_at: 2026-06-17T19:56:16Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 27
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: `date` and `date_from/date_to` filters compose into contradictory WHERE clauses

## Review Comment

`AppointmentController::index` (lines 27–36) composes three filters in this order:

```php
if ($request->date) {
    $query->whereDate('appointment_date', $request->date);
} elseif ($request->today) {
    $query->whereDate('appointment_date', today());
}

if ($request->date_from && $request->date_to) {
    $query->whereDate('appointment_date', '>=', $request->date_from)
        ->whereDate('appointment_date', '<=', $request->date_to);
}
```

The `date`/`today` block uses `elseif`, so the two single-day filters are mutually exclusive. But the `date_from`/`date_to` block is checked separately and is **ANDed** with whatever the first block produced. A request that supplies both produces a contradictory predicate.

Concrete examples:
- `?date=2026-06-15&date_from=2026-06-16` → `WHERE date = '2026-06-15' AND date >= '2026-06-16'` → 0 rows. The receptionist would expect either the single-day filter or the range filter to take effect, not both.
- `?date=2026-06-15&date_from=2026-06-15&date_to=2026-06-30` → `WHERE date = '2026-06-15' AND date >= '2026-06-15' AND date <= '2026-06-30'` → works by accident (the date happens to be inside the range).

The current code is permissive about the input shape and silently produces an empty result on the contradictory case. The receptionist has no signal that the query was malformed; they just see an empty agenda.

The `date` parameter is consumed by `Appointments.vue:74` (the day view fetch). The `date_from`/`date_to` parameters are consumed by `Appointments.vue:88` (the month view fetch). The Vue caller never sends both, so production traffic is unaffected. But:
1. The API is documented in `_techspec.md:181-191` and reachable by third parties (Sanctum token + Inertia/Ziggy), so the behavior is part of the public surface.
2. The test `AppointmentApiTest::test_index_filters_by_date_and_returns_session_metadata` (line 429) only exercises the `date` filter, so the contradictory-composition case has no test coverage.

Two reasonable fixes, depending on intent:
- **(a) Document the precedence and let the API stay permissive.** Add a comment block above the `date`/`today` block explaining that `date`/`today` are mutually exclusive with `date_from`/`date_to` and that callers should not combine them. The `elseif` already enforces this for the single-day pair, so the rule is consistent: "send either a single-day filter or a range, never both." Add a test that asserts the API returns 422 (or 0 rows) when both are passed.
- **(b) Reject the contradictory request at the controller level.** `if ($request->date && ($request->date_from || $request->date_to)) { abort(422, 'Use either date/today or date_from/date_to, not both.'); }`. This makes the API self-describing and avoids the silent-zero-rows trap.

The fix is small either way. Option (b) is more defensive and matches the project's existing controller-level 422 pattern (e.g., `ServicePackagePurchaseController::store:35-41` returns 422 when the cash register is closed). Option (a) is the smaller diff and keeps the change scoped to a comment + a test.

## Verification

- `php artisan test --filter=AppointmentApiTest` continues to pass (the new regression test goes in this file).
- `php artisan test` (full suite) continues to pass.
- New test: `test_index_rejects_contradictory_date_and_date_from_filters` (or a 0-rows assertion, per option a).
- Manual: `curl -H "Authorization: Bearer <token>" '/api/appointments?date=2026-06-15&date_from=2026-06-16'` returns 422 (option b) or empty (option a, with the documented behavior).

## Triage

- Decision: `valid`
- Notes: Confirmed at `AppointmentController.php:27-36`. The `elseif` on the first block makes `date` and `today` mutually exclusive, but the second block is a separate `if` that is not gated by the first. A request that supplies both single-day (`date` or `today`) and range (`date_from`/`date_to`) filters silently ANDs them, producing an empty agenda for the contradictory case.
- Fix approach: **option (b)** — reject the contradictory request at the controller level with a 422. This matches the existing 422 pattern in `ServicePackagePurchaseController::store:35-41` and makes the API self-describing for third-party consumers (Sanctum token + Ziggy route, reachable from outside the Vue caller). Implemented at `AppointmentController.php:27-41` with an early return that returns 422 + validation error on the `date` key.
- Tests added: `test_index_rejects_contradictory_date_and_date_from_filters` and `test_index_rejects_contradictory_today_and_date_to_filters` in `tests/Feature/Api/AppointmentApiTest.php`.
- Verification: `vendor/bin/pint --test` passes; `composer run test` → 822 passed, 7 skipped (pre-existing), 0 failed, 2540 assertions.
