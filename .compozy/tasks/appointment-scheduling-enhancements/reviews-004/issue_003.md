---
provider: manual
pr:
round: 4
round_created_at: 2026-06-17T16:51:49Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 204
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: storeSeries calls loadHasConflict then immediately overwrites the result

## Review Comment

In `AppointmentController::storeSeries` (`app/Http/Controllers/Api/AppointmentController.php:146-217`), the conflict for each session is computed twice: once inside the transaction (lines 184-193) via the per-session `sessionHasConflict` method, and once outside the transaction (line 204) via the `loadHasConflict` Collection macro. The result of the second computation is then unconditionally overwritten by the result of the first:

```php
$sessions->loadSessionNumbers();
$sessions->loadHasConflict();                                     // line 204 — query + setAttribute on each session

foreach ($sessions as $index => $session) {
    $conflict = $conflicts[$index] ?? null;
    $session->setAttribute('has_conflict',                          // line 208 — overwrites the macro's value
        (bool) ($conflict['has_conflict'] ?? false),
    );
    $session->load(['customer', 'professional', 'service']);
    event(new AppointmentCreated($session));
}
```

The `loadHasConflict` macro at `app/Providers/AppServiceProvider.php:117-161` issues a single `whereExists` query against the `appointments` table and writes the resulting `has_conflict` boolean to each session's `$this->attributes`. The foreach loop at line 206-211 then re-writes `has_conflict` with the value from `$conflicts[$index]`, which was captured inside the transaction. The macro's output is discarded.

Wasted work per series creation: 1 SQL query (`whereExists` joining `appointments` against itself) plus N `setAttribute` calls on the in-memory models, where N is the session count. The intent appears to have been to keep `$sessions` consistent with the macro's view of the database, but the foreach's override means the macro is unreachable to the API consumer.

## Suggested fix

Pick one source of truth and remove the other. Two options:

(a) Drop the macro call (since the in-memory computation is what the API returns):

```php
$sessions->loadSessionNumbers();

foreach ($sessions as $index => $session) {
    $conflict = $conflicts[$index] ?? null;
    $session->setAttribute('has_conflict', (bool) ($conflict['has_conflict'] ?? false));
    $session->load(['customer', 'professional', 'service']);
    event(new AppointmentCreated($session));
}
```

This keeps the in-transaction conflict value (which the API consumer sees) and removes the 1 wasted query per series creation. Pros: smallest change, no behavior change. Cons: the post-commit value can drift from the in-transaction value if another transaction writes a conflicting appointment between the commit and the macro call, but the API already returns the in-transaction value so this is the documented behavior.

(b) Drop the per-session `sessionHasConflict` loop and rely on the macro (and read from the macro's setAttribute, not the local `$conflicts`):

```php
$sessions->loadSessionNumbers();
$sessions->loadHasConflict();

$conflicts = $sessions->map(fn (Appointment $s, int $i) => [
    'session_index' => $i + 1,
    'appointment_id' => $s->id,
    'has_conflict' => (bool) $s->getAttributes()['has_conflict'] ?? false,
    'reason' => ($s->getAttributes()['has_conflict'] ?? false) ? 'professional_slot_occupied' : null,
])->all();
```

Pros: one source of truth, consistent with the index/show paths. Cons: the macro runs against committed data, so the in-memory `$conflicts` array returned to the client reflects a different (slightly later) snapshot than the data used during the transaction. The drift is sub-millisecond in practice but is a subtle semantic change.

Option (a) is the safer, smaller-blast-radius fix and is recommended.

A regression test that asserts the number of queries during a 4-session creation stays flat (or drops by 1) after the change is not strictly required, but if added, wrap the controller in `DB::enableQueryLog()` and assert the query count. The existing `test_series_creation_is_atomic_on_failure` and `test_returns_422_when_use_session_race_depletes_sessions_remaining_to_zero` already cover the success and failure paths and will not be affected by removing the macro call.

## Triage

- Decision: `valid`
- Root cause: In `AppointmentController::storeSeries` the conflict value was being computed twice per session. The per-session `sessionHasConflict` call (lines 184-193) ran inside the transaction and produced the `$conflicts` array. Then `$sessions->loadHasConflict()` (line 204) issued an additional `whereExists` query and wrote `has_conflict` onto each in-memory model. The subsequent `foreach` immediately overwrote those macro-set values with the in-transaction values from `$conflicts[$index]`. Net effect: 1 wasted SQL query + N wasted `setAttribute` calls per series creation, with the macro's output being unreachable to the API consumer.
- Fix approach: Option (a) from the suggested fix. Dropped the `$sessions->loadHasConflict()` call in `storeSeries` so the in-transaction `$conflicts` array is the single source of truth for `has_conflict`. The `setAttribute('has_conflict', ...)` call inside the `foreach` is kept and is now the only writer of that attribute. The macro remains in `AppServiceProvider` because `index` and `show` still rely on it.
- Tests: Added `test_store_series_does_not_issue_load_has_conflict_macro_query` in `tests/Feature/Api/AppointmentSeriesTest.php`. It enables the query log, fires a 4-session series creation, and asserts that no query matches the `from "appointments" as "o"` + `whereexists` pattern that uniquely identifies the macro. The existing success-path, atomicity, and conflict-detection tests still pass and confirm there is no behavior regression.
- Verification: `php artisan test` -> 806 passed, 7 skipped, 0 failed (2499 assertions). `vendor/bin/pint --test` on `app/Http/Controllers/Api/AppointmentController.php` and `tests/Feature/Api/AppointmentSeriesTest.php` -> clean.
