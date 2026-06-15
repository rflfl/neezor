---
provider: manual
pr:
round: 6
round_created_at: 2026-06-15T02:44:17Z
status: resolved
file: tests/Unit/Support/DateRangeTest.php
line: 10
severity: low
author: claude-code
provider_ref:
---

# Issue 027: `DateRangeTest` does not unit-test `DateRange::parseOrFail`

## Review Comment

`tests/Unit/Support/DateRangeTest.php` is the unit-test home for the new `DateRange` helper. It covers `isValidDate` (4 cases, lines 13-39) and `parseSingleOrFail` (5 cases, lines 42-79) but **does not directly test `parseOrFail`** — the most complex method in the class, with five distinct error paths:

1. one-sided range (lines 13-17 of `DateRange.php`)
2. no-date default (lines 19-21)
3. array-typed params (lines 23-27)
4. invalid format / `end < start` (lines 29-45)
5. success path returning the parsed `Carbon` pair (lines 47-50)

The only coverage for `parseOrFail` is indirect, through the HTTP-stack feature tests in `tests/Feature/Api/ReportsTest.php` (the 7 new tests added in round 4 + round 5). Those tests exercise the happy path and the 422-rejection paths via the JSON endpoint, but they:

- boot the full Laravel app (slower per test)
- depend on `TestCase::setUp()` and `RefreshDatabase` (more setup time, more flake surface)
- assert on the JSON response shape, not on the helper's return value
- never exercise the no-date default branch (line 19-21) — every `ReportsTest` case sends at least one date param

A unit test of `parseOrFail` would catch:

- changes to the no-date default (currently `Carbon::today()->startOfMonth()` / `endOfMonth()`) that subtly break the contract
- the array-typed guard without going through the HTTP layer
- regressions in the `end < start` comparison (string vs Carbon comparison)
- the throw vs return type contract (e.g., a future refactor accidentally returning `array|JsonResponse` again)

**Suggested fix:** add a `// parseOrFail` section to `DateRangeTest` that exercises each branch directly:

```php
// parseOrFail
public function test_parse_or_fail_returns_current_month_when_no_dates_supplied(): void
{
    $result = DateRange::parseOrFail(Request::create('/api/reports', 'GET'));
    $this->assertCount(2, $result);
    $this->assertSame(Carbon::today()->startOfMonth()->format('Y-m-d'), $result[0]->format('Y-m-d'));
    $this->assertSame(Carbon::today()->endOfMonth()->format('Y-m-d'), $result[1]->format('Y-m-d'));
}

public function test_parse_or_fail_throws_on_one_sided_range(): void
{
    $request = Request::create('/api/reports', 'GET', ['start_date' => '2026-01-01']);
    $this->expectException(ValidationException::class);
    DateRange::parseOrFail($request);
}

public function test_parse_or_fail_throws_on_array_typed_params(): void
{
    $request = Request::create('/api/reports', 'GET', ['start_date' => ['2026-01-01']]);
    $this->expectException(ValidationException::class);
    DateRange::parseOrFail($request);
}

public function test_parse_or_fail_throws_on_invalid_format(): void
{
    $request = Request::create('/api/reports', 'GET', [
        'start_date' => 'not-a-date',
        'end_date' => '2026-01-31',
    ]);
    $this->expectException(ValidationException::class);
    DateRange::parseOrFail($request);
}

public function test_parse_or_fail_throws_when_end_before_start(): void
{
    $request = Request::create('/api/reports', 'GET', [
        'start_date' => '2026-06-01',
        'end_date' => '2026-05-01',
    ]);
    $this->expectException(ValidationException::class);
    DateRange::parseOrFail($request);
}

public function test_parse_or_fail_returns_start_and_end_of_day_carbon_pair(): void
{
    $request = Request::create('/api/reports', 'GET', [
        'start_date' => '2026-01-01',
        'end_date' => '2026-01-31',
    ]);
    [$start, $end] = DateRange::parseOrFail($request);
    $this->assertSame('2026-01-01 00:00:00', $start->format('Y-m-d H:i:s'));
    $this->assertSame('2026-01-31 23:59:59', $end->format('Y-m-d H:i:s'));
}
```

The `Request::create(...)` factory avoids the HTTP-stack cost and gives the unit test full control over the input. The `test_parse_or_fail_returns_start_and_end_of_day_carbon_pair` test in particular pins down the `startOfDay()` / `endOfDay()` semantics — a regression there would silently shift the inclusive window by a day and only show up in a production report.

Note: round 5 created this unit-test file (it did not exist before), so the test suite is young. Adding the missing `parseOrFail` cases while the helper is fresh in the team's mind is cheap; the same coverage gap will be much more expensive to close after the helper is touched again.

## Triage

- Decision: `VALID`
- Notes: Issue correctly identifies that `DateRangeTest` lacked direct unit tests for `parseOrFail`. Added 6 new test methods covering all 5 branches: no-date default (default month), one-sided range, array-typed params, invalid format, end < start, and the success path with startOfDay/endOfDay semantics. All 15 tests pass (9 existing + 6 new). The 13 pre-existing failures in `CashRegisterStatusTest`/`CashRegisterApiTest`/`DailyServiceEntryPackageSuggestionTest` are unrelated to this change.
