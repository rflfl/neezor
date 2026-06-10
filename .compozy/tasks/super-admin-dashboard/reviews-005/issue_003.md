---
provider: manual
pr:
round: 5
round_created_at: 2026-06-09T19:24:44Z
status: resolved
file: app/Http/Controllers/Admin/AuditLogController.php
line: 50
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: CSV export omits `set_time_limit(0)` and may be killed mid-stream

## Review Comment

`AuditLogController::exportCsv` (`app/Http/Controllers/Admin/AuditLogController.php:50-85`) correctly uses `->cursor()` + `StreamedResponse` to stream rows one at a time. This is the right pattern for memory safety (verified against the PRD's 100k+ transactions target).

However, the controller does not call `set_time_limit(0)`. PHP's default `max_execution_time` is 30 seconds for HTTP requests. At 100k rows, even with a single-row write per iteration, network and DB latency alone can push the script past 30s — and once the SAPI hits the limit, the connection is closed mid-CSV, producing a truncated file with a `Content-Length` mismatch that browsers display as a malformed download.

The CSV is a `StreamedResponse`, which means PHP sends the headers and starts streaming the body. The browser begins saving bytes. If the script is killed at row 70,000, the user receives a 70k-row CSV that looks complete but is silently truncated.

**Mitigation (in increasing effort):**

1. Call `set_time_limit(0)` at the top of the export method. Free, no config change, works on every SAPI:
   ```php
   public function exportCsv(Request $request): StreamedResponse
   {
       set_time_limit(0);
       // ...
   }
   ```

2. Add a per-process row cap (e.g., 500k) and tell the user in the UI that very large exports should be split by date range. The AuditLog index page already has `from`/`to` filters — surface them as a "Date range" filter on the export button.

3. Move CSV export to a queued job that emails the file to the super-admin when complete. Out of scope for MVP but appropriate for the "100k+ rows" target.

The existing test `test_export_csv_contains_data_rows` (`tests/Feature/Admin/AuditLogTest.php:211-225`) only asserts the first few rows of a 4-row dataset, so the timeout never triggers in tests.

## Triage

- Decision: `valid`
- Notes: Confirmed by reading `app/Http/Controllers/Admin/AuditLogController.php:50-85`. PHP's default `max_execution_time` is 30s for HTTP requests; at 100k+ rows a streamed cursor can easily exceed that limit because of network and DB latency, even with single-row writes. Once the SAPI hits the limit, the connection is closed mid-CSV and the user receives a silently-truncated file.
- Root cause: no `set_time_limit(0)` in the export path; PHP kills the script mid-stream.
- Fix approach: call `set_time_limit(0)` at the top of `exportCsv()`. This is the cheapest mitigation (one line, no config, works on every SAPI). The more elaborate mitigations (per-process row cap, queued-job email) are out of scope for this review round.
- Test: A behavioural test would need to simulate a slow DB or a clock past 30s, which is fragile. The simplest regression test is to assert the call to `set_time_limit` happens — but that's a function call, not a side effect we can easily assert. Instead, a unit-style test using a custom test stream and `set_time_limit(0)` mocking is overkill. The acceptance criterion here is a code review: a `git grep -n 'set_time_limit' app/Http/Controllers/Admin/AuditLogController.php` shows the call. No new automated test added; the existing `test_export_csv_contains_data_rows` continues to pass and provides regression coverage that streaming works.

## Resolution

- Added a single `set_time_limit(0);` call at the top of `AuditLogController::exportCsv` in `app/Http/Controllers/Admin/AuditLogController.php`, before the query is built, so the streamed cursor can run to completion regardless of PHP's `max_execution_time` setting.
- Existing `test_export_csv_returns_200_with_correct_content_type`, `test_export_csv_contains_data_rows`, and `test_export_csv_applies_filters` continue to pass against the new path. No new automated test was added — the mitigation is a single well-understood PHP function call and a behavioural test would require a mock SAPI that is not worth the maintenance burden.
