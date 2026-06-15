---
provider: manual
pr:
round: 7
round_created_at: 2026-06-15T03:01:16Z
status: resolved
file: tests/Unit/Support/DateRangeTest.php
line: 84
severity: low
author: claude-code
provider_ref:
---

# Issue 029: `test_parse_or_fail_returns_current_month_when_no_dates_supplied` is time-dependent

## Review Comment

`DateRangeTest::test_parse_or_fail_returns_current_month_when_no_dates_supplied` (lines 84-90) calls `Carbon::today()` in the test body to compute the expected date, and `DateRange::parseOrFail` (line 20 of `DateRange.php`) also calls `Carbon::today()` internally:

```php
public function test_parse_or_fail_returns_current_month_when_no_dates_supplied(): void
{
    $result = DateRange::parseOrFail(Request::create('/api/reports', 'GET'));
    $this->assertCount(2, $result);
    $this->assertSame(Carbon::today()->startOfMonth()->format('Y-m-d'), $result[0]->format('Y-m-d'));
    $this->assertSame(Carbon::today()->endOfMonth()->format('Y-m-d'), $result[1]->format('Y-m-d'));
}
```

The two `Carbon::today()` calls happen at different points in the test run — the test's calls happen *after* the helper's call. If the test process crosses a day boundary between the two calls (i.e., runs at `23:59:59.999999` local time and completes the first `Carbon::today()` at `00:00:00.000001` the next day), the asserted `format('Y-m-d')` strings will differ by one day and the assertion will fail with a date-mismatch message that is hard to debug from CI logs.

In practice the gap is microseconds, so the flake rate is extremely low — but the test pattern is the canonical "time-dependent" smell that the testing literature flags for exactly this reason, and the fix is one line.

**Suggested fix:** freeze the clock with `Carbon::setTestNow()` and assert the same instant on both sides:

```php
public function test_parse_or_fail_returns_current_month_when_no_dates_supplied(): void
{
    Carbon::setTestNow(Carbon::create(2026, 6, 14, 12, 0, 0));

    try {
        $result = DateRange::parseOrFail(Request::create('/api/reports', 'GET'));
        $this->assertCount(2, $result);
        $this->assertSame('2026-06-01', $result[0]->format('Y-m-d'));
        $this->assertSame('2026-06-30', $result[1]->format('Y-m-d'));
    } finally {
        Carbon::setTestNow(); // unset
    }
}
```

The fixed `Carbon::setTestNow(Carbon::create(2026, 6, 14, 12, 0, 0))` makes both `Carbon::today()` calls in the test and the helper return `2026-06-14`, so `startOfMonth()` is `2026-06-01` and `endOfMonth()` is `2026-06-30` on both sides. The `try/finally` block ensures the test clock is restored even if an assertion throws (PHPUnit does not automatically reset `Carbon::setTestNow` between tests).

The same fix should be applied to any future tests in this file that depend on `Carbon::today()` or `Carbon::now()` — `test_parse_single_or_fail_returns_carbon_and_preserves_time` (line 77) is safe (it uses an explicit date string), but `test_is_valid_date_*` (lines 14-39) does not touch `Carbon::today()` and is fine as-is.

A second-best alternative if the team prefers not to use `setTestNow()` is to assert against a property of the result rather than a re-computed value — e.g. `$this->assertSame($result[0]->copy()->startOfMonth()->format('Y-m-d'), $result[0]->format('Y-m-d'))` — but the `setTestNow()` approach is the Laravel idiom and matches the test's existing structure.

## Triage

- Decision: `VALID`
- Root cause: test calls `Carbon::today()` in both the helper (inside `DateRange::parseOrFail`) and the assertion, allowing a day-boundary crossing between the two calls to produce mismatched dates.
- Fix: freeze the clock with `Carbon::setTestNow()`, assert against hardcoded expected values, and restore the clock in a `finally` block.
