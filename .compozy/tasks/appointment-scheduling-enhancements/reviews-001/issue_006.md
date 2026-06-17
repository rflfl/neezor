---
provider: manual
pr:
round: 1
round_created_at: 2026-06-17T03:11:57Z
status: resolved
file: tests/Feature/Api/AppointmentSeriesTest.php
line: 160
severity: low
author: claude-code
provider_ref:
---

# Issue 006: Response shape test does not assert has_conflict per session

## Review Comment

`AppointmentSeriesTest::test_response_shape_includes_data_and_conflicts_keys` (line 160) asserts the response has `data[*].session_number` and `data[*].sessions_total` (via the per-row `assertJsonStructure`), but the same rows are also expected to include `has_conflict` (set in `AppointmentController::storeSeries:199` via `setAttribute('has_conflict', ...)`). The test does not list `has_conflict` in the per-row structure, so a future regression that drops the `setAttribute` call (or a refactor that moves the flag to the conflicts-only payload) would not be caught.

The other tests cover the *content* of `has_conflict` (e.g. `test_creates_conflict_flag_for_overlapping_professional_slot` asserts the conflicts array), but the per-row `data[*].has_conflict` key is untested. This is the exact shape the Vue `AppointmentCard` component reads at `hasConflict` (line 137 of `AppointmentCard.vue`).

## Suggested fix

Add `has_conflict` to the per-row `assertJsonStructure` block:

```php
'data' => [
    '*' => [
        'id',
        // ... existing keys ...
        'session_number',
        'sessions_total',
        'has_conflict',
    ],
],
'conflicts' => [
    '*' => ['session_index', 'appointment_id', 'has_conflict', 'reason'],
],
```

Optionally also add a direct assertion that `data[1].has_conflict === true` when an overlapping appointment is pre-seeded (paralleling the conflicts-array assertion in `test_creates_conflict_flag_for_overlapping_professional_slot`).

## Triage

- Decision: `valid`
- Notes: Confirmed at `tests/Feature/Api/AppointmentSeriesTest.php:160`. The per-row `assertJsonStructure` block listed `session_number` and `sessions_total` but omitted `has_conflict`. The controller does set this attribute on each session (`AppointmentController::storeSeries:199`: `$session->setAttribute('has_conflict', ...)`) and the Vue `AppointmentCard` reads `has_conflict` directly (line 137 of `AppointmentCard.vue`). Fix: added `has_conflict` to the per-row `assertJsonStructure` block and added direct `data[0..2].has_conflict` assertions (paralleling the existing `test_creates_conflict_flag_for_overlapping_professional_slot` check) by seeding an overlapping appointment on session 2's date. All 13 tests in `AppointmentSeriesTest` pass (141 assertions).

Pre-existing test failure noted but unrelated to this batch: `AppointmentSessionNumberTest::test_serialization_of_20_preloaded_appointments_issues_no_extra_queries` fails at HEAD with 60 queries during `toArray()` even before this batch's changes; this is a known pre-existing issue in a different test file (the test only calls `loadSessionNumbers`, not `loadHasConflict`, so the `has_conflict` accessor re-queries during serialization). It is out of scope for this issue and is not introduced by the change here.


