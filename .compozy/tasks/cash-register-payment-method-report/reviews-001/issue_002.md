---
provider: manual
pr:
round: 1
round_created_at: 2026-06-12T17:21:11Z
status: resolved
file: app/Http/Controllers/Api/DailyServiceEntryController.php
line: 27
severity: high
author: claude-code
provider_ref:
---

# Issue 002: `index()` accepts unvalidated `start_date` / `end_date` strings

## Review Comment

The new range filter in `index()` accepts arbitrary strings:

```php
if ($request->start_date && $request->end_date) {
    $query->whereBetween('service_date', [$request->start_date, $request->end_date]);
}
```

Compare with the existing `date` parameter (lines 29-42), which validates the format with a regex and `checkdate` and returns HTTP 422 on a malformed value. The new range params skip that validation entirely. Concrete consequences:

- `?start_date=garbage&end_date=2026-06-07` will pass the truthy check and reach `whereBetween`. On MySQL with strict mode this throws an SQL error and the user gets HTTP 500; on SQLite it returns an empty result set silently. Either way the contract is unclear.
- `?start_date=2026-13-40&end_date=2026-06-07` (a syntactically valid but semantically invalid date) is not rejected.
- A drill-down link from `Reports.vue` that happens to encode an empty `start_date` (`/lancamentos?payment_method=credit&start_date=&end_date=`) hits the `&&` guard and is correctly skipped, so this case works, but a typo like `start_date=2026-6-1` (single-digit month/day) is also accepted by the regex-free path.

**Suggested fix:** apply the same `preg_match('/^\d{4}-\d{2}-\d{2}$/', ...)` + `checkdate()` check used for `date` to the new params, and return 422 with a clear message. Alternatively, accept ISO dates via `Carbon::createFromFormat('Y-m-d', $value)` and bail with 422 on parse failure. Reuse the existing `validate` / `Validator::make` machinery already in the project (see `ReportsController` for the `Carbon::parse` pattern that silently accepts garbage — a separate, pre-existing smell, but the new code should not propagate it).

The same applies symmetrically: the `end_date` is not checked to be `>= start_date` either. Adding that check is optional but worth considering.

## Triage

- Decision: `VALID` — `start_date`/`end_date` params bypassed date validation while `date` param had regex+checkdate.
- Root cause: `index()` used raw string passthrough to `whereBetween` without format validation.
- Fix: Applied `preg_match('/^\d{4}-\d{2}-\d{2}$/', ...)` + `checkdate()` to both params, added `end_date >= start_date` check, returns 422 on failure. Same pattern as existing `date` param validation. Added 5 new tests covering invalid formats, semantic invalidity, single-digit months, and reversed range.
- Files changed: `app/Http/Controllers/Api/DailyServiceEntryController.php`, `tests/Feature/Api/DailyEntryApiTest.php`
