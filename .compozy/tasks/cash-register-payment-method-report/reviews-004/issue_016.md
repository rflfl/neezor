---
provider: manual
pr:
round: 4
round_created_at: 2026-06-15T01:54:25Z
status: resolved
file: resources/js/Pages/Reports.vue
line: 522
severity: low
author: claude-code
provider_ref:
---

# Issue 016: Grand-total row shows hardcoded "100%" instead of computed sum

## Review Comment

`Reports.vue:522` renders a hardcoded `100%` in the grand-total row of the breakdown table:

```vue
<td class="py-3 text-right text-text dark:text-white">100%</td>
```

The body rows above show the server's per-method `m.percentage` values rounded to 1 decimal. With 5 values, the sum of those rounded values is at best ≈ 100.0 and at worst somewhere in `[99.5, 100.5]` depending on the underlying fractions (see `ReportsTest::test_payment_methods_percentages_sum_to_within_one_percent` at `tests/Feature/Api/ReportsTest.php:294-295`, which asserts the looser bound `99.5 ≤ sum ≤ 100.0` precisely because of this rounding).

The hardcoded `100%` is therefore a lie: the page tells the user "the rows add to 100% exactly" while the data says they add to 99.5%–100.5%. The PRD's reconciliation integrity criterion (`_prd.md:111`) calls for the table grand total to equal the donut grand total, which is `paymentsGrandTotal` / a separate sum — not the per-row percentage sum.

The fix is two lines — compute the value and bind it. Use the `paymentMethod` row sum so the display is self-consistent with what the test asserts.

**Suggested fix:**

```ts
const paymentsGrandPercentage = computed(() => {
  const methods = report.value?.payment_methods ?? [];
  if (!methods.length) return 0;
  return Math.round(methods.reduce((s: number, m: any) => s + m.percentage, 0));
});
```

```vue
<td class="py-3 text-right text-text dark:text-white">{{ paymentsGrandPercentage }}%</td>
```

If a tighter consistency is desired, render `≈ 100%` with a tooltip showing the exact sum; the user already sees the 1-decimal rounded values, and the `≈` symbol is honest about the rounding.

## Triage

- Decision: `valid`
- Notes: Hardcoded `100%` on grand-total row is misleading because per-method percentages are individually rounded to 1 decimal place, so their sum may not equal exactly 100. Fix: added `paymentsGrandPercentage` computed property that sums `m.percentage` values and rounds to nearest integer, then bound it in the template in place of the hardcoded value.
- Pre-existing failures: 13 tests fail in CashRegisterStatusTest, CashRegisterApiTest, and DailyServiceEntryPackageSuggestionTest — all related to stale/open cash register state detection. None related to this change. ReportsTest: 16/16 pass. Frontend build: clean.
