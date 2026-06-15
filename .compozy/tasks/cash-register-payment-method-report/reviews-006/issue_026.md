---
provider: manual
pr:
round: 6
round_created_at: 2026-06-15T02:44:17Z
status: resolved
file: tests/Unit/Support/DateRangeTest.php
line: 63
severity: medium
author: claude-code
provider_ref:
---

# Issue 026: `test_parse_single_or_fail_throws_with_correct_field_and_message` has no assertion that the exception was actually thrown

## Review Comment

`tests/Unit/Support/DateRangeTest.php:63-73` is the only test in the suite that inspects the thrown `ValidationException`'s properties:

```php
public function test_parse_single_or_fail_throws_with_correct_field_and_message(): void
{
    try {
        DateRange::parseSingleOrFail('custom_field', 'invalid');
    } catch (ValidationException $e) {
        $errors = $e->errors();
        $this->assertArrayHasKey('custom_field', $errors);
        $this->assertStringContainsString('custom_field', $errors['custom_field'][0]);
        $this->assertStringContainsString('YYYY-MM-DD', $errors['custom_field'][0]);
    }
}
```

The test has no `$this->expectException(ValidationException::class)` and no terminal assertion outside the `try` block. If the implementation of `parseSingleOrFail` is changed to *not* throw (e.g., returns a `Carbon` instance with `startOfDay()` for the invalid input, or silently coerces), the `try` block completes normally, the `catch` block is skipped, and PHPUnit records the test as **passing** with zero assertions executed.

The catch-block assertions only run when an exception is thrown. A passing "zero assertions" test is a false positive — the test would silently green-light a regression that broke the field name, the message format, or the YYYY-MM-DD wording, none of which any other test in the suite covers (the other two `parseSingle_or_fail` tests at lines 49-61 only assert *that* an exception is thrown, not what is in it).

This is a real test bug. The fix is to either:

**(a) Use `expectExceptionMessageMatches` / inspect the message after the expected throw:**

```php
public function test_parse_single_or_fail_throws_with_correct_field_and_message(): void
{
    try {
        DateRange::parseSingleOrFail('custom_field', 'invalid');
        $this->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        $errors = $e->errors();
        $this->assertArrayHasKey('custom_field', $errors);
        $this->assertStringContainsString('custom_field', $errors['custom_field'][0]);
        $this->assertStringContainsString('YYYY-MM-DD', $errors['custom_field'][0]);
    }
}
```

The `$this->fail(...)` is a guard that turns "no exception thrown" into a test failure rather than a silent pass. PHPUnit's `expectException()` cannot be combined with `$e->errors()` introspection in the same test, so the explicit `try`/`fail` is the right pattern when the test needs to inspect exception properties.

**(b) Split into two tests — one for the throw, one for the field/message:**

```php
public function test_parse_single_or_fail_includes_field_name_in_error(): void
{
    try {
        DateRange::parseSingleOrFail('custom_field', 'invalid');
        $this->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        $this->assertArrayHasKey('custom_field', $e->errors());
    }
}

public function test_parse_single_or_fail_includes_date_format_hint_in_message(): void
{
    try {
        DateRange::parseSingleOrFail('custom_field', 'invalid');
        $this->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        $this->assertStringContainsString('YYYY-MM-DD', $e->errors()['custom_field'][0]);
    }
}
```

Either approach closes the silent-pass window. The same pattern is also worth checking in the rest of the suite: any test that uses `try`/`catch` for exception inspection should have a `$this->fail()` guard or an explicit terminal assertion.

## Triage

- Decision: `valid`
- Root cause: Test at `tests/Unit/Support/DateRangeTest.php:63-73` uses `try/catch` to inspect `ValidationException` properties but has no guard (e.g. `$this->fail()`) if the exception is not thrown. PHPUnit silently passes with zero assertions.
- Fix: Add `$this->fail('Expected ValidationException was not thrown.')` after `DateRange::parseSingleOrFail('custom_field', 'invalid')` inside the `try` block.
- Pre-existing failures (unrelated): 13 failures in `CashRegisterStatusTest`, `CashRegisterApiTest`, `DailyServiceEntryPackageSuggestionTest` — all about cash register stale state logic, not affected by this change.
