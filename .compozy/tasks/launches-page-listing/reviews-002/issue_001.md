---
provider: manual
pr:
round: 2
round_created_at: 2026-06-11T03:08:03Z
status: resolved
file: app/Http/Controllers/Api/DailyServiceEntryController.php
line: 23
severity: high
author: claude-code
provider_ref:
---

# Issue 001: Carbon::parse($request->date) throws on invalid input, causing 500

## Review Comment

The fix for round-1 issue 003 changed the date filter in `DailyServiceEntryController::index` from a string comparison to `Carbon::parse($request->date)`:

```php
if ($request->date) {
    $query->where('service_date', Carbon::parse($request->date));
} elseif ($request->today) {
    $query->where('service_date', Carbon::today());
}
```

The change was needed so the filter matches records the factory creates (the date cast serializes `service_date` as `Y-m-d H:i:s` in SQLite, so a plain `Y-m-d` string no longer matches). The fix is correct for the happy path, but it regresses the failure mode for malformed input.

`Carbon::parse` is lenient on some inputs (e.g., `Carbon::parse('')` returns `now()`; `Carbon::parse('2026-06-10T14:30:00Z')` parses to a specific time, changing the day-window semantics), and it throws `Carbon\Exceptions\InvalidFormatException` on unparseable input such as `foo`, `2026-13-45`, or `2026-06-10 garbage`. There is no try/catch and no input validation, so the request returns 500 with a message that leaks database-driver internals (e.g., "The timezone could not be found in the database").

The pre-fix code (`where('service_date', $request->date)`) was forgiving — an invalid `?date=` value would just yield zero results. The new code is strict and crashes. The page always sends a `localDateStr()` value, so this does not break the Lançamentos page itself, but the API is now exposed to other consumers (mobile, integrations, future pages) that may send arbitrary date strings, and a 500 is a worse user signal than an empty list. The error message also discloses internal state.

**Fix:** validate the input before parsing. A regex check (or a FormRequest) catches the most common case and converts the rest into a controlled 422:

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

The check preserves the new (correct) Carbon-based matching for valid `YYYY-MM-DD` values and rejects malformed input with a 422 before the parser can throw. An alternative is a `try { Carbon::parse(...) } catch (InvalidFormatException $e) { return response()->json([...], 422); }` wrapper, but the regex form is cheaper and gives a more useful error message.

Add a regression test in `DailyEntryApiTest` that sends `?date=foo` and asserts a 422 (or, if the team prefers forgiving behaviour, a 200 with `data=[]`). This pins the chosen contract so a future change cannot silently re-introduce a 500.

## Triage

- Decision: `VALID`
- Notes: Added regex guard (`/^\d{4}-\d{2}-\d{2}$/`) before `Carbon::parse()` in `index()` — returns 422 with clear error message on malformed `?date=` input. Added regression test `test_rejects_invalid_date_format_with_422` in `DailyEntryApiTest`. All 13 tests pass, including the new assertion. Fix follows the review's recommended approach exactly.
