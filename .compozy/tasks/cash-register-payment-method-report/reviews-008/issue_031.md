---
provider: manual
pr:
round: 8
round_created_at: 2026-06-15T03:11:10Z
status: resolved
file: app/Http/Controllers/Api/MonthlyExpenseController.php
line: 80
severity: high
author: claude-code
provider_ref:
---

# Issue 031: `MonthlyExpenseController::summary` still uses raw `Carbon::parse()` and 500s on invalid input

## Review Comment

`app/Http/Controllers/Api/MonthlyExpenseController.php:80-86` is the third controller on the Reports page (`/api/monthly-expenses/summary`, consumed by `Reports.vue:139` for the "Despesas" tab) that uses the raw `Carbon::parse()` pattern that round-4 issue 012 and round-6 issue 024 fixed in `ReportsController` and `DailyServiceEntryController`:

```php
$startDate = $request->input('start_date')
    ? Carbon::parse($request->input('start_date'))->startOfDay()
    : Carbon::today()->startOfMonth();

$endDate = $request->input('end_date')
    ? Carbon::parse($request->input('end_date'))->endOfDay()
    : Carbon::today()->endOfMonth();
```

`Carbon::parse('garbage')` throws `Carbon\Exceptions\InvalidFormatException`, which Laravel surfaces as HTTP 500. Verified locally:

```
$ php -r 'require "vendor/autoload.php"; use Carbon\Carbon;
> try { Carbon::parse("garbage"); }
> catch (Exception $e) { echo get_class($e) . ": " . $e->getMessage(); }'
Carbon\Exceptions\InvalidFormatException: Could not parse 'garbage': ...
```

The endpoint is reachable through:

- `GET /api/monthly-expenses/summary?start_date=…&end_date=…` (direct)
- `GET /api/monthly-expenses?start_date=…&end_date=…&category_ids=…` (the listing call from `Reports.vue:139`, which has the same `Carbon::parse` pattern at lines 81 + 85)

Both endpoints are on the same controller method and both share the same bug. A bookmark from a previous month with a typo, a manually-edited URL, or a future front-end bug that passes a non-ISO date string will 500 the JSON endpoint that the Despesas tab depends on.

Round 4 issue 012's triage acknowledged this controller as having "the same latent issue" and noted it was "out of scope for this PRD." Round 5 created the `DateRange::parseOrFail` helper specifically to consolidate this validation. Round 6 migrated `DailyServiceEntryController` to use the helper (commit `9c4a08d4`). The `MonthlyExpenseController` migration is the natural follow-up — the helper exists, is well-tested (12 unit tests + 6 feature tests), and the migration is mechanical.

**Suggested fix:** replace the 6 lines with one call to the helper, and remove the now-unused `Carbon` import if it becomes the only consumer:

```php
public function summary(Request $request)
{
    [$startDate, $endDate] = DateRange::parseOrFail($request);

    $total = MonthlyExpense::whereBetween('expense_date', [$startDate, $endDate])->sum('amount');
    // ... rest unchanged
}
```

The helper's default branch returns `Carbon::today()->startOfMonth()` / `endOfMonth()` when no dates are supplied, which matches the current behavior of the inline ternary. The `whereBetween` with Carbon objects works identically to the current `whereBetween` with Carbon objects (the controller already uses Carbon for `expense_date`).

A feature test should accompany the fix to lock in the new behaviour, mirroring `test_rejects_array_valued_date_params` in `ReportsTest:404-411` and `test_index_rejects_array_valued_date_range_params` in `DailyEntryApiTest:537-544`:

```php
public function test_summary_rejects_invalid_start_date_format(): void
{
    $response = $this->actingAs($this->user)
        ->getJson('/api/monthly-expenses/summary?start_date=not-a-date&end_date=2026-01-31');

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['start_date']);
}

public function test_summary_rejects_array_valued_date_params(): void
{
    $response = $this->actingAs($this->user)
        ->getJson('/api/monthly-expenses/summary?start_date[]=2026-01-01&end_date[]=2026-01-31');

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['start_date']);
}
```

The `MonthlyExpenseController::index()` method (lines 81 + 85 in the listing path, not just `summary`) uses the same pattern and should be migrated in the same change.

## Triage

- Decision: `VALID`
- Notes: The `MonthlyExpenseController::summary()` method used raw `Carbon::parse()` which throws `InvalidFormatException` (HTTP 500) on invalid input. The `index()` method passed raw request strings directly to `whereBetween`. Both were migrated to use `DateRange::parseOrFail()`.

## Resolution

- `app/Http/Controllers/Api/MonthlyExpenseController.php`:
  - Replaced `Carbon\Carbon` import with `App\Support\DateRange`
  - `summary()`: replaced 6-line `Carbon::parse()` ternary with `[$startDate, $endDate] = DateRange::parseOrFail($request)`
  - `index()`: changed `$request->has('start_date') && $request->has('end_date')` to `$request->start_date || $request->end_date` delegating validation to `DateRange::parseOrFail()`
- `tests/Feature/Api/MonthlyExpenseTest.php`:
  - Added `test_summary_rejects_invalid_start_date_format`
  - Added `test_summary_rejects_array_valued_date_params`
  - Added `test_index_rejects_invalid_date_format`
  - Added `test_index_rejects_array_valued_date_params`
  - Added `test_index_rejects_missing_end_date`
- Verified: `composer run test` — 726 passed, 7 skipped (pre-existing), 0 failures
