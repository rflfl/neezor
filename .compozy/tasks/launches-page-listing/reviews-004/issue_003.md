---
provider: manual
pr:
round: 4
round_created_at: 2026-06-11T03:41:17Z
status: resolved
file: app/Http/Controllers/Api/DailyServiceEntryController.php
line: 30
severity: low
author: claude-code
provider_ref:
---

# Issue 003: [$y, $m, $d] destructure of YYYY-MM-DD is order-confusing at the call site

## Review Comment

The new calendar-validity check after the regex splits the date string and casts each component to int:

```php
[$y, $m, $d] = explode('-', $request->date);
if (! checkdate((int) $m, (int) $d, (int) $y)) {
```

`checkdate(int $month, int $day, int $year)` — the parameter order is **month, day, year**. The destructure above produces `$y, $m, $d` in the order **year, month, day**. The call site then uses `$m` for the first arg, `$d` for the second, `$y` for the third. A reader scanning the call has to mentally permute the destructured variables against `checkdate`'s signature, and the variable names themselves don't help (none of them say "month" or "day" — `$m` and `$d` are short enough to be misread).

`$y` for year is conventional, but `$m` is ambiguous (month? minute? modulo? in this codebase `useCashRegisterStatus.ts` exports `m` for "minutes"). `$d` is even more ambiguous (day? date? delta?). When this block gets refactored — for example, to add a time component, or to switch to `sscanf` — the call to `checkdate` is a likely place to introduce a swap bug.

**Fix:** rename the destructured variables so the call reads top-to-bottom against `checkdate`'s signature, or use a helper that makes the order explicit. Two options:

1. Inline-rename to match `checkdate`'s parameter order:
   ```php
   [$year, $month, $day] = explode('-', $request->date);
   if (! checkdate((int) $month, (int) $day, (int) $year)) {
   ```
   The full-word names make the call self-documenting and the destructure order matches the source string order (year-month-day, ISO 8601). The call site reads month, day, year — the same order as `checkdate`'s signature.

2. `sscanf` with the format string carrying the order:
   ```php
   $parsed = sscanf($request->date, '%4d-%2d-%2d');
   if ($parsed === null || ! checkdate($parsed[1], $parsed[2], $parsed[0])) {
   ```
   The `sscanf` format string makes the order explicit at the call site, but it still requires the reader to map indices. The destructure form is clearer.

The full-word rename (option 1) is the simplest change and removes the silent risk of a future swap.

## Triage

- Decision: `valid`
- Notes: The `[$y, $m, $d]` destructure is confusing at the `checkdate` call site. Renamed to `[$year, $month, $day]` so the call reads clearly: `checkdate((int) $month, (int) $day, (int) $year)`. All 575 tests pass.
