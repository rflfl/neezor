---
provider: manual
pr:
round: 5
round_created_at: 2026-06-15T02:23:39Z
status: resolved
file: app/Support/DateRange.php
line: 53
severity: medium
author: claude-code
provider_ref:
---

# Issue 020: `DateRange::isValidDate` is `private static` and unreachable from the controller that originated the pattern

## Review Comment

Round 4 extracted the date-validation regex+`checkdate` block from `DailyServiceEntryController::index()` into `DateRange::isValidDate` (line 53), but the helper is declared `private static`. The controller that was the *source* of the pattern now has **two** copies of the same code, not one:

- `DailyServiceEntryController.php:39-42` — the range `start_date` branch (this is what round-4 partially refactored via the `DateRange::parseOrFail` path used by `ReportsController`).
- `DailyServiceEntryController.php:70-74` — the single `date` branch, which still inlines the same `preg_match` + `explode` + `checkdate` logic:

```php
$valid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->date) === 1;
if ($valid) {
    [$year, $month, $day] = explode('-', $request->date);
    $valid = checkdate((int) $month, (int) $day, (int) $year);
}
```

`DateRange::parseOrFail` covers the `start_date` + `end_date` case (the case the round-4 fix targeted for `ReportsController`) but does not cover the single-`date` case that `DailyServiceEntryController` also validates. The half-finished extraction means the controller that motivated the helper cannot actually call it. A future change to the date format (e.g. add `Y/m/d` support) has to be made in two places, and the second place is easy to miss.

**Suggested fix:** promote the helper to `public static` and call it from both branches. Optionally, add a `DateRange::parseDateOrFail(string $field, mixed $raw): Carbon` companion for the single-`date` path so the `DailyServiceEntryController::index()` `date` branch becomes a one-liner:

```php
final class DateRange
{
    public static function isValidDate(string $date): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return false;
        }
        [$year, $month, $day] = explode('-', $date);
        return checkdate((int) $month, (int) $day, (int) $year);
    }

    public static function parseSingleOrFail(string $field, mixed $raw): Carbon
    {
        if (! is_string($raw) || ! self::isValidDate($raw)) {
            throw ValidationException::withMessages([
                $field => ['Parâmetro "' . $field . '" inválido. Use o formato YYYY-MM-DD.'],
            ]);
        }
        return Carbon::parse($raw);
    }
}
```

Then the `date` branch in `DailyServiceEntryController:69-83` becomes one call:

```php
} elseif ($request->date) {
    $query->where('service_date', DateRange::parseSingleOrFail('date', $request->date));
}
```

The `MonthlyExpenseController` and `CashRegisterController` `Carbon::parse` paths identified in round-4 issue 012's comment can also migrate to this helper as a follow-up, but that is out of scope for this PRD and not part of this issue.

## Triage

- Decision: `VALID`
- Notes: `DateRange::isValidDate` was `private static`, making it unreachable from `DailyServiceEntryController` which still had duplicated inline validation for the single `date` parameter. Root cause: incomplete extraction during round-4 refactoring. Fix: promote `isValidDate` to `public static`, add `parseSingleOrFail` method, and refactor the controller's single-date branch to use it. The controller's range-validation block (lines 37-69) was left untouched because its error format uses explicit `response()->json()` instead of `ValidationException`, making it a different pattern. The issue only targeted the single `date` branch as specified.
