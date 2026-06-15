---
provider: manual
pr:
round: 6
round_created_at: 2026-06-15T02:44:17Z
status: resolved
file: app/Http/Controllers/Api/DailyServiceEntryController.php
line: 37
severity: high
author: claude-code
provider_ref:
---

# Issue 024: `DailyServiceEntryController::index()` 500s on array-valued `start_date`/`end_date` params

## Review Comment

Round 5 fixed the same class of bug for `ReportsController` (commit `6a046b25`, addressing round-5 issue 023) by adding an `is_string` guard inside `DateRange::parseOrFail` (lines 23-27). The fix was scoped to the `ReportsController` path. `DailyServiceEntryController::index()` — the controller that was the *original source* of the duplicated validation pattern — still has the same `TypeError` bug for the `start_date` + `end_date` range case.

The relevant block (lines 37-69):

```php
if ($request->start_date && $request->end_date) {
    $errors = [];

    $startValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->start_date) === 1;
    if ($startValid) {
        [$year, $month, $day] = explode('-', $request->start_date);
        $startValid = checkdate((int) $month, (int) $day, (int) $year);
    }
    ...
    $query->whereBetween('service_date', [$request->start_date, $request->end_date]);
}
```

With a request like `?start_date[]=2026-01-01&end_date[]=2026-01-31`, the one-sided guard at line 28 evaluates both arrays as truthy and the `xor` condition is `false` (both halves are false), so the code falls into the `if` block. Line 40 calls `preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->start_date)` with `$request->start_date === ['2026-01-01']` (an array). `preg_match` is strictly typed in PHP 8 and throws:

```
TypeError: preg_match(): Argument #2 ($subject) must be of type string, array given
```

Laravel surfaces this as HTTP 500.

Verified locally with a hand-built `$_GET`:
```
one-sided: false
TypeError: preg_match(): Argument #2 ($subject) must be of type string, array given
```

The exact same payload already returns 422 cleanly for `GET /api/reports` after commit `6a046b25`. The `DailyServiceEntryController` path is now the *only* endpoint that still 500s on this input. `GET /api/daily-service-entries` is the primary entry point for the new drill-down from `Reports.vue:529` (`goToMethodEntries`), so a deep link from a future front-end bug passing an array would 500 the SPA immediately.

Round 5's fix to `ReportsController` is the template — the same `DateRange::parseOrFail` should be called from this controller's range branch and the inline 40-line block deleted. The one-sided case at lines 28-35 is covered by the helper's first check, the format check at lines 40-56 is covered by the helper's regex+`checkdate` block, the `end >= start` check at line 58 is covered by the helper's string comparison, and the array-guard is covered by the helper's `is_string` check. After the refactor, the controller is one line for the range case plus the existing `parseSingleOrFail` line for the single-`date` case.

**Suggested fix:**

```php
public function index(Request $request)
{
    $query = DailyServiceEntry::with(['customer', 'professional', 'service']);

    if ($request->start_date || $request->end_date) {
        [$startDate, $endDate] = DateRange::parseOrFail($request);
        $query->whereBetween('service_date', [$startDate, $endDate]);
    } elseif ($request->date) {
        $query->where('service_date', DateRange::parseSingleOrFail('date', $request->date));
    } elseif ($request->today) {
        $query->where('service_date', Carbon::today());
    }
    // ... rest unchanged
}
```

A feature test should accompany the fix to lock in the new behaviour:

```php
public function test_index_rejects_array_valued_date_range_params(): void
{
    $response = $this->actingAs($this->user)
        ->getJson('/api/daily-service-entries?start_date[]=2026-01-01&end_date[]=2026-01-31');

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['start_date']);
}
```

## Triage

- Decision: `valid`
- Root cause: `DailyServiceEntryController::index()` (lines 37-69) has inline date range validation that does not guard against array-valued parameters. `preg_match()` called with an array argument throws PHP 8 `TypeError` → HTTP 500. The same bug class was already fixed in `ReportsController` (round 5, commit `6a046b25`) via `DateRange::parseOrFail()` which includes the `is_string` guard.
- Fix approach: Replace the 42-line inline validation block (lines 28-74) with `DateRange::parseOrFail()`. The helper validates one-sided params, array types, format, and date ordering — all in one call. Format Carbon instances back to `Y-m-d` for `whereBetween` to maintain SQLite compatibility.
- Test impacts:
  - Two existing one-sided-error message assertions must be updated (the message differs slightly from the original inline response)
  - Add new test `test_index_rejects_array_valued_date_range_params` for the array-valued input case
