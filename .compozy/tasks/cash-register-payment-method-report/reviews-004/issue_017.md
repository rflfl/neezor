---
provider: manual
pr:
round: 4
round_created_at: 2026-06-15T01:54:25Z
status: resolved
file: tests/Feature/Api/ReportsTest.php
line: 294
severity: low
author: claude-code
provider_ref:
---

# Issue 017: Percentage-sum upper bound `[99.5, 100.0]` is too tight for 1-decimal rounding

## Review Comment

`ReportsTest::test_payment_methods_percentages_sum_to_within_one_percent` (lines 266-296) asserts:

```php
$sum = collect($methods)->sum('percentage');
$this->assertGreaterThanOrEqual(99.5, $sum);
$this->assertLessThanOrEqual(100.0, $sum);
```

This is the only test asserting the rounding contract (TechSpec `_techspec.md:188` calls for "within 1 percent"), and the upper bound `100.0` is the wrong side of the rounding envelope. With 5 percentages rounded to 1 decimal, the worst-case sum is anywhere in `[100.0 - 0.05*4, 100.0 + 0.05*4] = [99.8, 100.2]`. The test can fail on a fixture whose unrounded totals would round to `33.4 + 33.3 + 33.4 = 100.1`.

The same test name is reused in `test_payment_methods_percentages_sum_to_one_hundred_with_null_method_entries` (line 340) with the same tight bound.

The TechSpec's wording is "within 1 percent", which supports a wider `±1.0` bound (`[99.0, 101.0]`). The fixture currently in the test (3 pix @ 100, 2 cash @ 100, 1 credit @ 100) rounds to 5 values of 33.3, 33.3, 33.3, 0.0, 0.0 summing to 99.9 — that fixture happens to pass under both bounds. The bound is only brittle against future fixtures, but it is the single most important test for the rounding contract and should not be fragile.

**Suggested fix:** widen the bound to match the spec wording. Also consider asserting the lower bound is 99.0 (not 99.5) so the test catches the `0.1` under-rounding too.

```php
$this->assertGreaterThanOrEqual(99.0, $sum);
$this->assertLessThanOrEqual(101.0, $sum);
```

Apply the same widening in `test_payment_methods_percentages_sum_to_one_hundred_with_null_method_entries` at line 340.

## Triage

- Decision: `valid`
- Notes: The upper bound of 100.0 is indeed too tight — with 5 percentages rounded to 1 decimal, the worst-case sum can reach ~100.2. The TechSpec says "within 1 percent" so [99.0, 101.0] is the correct bound. The current fixture (50+33.3+16.7=100.0) happens to pass but the test is fragile. The same tight bound appears in `test_payment_methods_percentages_sum_to_one_hundred_with_null_method_entries` and should be widened there too.
