---
provider: manual
pr:
round: 3
round_created_at: 2026-06-11T03:23:37Z
status: resolved
file: app/Http/Controllers/Api/DailyServiceEntryController.php
line: 23
severity: high
author: claude-code
provider_ref:
---

# Issue 001: Regex guard accepts semantically invalid dates that still 500 in Carbon::parse

## Review Comment

The round-2 fix for the `Carbon::parse` 500 added a shape-only regex guard:

```php
if ($request->date) {
    if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->date)) {
        return response()->json([
            'message' => 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.',
        ], 422);
    }
    $query->where('service_date', Carbon::parse($request->date));
}
```

The regex `^\d{4}-\d{2}-\d{2}$` only checks the shape of the string — four digits, two digits, two digits. It does not validate the month or day ranges. Strings that match the regex but are not real calendar dates fall through to `Carbon::parse()` and re-introduce the exact `InvalidFormatException` 500 the fix was meant to prevent:

| Input | Regex | `Carbon::parse` |
| --- | --- | --- |
| `2026-13-45` | passes | **throws** → 500 |
| `2026-01-32` | passes | **throws** → 500 |
| `2026-00-01` | passes | silently coerces to 2025-12-01 (silently wrong) |
| `0000-01-01` | passes | parses to year 0 (silently wrong) |
| `2026-06-10` | passes | OK |
| `foo` | rejected | — → 422 |

Verified directly against the controller: `getJson('/api/daily-service-entries?date=2026-13-45')` returns 500 with `Carbon\Exceptions\InvalidFormatException: Could not parse '2026-13-45'...`. The new test (`test_rejects_invalid_date_format_with_422`) only covers `?date=foo`, so the regression is invisible to CI.

This is a regression of the regression: the round-2 fix was supposed to ensure the controller never 500s on `?date=`, but it only catches the most obvious input class. A future contributor who tests with `?date=2026-13-45` will see a 500 and may revert the fix to "fix" it.

**Fix:** validate that the string is a real calendar date, not just a 10-character pattern. The simplest robust approach is `DateTime::createFromFormat`, which returns `false` for invalid month/day combinations and which Laravel's `date_format` rule uses under the hood:

```php
if ($request->date) {
    $parsed = \DateTime::createFromFormat('Y-m-d', $request->date);
    if ($parsed === false || $parsed->format('Y-m-d') !== $request->date) {
        return response()->json([
            'message' => 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.',
            'errors' => ['date' => ['Parâmetro "date" inválido. Use o formato YYYY-MM-DD.']],
        ], 422);
    }
    $query->where('service_date', $parsed);
}
```

The `format(...) !== $request->date` round-trip catches lenient parsing (e.g. `2026-00-01` would parse to `2025-12-01`, the round-trip would expose the mismatch and reject). An equivalent is `try { Carbon::createFromFormat('Y-m-d', $request->date) } catch (InvalidFormatException $e) { return 422; }` — both work; `DateTime` is slightly cheaper and avoids the dependency on Carbon's exception class for the guard.

Add a regression test that pins each failure case so a future change cannot silently re-introduce a 500:

```php
public function test_rejects_semantically_invalid_dates_with_422()
{
    foreach (['2026-13-45', '2026-01-32', '2026-00-01', '0000-01-01'] as $bad) {
        $this->actingAs($this->user)
            ->getJson("/api/daily-service-entries?date={$bad}")
            ->assertUnprocessable();
    }
}
```

The existing `test_rejects_invalid_date_format_with_422` (`?date=foo`) covers the shape-only case; the new one covers the calendar-validity case.

## Triage

- Decision: `VALID`
- Notes: Regex `^\d{4}-\d{2}-\d{2}$` at controller line 23 only validates date shape, not calendar validity. Inputs like `2026-13-45`, `2026-01-32`, `2026-00-01`, and `0000-01-01` pass the regex but throw `InvalidFormatException` in `Carbon::parse` (or silently coerce). The existing test `test_rejects_invalid_date_format_with_422` only covers non-date strings (`?date=foo`), leaving the regression invisible. Fix: replace with `DateTime::createFromFormat('Y-m-d', ...)` with a round-trip check, and add a regression test for the four invalid date values.
