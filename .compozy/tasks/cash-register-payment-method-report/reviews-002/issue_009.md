---
provider: manual
pr:
round: 2
round_created_at: 2026-06-12T18:14:27Z
status: resolved
file: app/Http/Controllers/Api/ReportsController.php
line: 169
severity: low
author: claude-code
provider_ref:
---

# Issue 009: `buildPaymentMethodBreakdown` has an unused `periodRevenue` parameter

## Review Comment

The round-1 fix to issue 004 changed the percentage denominator from `periodRevenue` to `array_sum(array_column($result, 'total'))` (the sum of the breakdown rows themselves, excluding null-method entries). The function signature was kept:

```php
$paymentMethods = $this->buildPaymentMethodBreakdown($paymentMethodRows, $periodRevenue);  // L96

private function buildPaymentMethodBreakdown($rows, float $periodRevenue): array
{
    $rowMap = [];
    foreach ($rows as $row) { $rowMap[$row->payment_method] = $row; }

    $result = [];
    foreach (PaymentMethod::ALL as $method) {
        ...
        $result[] = ['method' => $method, ..., 'percentage' => 0.0];
    }

    $methodRevenue = array_sum(array_column($result, 'total'));  // ← actually used
    foreach ($result as &$item) {
        $item['percentage'] = $methodRevenue > 0
            ? round(($item['total'] / $methodRevenue) * 100, 1)
            : 0.0;
    }
    unset($item);
    ...
    return $result;
}
```

`$periodRevenue` is no longer referenced in the function body. The caller still passes it. The result is dead code that misleads future readers (they will assume `periodRevenue` is the denominator, which is the very bug issue 004 fixed).

**Suggested fix:** drop the parameter from both the call site and the function signature:

```php
$paymentMethods = $this->buildPaymentMethodBreakdown($paymentMethodRows);  // L96

private function buildPaymentMethodBreakdown($rows): array
{
    ...
}
```

The `PaymentMethod` import at the top of the file is still required (used by `$methodRevenue`'s neighbours and the LABELS lookup), so it does not become a dead import.

Low severity (code cleanliness, not a runtime issue), but easy to address in the same PR that closed issue 004.

## Triage

- Decision: `VALID`
- Notes: `$periodRevenue` is passed to `buildPaymentMethodBreakdown` at line 96 but never referenced in the function body. The function calculates its own denominator via `array_sum(array_column($result, 'total'))`. This is dead code leftover from issue 004 fix. Fix: remove param from signature (line 169) and from call site (line 96). No test updates needed since this is a private method refactor with no behavioral change.
