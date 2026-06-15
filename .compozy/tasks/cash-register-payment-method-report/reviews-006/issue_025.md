---
provider: manual
pr:
round: 6
round_created_at: 2026-06-15T02:44:17Z
status: resolved
file: app/Http/Controllers/Api/DailyServiceEntryController.php
line: 28
severity: medium
author: claude-code
provider_ref:
---

# Issue 025: `DailyServiceEntryController::index()` still has the duplicated range validation that `DateRange` was created to consolidate

## Review Comment

Round 5 introduced `DateRange::parseOrFail` specifically to consolidate the date-range validation that was previously duplicated across `DailyServiceEntryController::index()` and `ReportsController::__invoke()`. The refactor was applied to `ReportsController` (now a one-liner: `[$startDate, $endDate] = DateRange::parseOrFail($request);`) and to the single-`date` branch of `DailyServiceEntryController` (now `DateRange::parseSingleOrFail('date', $request->date)` at line 71). The *range* branch of `DailyServiceEntryController` was left untouched and still inlines the same 40-line block (lines 28-69) that the helper was created to replace:

```php
if (($request->start_date && !$request->end_date) || (!$request->start_date && $request->end_date)) {
    return response()->json([
        'message' => 'Os parâmetros "start_date" e "end_date" devem ser informados juntos.',
        'errors'  => [
            'start_date' => 'Informe start_date e end_date juntos, ou nenhum dos dois.',
        ],
    ], 422);
}

if ($request->start_date && $request->end_date) {
    $errors = [];
    $startValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->start_date) === 1;
    if ($startValid) { [$year, $month, $day] = explode('-', $request->start_date); ... }
    // ... 30 more lines of duplicated validation
}
```

The helper covers every check in that block:
- the one-sided guard → `DateRange::parseOrFail` lines 13-17
- the regex + `checkdate` format validation → lines 31-37
- the `end >= start` comparison → line 39
- the `is_string` array-guard → lines 23-27
- the `null`-only no-date default → lines 19-21

After the refactor, the controller has two copies of the same logic in the same method (the inline range block, and the `parseSingleOrFail` call for the single-`date` branch). A future change to the date format (e.g. add `Y/m/d` support) or to the error message must be made in two places, and the second place is easy to miss.

The refactor also produces a third inconsistency in the same method: the inline block uses `response()->json([...], 422)` (the old codebase pattern, still in 28+ other controllers per the project-wide search), while the new `parseSingleOrFail` call throws `ValidationException::withMessages([...])` (the modern pattern, which the new helper uses). The controller now mixes two error response styles in adjacent branches.

**Suggested fix:** replace the entire range block (lines 28-69) with the helper call:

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

This:
- removes the 40-line block
- removes the `response()->json([...], 422)` calls (the helper's `ValidationException` produces the same JSON shape via Laravel's exception handler, and the existing `DailyEntryApiTest` assertions still pass)
- removes the array-`TypeError` bug (see issue 024)
- brings the controller into parity with `ReportsController::__invoke`

The `use Carbon\Carbon;` import at line 14 is still needed for the `today` branch (line 73), so it does not become a dead import. The `use Illuminate\Validation\ValidationException;` import at line 20 becomes unused after the refactor (the controller no longer throws it directly) and should be removed.

## Triage

- Decision: `VALID`
- Root cause: The refactor in Round 5 applied `DateRange::parseOrFail` to `ReportsController` and `DateRange::parseSingleOrFail` to the single-`date` branch of `DailyServiceEntryController::index()`, but the range branch (lines 28-69) was left untouched, duplicating 40 lines of validation logic.
- Fix approach: Replace the inline range block (lines 28-69) with a `DateRange::parseOrFail($request)` call, guarded by `if ($request->start_date || $request->end_date)` to preserve the no-date-filter behavior. Update tests that check `message` text to assert `errors` content instead (since `ValidationException` renders with a generic "The given data was invalid." message).
- Import notes: `ValidationException` import MUST be kept (used in `store()`). `Carbon` import stays (used for `today` branch). No imports become dead.
- Test impact: 6 existing tests need assertion updates for the new error response format.
