---
provider: manual
pr:
round: 9
round_created_at: 2026-06-15T03:27:06Z
status: resolved
file: app/Support/DateRange.php
line: 20
severity: low
author: claude-code
provider_ref:
---

# Issue 033: `DateRange::parseOrFail` calls `Carbon::today()` twice on the no-date default path

## Review Comment

`DateRange::parseOrFail` line 20 invokes `Carbon::today()` twice in the same expression:

```php
if (!$request->start_date && !$request->end_date) {
    return [Carbon::today()->startOfMonth(), Carbon::today()->endOfMonth()];
}
```

The two `Carbon::today()` calls happen sequentially in a single function call with no I/O, locking, or async work between them, so the chance of them returning different days is astronomically low (microseconds). In practice the helper is fine. But the pattern has two concrete problems:

1. **The intent is opaque.** A future reader has to verify that `Carbon::today()` is idempotent within a single function call (it is, today) and that the two calls would never differ (they won't, on a single thread) before they can trust the returned range. A `$now = Carbon::today();` capture on the line above makes the intent self-evident — "we want the current month as of this instant" — and removes the second-guess.

2. **The same pattern is fragile to refactors.** A future "extract the default into its own helper" or "wrap in a try/catch" that introduces *any* work between the two calls would silently break the contract. PHP doesn't currently have async/await in the request-handling path, but clock reads are not guaranteed to be inlined by future runtimes, and the helper is small enough that a future contributor might add logging or a cache lookup between the two calls without realizing it invalidates the range.

The fix is one line, plus a rename:

```php
if (!$request->start_date && !$request->end_date) {
    $now = Carbon::today();
    return [$now->startOfMonth(), $now->endOfMonth()];
}
```

The test at `DateRangeTest:84-96` already freezes the clock with `Carbon::setTestNow()` and the assertion would be unchanged. The change is a refactor, not a behavior change — the helper still returns `[startOfMonth, endOfMonth]` of the current day.

A second-best alternative is to compose the pair into a single `Carbon` call:

```php
if (!$request->start_date && !$request->end_date) {
    $first = Carbon::today()->startOfMonth();
    return [$first, $first->copy()->endOfMonth()];
}
```

This is equivalent and reads slightly differently; the `$now` capture is the more conventional Laravel idiom.

Note: the test `test_parse_or_fail_returns_current_month_when_no_dates_supplied` at `DateRangeTest:84-96` already guards the deterministic-clock case (round-7 issue 029 fix). This issue is about the *helper*, not the test — the test would still pass identically after the fix. The fix is a code-clarity / future-proofing change, not a behavior change. The risk window is essentially zero today; the value is in making the contract explicit for the next reader.

## Triage

- Decision: `VALID`
- Root cause: `DateRange::parseOrFail` line 20 calls `Carbon::today()` twice — once for `startOfMonth()` and once for `endOfMonth()`. No functional bug, but code clarity and future-proofing concern.
- Fix approach: Capture `Carbon::today()` into a `$now` variable on the line above the return, then use `$now->startOfMonth()` and `$now->endOfMonth()`. No test changes needed — the existing test at `DateRangeTest:84-96` freezes the clock with `setTestNow()` and will pass identically.
