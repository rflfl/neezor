---
provider: manual
pr:
round: 4
round_created_at: 2026-06-15T01:54:25Z
status: resolved
file: app/Http/Controllers/Api/ReportsController.php
line: 22
severity: high
author: claude-code
provider_ref:
---

# Issue 012: ReportsController crashes on invalid `start_date`/`end_date` (500)

## Review Comment

`ReportsController::__invoke` (lines 22-28) feeds the query-string date params straight into `Carbon::parse()` without format validation. The round-1 fix in `DailyServiceEntryController::index()` (commit `1ee0fda2`) added the `preg_match('/^\d{4}-\d{2}-\d{2}$/')` + `checkdate()` block specifically because `Carbon::parse()` is not safe at the API boundary:

```php
$startDate = $request->input('start_date')
    ? Carbon::parse($request->input('start_date'))->startOfDay()
    : Carbon::today()->startOfMonth();
$endDate = $request->input('end_date')
    ? Carbon::parse($request->input('end_date'))->endOfDay()
    : Carbon::today()->endOfMonth();
```

`Carbon::parse('garbage')` throws `Carbon\Exceptions\InvalidFormatException`, which Laravel surfaces as HTTP 500. The TechSpec at `_techspec.md:143` explicitly states: *"422 (invalid date range — already validated implicitly via `Carbon::parse`)"* — that claim is false. A stale bookmark, a manually-edited URL, or a future front-end bug passing a `Date` object serialized as a locale string will all 500 the JSON endpoint.

The new `payment_methods` aggregation is the first thing the new "Pagamentos" tab hits, and `Reports.vue:122` always sends a `start_date` / `end_date` (defaults to current month), so the endpoint is now on the hot path for every owner who opens the new tab.

**Suggested fix:** extract the validation block from `DailyServiceEntryController:36-66` into a shared helper (e.g. a `ValidatesDateRange` trait or a static helper on `App\Support\DateRange`) and reuse it in both controllers. The helper should:
- reject one-sided range params with 422 (already done in `DailyServiceEntryController:27-34`)
- validate the `Y-m-d` regex and `checkdate()` for each supplied date
- enforce `end_date >= start_date`
- return the same `{message, errors: {…}}` shape

```php
// In ReportsController::__invoke
$dates = $this->parseDateRangeOrFail($request);
if ($dates instanceof JsonResponse) return $dates;
[$startDate, $endDate] = $dates;
```

`MonthlyExpenseController::summary` (`app/Http/Controllers/Api/MonthlyExpenseController.php:80-86`) has the same latent issue and should be migrated to the same helper for consistency, but that is out of scope for this PRD.

## Triage

- Decision: `VALID`
- Root cause: `ReportsController::__invoke` (line 22-28) calls `Carbon::parse()` directly on raw `start_date`/`end_date` query params without format validation. Invalid input throws `Carbon\Exceptions\InvalidFormatException` → HTTP 500.
- Fix approach: Extract the date validation logic from `DailyServiceEntryController::index()` into a reusable `App\Support\DateRange` static helper method, then use it in `ReportsController`. The helper will validate Y-m-d format via `preg_match` + `checkdate()`, enforce `end_date >= start_date`, reject one-sided ranges, and return a 422 `JsonResponse` on failure or a `[Carbon, Carbon]` tuple on success.
- Implementation: Created `app/Support/DateRange.php` with `parseOrFail()` static method. Updated `ReportsController::__invoke()` to call it instead of raw `Carbon::parse()`. Added `Illuminate\Http\JsonResponse` return type to `__invoke`. Added 6 new tests in `ReportsTest` covering invalid format, invalid date (Feb 30), start > end, one-sided range, and no-date default.
- Verification: All 16 ReportsTest pass. Full `php artisan test` shows 690 passed (same pre-existing 13 failures in CashRegisterStatus/CashRegisterApi — unrelated stale/open detection logic).
