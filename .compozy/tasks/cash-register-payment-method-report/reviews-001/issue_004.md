---
provider: manual
pr:
round: 1
round_created_at: 2026-06-12T17:21:11Z
status: resolved
file: app/Http/Controllers/Api/ReportsController.php
line: 181
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: `payment_methods` percentages use the wrong denominator

## Review Comment

The percentage calculation divides each method's total by `periodRevenue` (the sum of `gross_amount` for **all** paid entries in the range), but the numerator is the sum of `gross_amount` for paid entries with `payment_method IS NOT NULL`. These two populations differ whenever a paid entry has `payment_method = null`, which the schema allows (the column is nullable). The result: the percentages do not sum to 100% in real data.

Example (real-world):
- 3 paid entries of R$ 100, methods `pix`, `credit`, `cash` → totals 100 each
- 1 paid entry of R$ 50, `payment_method = null` (paid at the counter without specifying a method)
- `periodRevenue` = 350
- `payment_methods` totals: 100 each, sum = 300
- `pix.percentage` = 100/350 = 28.6%, not 33.3%
- Sum of percentages = 85.7%, not 100%
- The donut shows 100% total but the breakdown rows never add up to it

The test `test_payment_methods_percentages_sum_to_within_one_percent` passes only because every fixture sets a non-null `payment_method` via the `paid()` state (which hard-codes `'pix'` on `DailyServiceEntryFactory.php:48`). The test does not simulate the null-method case.

The TechSpec's success criteria include: *"the sum of the table row totals equals the donut grand total and equals the sum of `gross_amount` of paid `daily_service_entries` in the same range"* — this is currently false when any paid entry has a null method.

**Suggested fix:** compute the percentage denominator from the post-processed breakdown itself, not from `periodRevenue`. Replace line 181 with:

```php
$methodRevenue = array_sum(array_column($result, 'total'));
$percentage = $methodRevenue > 0
    ? round(($total / $methodRevenue) * 100, 1)
    : 0.0;
```

Alternatively, scope the aggregation query to `whereNotNull('payment_method')` for both the totals and the denominator (it already does for the totals — just remove the `periodRevenue` reference). Add a test that seeds a paid entry with `payment_method = null` and asserts the percentages still sum to ~100%.

## Triage

- Decision: `valid`
- Notes: The percentage denominator `$periodRevenue` includes paid entries with null `payment_method`, while the numerator excludes them. Fixed by computing `$methodRevenue` from the post-processed breakdown totals. Added test `test_payment_methods_percentages_sum_to_one_hundred_with_null_method_entries` that seeds a paid entry with `payment_method = null` and verifies percentages still sum to ~100%.
