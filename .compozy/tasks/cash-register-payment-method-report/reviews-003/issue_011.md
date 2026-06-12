---
provider: manual
pr:
round: 3
round_created_at: 2026-06-12T19:05:11Z
status: resolved
file: app/Http/Controllers/Api/DailyServiceEntryController.php
line: 27
severity: low
author: claude-code
provider_ref:
---

# Issue 011: `index()` silently ignores one-sided date range params

## Review Comment

The round-1 fix for issue 002 added full validation for `start_date` and `end_date` when **both** are present, but did not address the case where **only one** of the two is provided. The current gate is:

```php
if ($request->start_date && $request->end_date) {
    // ... full validation, then whereBetween
} elseif ($request->date) {
    // single-day mode
} elseif ($request->today) {
    // today mode
}
```

If a caller passes `?start_date=2026-06-01` (no `end_date`) or `?end_date=2026-06-07` (no `start_date`), the `if` is false, the code falls through to the single-day branches, and the partial range is **silently ignored**. The user gets an unfiltered listing (or today's, depending on the other params) with no error and no warning.

Concrete failure modes:

1. The owner builds a link by hand (`/api/daily-service-entries?start_date=2026-06-01`) expecting "from June 1st onwards". The API returns today's entries (or an empty result) with no indication that the `start_date` was discarded.
2. A front-end bug in a future page passes only `end_date`; the validation suite (which always uses both) does not catch the bug; the user sees wrong data.
3. The 4 new tests in `DailyEntryApiTest` (round-1 fix) all pass `start_date` AND `end_date` together. There is no test for the one-sided case.

**Suggested fix:** pick one of two explicit behaviours, and reject the other:

- **Strict:** require both when either is provided. If `start_date` is set without `end_date` (or vice versa), return 422 with a clear message ("Informe start_date e end_date juntos, ou nenhum dos dois").
- **Permissive with default:** if only `start_date` is provided, default `end_date` to today (and vice versa). Apply the same regex + `checkdate` validation to the supplied one. Add a test for each one-sided case.

The strict option is safer (no surprise defaults) and matches the round-1 fix philosophy of "validate or reject, never ignore". A test like `test_index_rejects_start_date_without_end_date_with_422` and `test_index_rejects_end_date_without_start_date_with_422` should be added to `DailyEntryApiTest` to lock in the chosen behaviour.

## Triage

- Decision: `VALID`
- Root cause: `index()` method in `DailyServiceEntryController` had no guard for one-sided date range params — when only `start_date` or `end_date` was provided, the `if (start_date && end_date)` gate was false and the param was silently ignored, falling through to `date`/`today` branches or unfiltered listing.
- Fix: Added a guard before the existing range check that returns 422 when exactly one of `start_date`/`end_date` is present, with a clear message: "Os parâmetros \"start_date\" e \"end_date\" devem ser informados juntos."
- Tests added:
  - `test_index_rejects_start_date_without_end_date_with_422`
  - `test_index_rejects_end_date_without_start_date_with_422`
- Both new tests pass. Full suite: 697 passed, 6 skipped, 0 failures.
