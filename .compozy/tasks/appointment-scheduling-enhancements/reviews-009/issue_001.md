---
provider: manual
pr:
round: 9
round_created_at: 2026-06-17T20:22:26Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 237
severity: medium
author: claude-code
provider_ref:
---

# Issue 001: storeSeries loads relations per-session instead of per-collection (3N queries)

## Review Comment

`AppointmentController::storeSeries` (lines 232–239) calls `$session->load([...])` inside the `foreach` loop:

```php
$sessions->loadSessionNumbers();

foreach ($sessions as $index => $session) {
    $conflict = $conflicts[$index] ?? null;
    $session->setAttribute('has_conflict', (bool) ($conflict['has_conflict'] ?? false));
    $session->load(['customer', 'professional', 'service']);
    event(new AppointmentCreated($session));
}
```

`$session->load(...)` on a single model instance issues one query per relation for that model. With three relations, that is 3 queries per session. For an N-session series the total is 3N queries:

- 4-session series: 12 queries
- 8-session series: 24 queries
- 12-session series: 36 queries

The correct shape is one `load` on the collection, which issues one query per relation for the whole collection (3 queries total, regardless of N). Eager-loaded relations are attached to each model instance, so the per-iteration `setAttribute('has_conflict', ...)` and `event(new AppointmentCreated($session))` calls work the same way.

## Suggested fix

Hoist the `load` call out of the loop:

```php
$sessions->loadSessionNumbers();
$sessions->load(['customer', 'professional', 'service']);

foreach ($sessions as $index => $session) {
    $conflict = $conflicts[$index] ?? null;
    $session->setAttribute('has_conflict', (bool) ($conflict['has_conflict'] ?? false));
    event(new AppointmentCreated($session));
}
```

The response shape is unchanged. The only behavior change is the query count: 3N → 3.

## Verification

- `php artisan test --filter=AppointmentSeriesTest` continues to pass (the existing tests assert the response shape, not the query count).
- Optional new test: `test_store_series_issues_at_most_3_relation_queries_for_n_sessions` in `tests/Feature/Api/AppointmentSeriesTest.php` that enables `DB::enableQueryLog()` and asserts ≤ 3 queries containing `from "customers"` / `from "professionals"` / `from "services"` (excluding the per-session insert queries and the `loadSessionNumbers` batched queries).

## Triage

- Decision: `valid`
- Notes: Confirmed at `AppointmentController.php:237`. The `loadSessionNumbers` macro is correctly invoked on the collection (line 232), but the relations `load` is on the model instance (line 237). This is an asymmetry that the reviews rounds 1–8 missed — they focused on the series-creation atomicity, validation, observability, and the front-end card UX, not on the relation-load query count. The fix is a one-line hoist. For the typical 4-session package the saving is 9 queries; for a 12-session package the saving is 33 queries. The `loadSessionNumbers` macro itself is already O(1) extra queries, so this is the remaining N+1 in the series response.

## Resolution

- Hoisted `$sessions->load(['customer', 'professional', 'service'])` out of the `foreach` loop in `storeSeries` (`app/Http/Controllers/Api/AppointmentController.php:232-238`). The relation load now runs once on the whole collection, producing a single `SELECT * FROM <table> WHERE id IN (...)` per relation regardless of N sessions.
- Added regression test `test_store_series_eager_loads_relations_on_the_collection_not_per_session` in `tests/Feature/Api/AppointmentSeriesTest.php` that enables `DB::enableQueryLog()` on a 6-session series and asserts exactly one eager-load `SELECT *` query hits `customers`, `professionals`, and `services` (filtering out the `exists` validation queries and the `Service::findOrFail` `limit 1` lookup).
- Verified red-green cycle: test fails with the old per-session `load` (3 expected × 6 sessions → 18 eager-load queries), and passes with the hoisted collection `load` (3 eager-load queries total).
- Verification: `php artisan test --filter=AppointmentSeriesTest` → 23 passed (175 assertions). Full suite: 823 passed, 7 skipped, 2544 assertions. `./vendor/bin/pint` on the changed files → passed.
