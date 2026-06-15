---
provider: manual
pr:
round: 7
round_created_at: 2026-06-15T03:01:16Z
status: resolved
file: tests/Unit/Support/DateRangeTest.php
line: 99
severity: low
author: claude-code
provider_ref:
---

# Issue 030: `test_parse_or_fail_throws_on_array_typed_params` does not actually exercise the array-typed guard

## Review Comment

`DateRangeTest::test_parse_or_fail_throws_on_array_typed_params` (lines 99-104) is named to test the array-typed guard at `DateRange::parseOrFail` lines 23-27, but the test setup triggers the one-sided check at lines 13-17 instead. The test passes — it asserts `ValidationException` is thrown — but it does not actually exercise the code path its name promises:

```php
public function test_parse_or_fail_throws_on_array_typed_params(): void
{
    $request = Request::create('/api/reports', 'GET', ['start_date' => ['2026-01-01']]);
    $this->expectException(ValidationException::class);
    DateRange::parseOrFail($request);
}
```

With `['start_date' => ['2026-01-01']]` and no `end_date`, the helper's one-sided check at line 13 evaluates:

```
($array && !$null) || (!$array && $null)
= (true && true) || (false && true)
= true
```

The one-sided check fires first, throws `'Informe start_date e end_date juntos, ou nenhum dos dois.'`, and the array-typed guard at lines 23-27 is never reached. The test never exercises:

```php
if (! is_string($request->start_date) || ! is_string($request->end_date)) {
    throw ValidationException::withMessages([
        'start_date' => ['Parâmetros inválidos.'],
    ]);
}
```

The test is a false positive on its own promise: a future refactor that removes the array-typed guard would leave this test green, and the array-typed regression would ship undetected. The feature test at `tests/Feature/Api/ReportsTest.php:404-411` (`test_rejects_array_valued_date_params`) and `tests/Feature/Api/DailyEntryApiTest.php:537-544` (`test_index_rejects_array_valued_date_range_params`) do cover the array-typed guard end-to-end, but at the HTTP layer; the unit test that claims to cover it at the helper layer doesn't.

**Suggested fix:** use both params as arrays so the one-sided check is `false` and the array-typed guard actually fires:

```php
public function test_parse_or_fail_throws_on_array_typed_params(): void
{
    $request = Request::create('/api/reports', 'GET', [
        'start_date' => ['2026-01-01'],
        'end_date' => ['2026-01-31'],
    ]);
    $this->expectException(ValidationException::class);
    DateRange::parseOrFail($request);
}
```

A stronger version of the test also asserts the message comes from the array-typed guard, not the one-sided or format checks:

```php
public function test_parse_or_fail_throws_on_array_typed_params_with_array_message(): void
{
    $request = Request::create('/api/reports', 'GET', [
        'start_date' => ['2026-01-01'],
        'end_date' => ['2026-01-31'],
    ]);
    try {
        DateRange::parseOrFail($request);
        $this->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        $errors = $e->errors();
        $this->assertArrayHasKey('start_date', $errors);
        $this->assertSame('Parâmetros inválidos.', $errors['start_date'][0]);
    }
}
```

Either variant closes the gap. The first is sufficient for a regression guard; the second pins down the message exactly so a future re-wording of the error string shows up in the diff as a deliberate change rather than a silent break.

## Triage

- Decision: `VALID`
- Notes:
  - The test at line 99 only passed `start_date` as an array without `end_date`, causing the one-sided check (DateRange.php:13) to fire before the array-typed guard (DateRange.php:23) was ever reached.
  - **Fix:** Changed the test to pass both `start_date` and `end_date` as arrays, so the one-sided check evaluates to `false` and the array-typed guard actually executes.
  - **Stronger variant added:** `test_parse_or_fail_throws_on_array_typed_params_with_message` asserts the specific error message `'Parâmetros inválidos.'` from the array-typed guard, pinning down the exact error string.
  - All 16 DateRangeTest tests pass (31 assertions), and full suite passes (721 passed, 7 skipped).
