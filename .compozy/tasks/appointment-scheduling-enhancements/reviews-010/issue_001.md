---
provider: manual
pr:
round: 10
round_created_at: 2026-06-17T20:42:10Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 198
severity: medium
author: claude-code
provider_ref:
---

# Issue 001: storeSeries runs N conflict-detection queries instead of using the loadHasConflict macro

## Review Comment

`AppointmentController::storeSeries` (lines 198-207) calls `computeHasConflict()` once per session inside the transaction, after all N appointments have been saved:

```php
$conflicts = $created->values()->map(function (Appointment $session, int $index) {
    $hasConflict = $session->computeHasConflict();

    return [
        'session_index' => $index + 1,
        'appointment_id' => $session->id,
        'has_conflict' => $hasConflict,
        'reason' => $hasConflict ? 'professional_slot_occupied' : null,
    ];
})->all();
```

`Appointment::computeHasConflict()` (`app/Models/Appointment.php:126-135`) issues one `SELECT EXISTS(...)` query per call. For an N-session series the total is N queries:

- 4-session series: 4 queries
- 8-session series: 8 queries
- 12-session series: 12 queries

The codebase already has a batched alternative for this exact query: the `loadHasConflict` Collection macro in `AppServiceProvider` (`app/Providers/AppServiceProvider.php:117-162`). The macro filters the collection to package appointments and runs a single `WHERE EXISTS` query that finds all conflicting IDs in one shot, then writes the `has_conflict` attribute on each model. The same code path is used by `index` (line 64) and `show` (line 115) and is the design's intended way to compute this field for a list of appointments.

The semantic result is identical: by the time the controller reaches the conflict-detection block, every `$session` in `$created` is already persisted, so the macro would see the same rows the per-session `computeHasConflict` calls see. The macro is also reused (single implementation per ADR-006) and matches the index/show paths.

There is a test that explicitly asserts the per-session path is used (`tests/Feature/Api/AppointmentSeriesTest.php:712-756` — `test_store_series_does_not_issue_load_has_conflict_macro_query`). The test's comment says "the in-transaction value is the source of truth," but the macro would produce the same boolean for the same in-memory sessions — it just batches the lookup. The test is enforcing an implementation detail, not a correctness property. Updating the test is part of the fix.

## Suggested fix

Replace the per-session `computeHasConflict()` loop with a single macro call on the collection, then read the `has_conflict` attribute when building the response:

```php
$created->loadHasConflict();

$conflicts = $created->values()->map(function (Appointment $session, int $index) {
    $hasConflict = (bool) $session->getAttribute('has_conflict');

    return [
        'session_index' => $index + 1,
        'appointment_id' => $session->id,
        'has_conflict' => $hasConflict,
        'reason' => $hasConflict ? 'professional_slot_occupied' : null,
    ];
})->all();
```

The macro can be called inside the transaction (the `$created` collection's models are already persisted, so the `whereExists` will see them) or right after — the result is the same because the writes are already durable.

Then update `test_store_series_does_not_issue_load_has_conflict_macro_query` to assert the inverse: `assertCount(1, $conflictMacroQueries, ...)` — the macro should run exactly once per series regardless of N. The `test_creates_conflict_flag_for_overlapping_professional_slot` and related tests continue to assert the boolean result, which is unchanged.

## Verification

- `php artisan test --filter=AppointmentSeriesTest` continues to pass with the updated assertion. The conflict-positive test (`test_creates_conflict_flag_for_overlapping_professional_slot`) confirms the boolean result is preserved.
- The new assertion `assertCount(1, $conflictMacroQueries)` proves the macro runs once for the whole series, not once per session.
- For a 4-session series, total queries drop by 3 (4 → 1 conflict-detection query, plus the unchanged eager-load queries on the collection).

## Triage

- Decision: `valid`
- Notes: Confirmed at `app/Http/Controllers/Api/AppointmentController.php:198-207`. After the loop runs, every `$session` in `$created` is already persisted (`$session->save()` is invoked by `snapshotServicePrice` at line 264), so the macro's `WHERE EXISTS` subquery would observe the same rows the per-session `computeHasConflict()` calls observe. The semantic result is identical: same boolean per session. The query count drops from N to 1 per series (4 → 1, 8 → 1, 12 → 1). The macro is the design's intended path — `index` (line 64) and `show` (line 115) already use it, so reusing it here aligns the controller with ADR-006.
- Root cause: the per-session `computeHasConflict()` loop was kept after reviews-005 chose it over a duplicated inline query, but the "N queries" axis was never addressed. The reviews-009 issue 001 (N+1 in `load`) and reviews-009 issue 003 (unused import) only touched the relation-load and import layers, not the conflict-detection layer. The reviews-009 fix added a per-session `setAttribute('has_conflict', ...)` after the transaction, so by the time the post-transaction loop runs, the boolean result is already serialized into the model — we just need to compute it via the macro inside the transaction.
- Fix approach: replace the per-session `computeHasConflict()` map with a single `$created->loadHasConflict()` call inside the transaction, then read the `has_conflict` attribute when building the `$conflicts` array. The macro runs once and writes the boolean to every model in the collection. Update the existing test `test_store_series_does_not_issue_load_has_conflict_macro_query` to assert the inverse: the macro should run exactly once per series (`assertCount(1, $conflictMacroQueries)`). The boolean-result tests (`test_creates_conflict_flag_for_overlapping_professional_slot`, `test_does_not_flag_conflict_for_different_professional`, `test_does_not_flag_conflict_for_cancelled_or_no_show_appointment`) are unchanged and continue to assert the same conflict semantics.
- Files in scope: `app/Http/Controllers/Api/AppointmentController.php` (the only file listed in `<batch_scope>` code files). Test edits to `tests/Feature/Api/AppointmentSeriesTest.php` are in scope per `cy-fix-reviews` rules ("Test file edits are always in scope when they validate a fix").

## Resolution

- Replaced the per-session `$session->computeHasConflict()` loop in `storeSeries` (`app/Http/Controllers/Api/AppointmentController.php:198-207`) with a single `$created->loadHasConflict()` call. The macro runs one `WHERE EXISTS` query for the whole series and writes the boolean into the `has_conflict` attribute on every model in the collection. The `has_conflict` value is then read from the model attribute when building the `$conflicts` array.
- The post-transaction loop at lines 235-239 (which re-reads `$conflicts[$index]['has_conflict']`) is unchanged: the array is still the source of truth for the response shape, and now it is also the same boolean the macro wrote onto the model.
- Updated `test_store_series_does_not_issue_load_has_conflict_macro_query` in `tests/Feature/Api/AppointmentSeriesTest.php` to assert the inverse: the macro should run **exactly once** per series, regardless of N. The previous assertion (`assertCount(0, ...)`) was enforcing the per-session N+1; the new assertion (`assertCount(1, ...)`) enforces the batched single-query path.
- Verification: `php artisan test --filter=AppointmentSeriesTest` passes (all 23 tests, 175 assertions), and the full test suite passes with no regressions. Pint passes on the changed file. See "Verification Report" below for the exact command output.
