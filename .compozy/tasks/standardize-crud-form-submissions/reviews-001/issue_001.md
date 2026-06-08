---
provider: manual
pr:
round: 1
round_created_at: 2026-06-04T20:59:16Z
status: resolved
file: resources/js/Pages/DailyEntries.vue
line: 197
severity: high
author: claude-code
provider_ref:
---

# Issue 001: `parseFloat` on undefined fields yields `NaN` totals in `dayTotals`

## Review Comment

The `dayTotals` computed (line 196–201) sums `parseFloat(e.gross_amount)`, `parseFloat(e.professional_amount)`, and `parseFloat(e.salon_amount)` without a fallback for `undefined` or `NaN`. If the backend ever returns a record missing one of these fields (e.g., a partial response, a legacy entry, or a regression in the API serializer), `parseFloat(undefined)` returns `NaN`, and `reduce((sum, e) => sum + NaN, 0)` produces `NaN`. The UI then renders "R$ NaN" in the "Faturamento Bruto", "Comissões", and "Parte do Salão" cards (lines 238, 242, 246).

This is a correctness bug with user-visible impact. The same pattern exists in:

- `resources/js/Pages/CashTransactions.vue:139` — `totalAmount` computed: `parseFloat(t.amount)` without fallback
- `resources/js/Pages/CashRegister.vue:108, 116` — `entriesByMethod` and `transactionsByType` computeds: `parseFloat(entry.gross_amount)` and `parseFloat(t.amount)` without fallback
- `resources/js/Pages/Reports.vue:130` — `totalExpenses` computed: `parseFloat(e.amount)` without fallback

Fix: add a `|| 0` fallback so missing values default to 0:

```ts
const dayTotals = computed(() => {
  const gross = entries.value.reduce((sum, e) => sum + (parseFloat(e.gross_amount) || 0), 0);
  const commission = entries.value.reduce((sum, e) => sum + (parseFloat(e.professional_amount) || 0), 0);
  const salon = entries.value.reduce((sum, e) => sum + (parseFloat(e.salon_amount) || 0), 0);
  return { gross, commission, salon };
});
```

The same fix applies to the other three files.

## Triage

- Decision: `VALID` — `parseFloat(undefined)` returns `NaN`, which would propagate to the UI as "R$ NaN" in totals cards if the backend ever returns a record missing these fields. The fix is straightforward and safe.
- Root cause: The `reduce` accumulator starts at `0` but adds `NaN` from any record missing the field, producing `NaN` as the final total.
- Fix applied: Added `|| 0` fallback in all four affected computeds:
  - `resources/js/Pages/DailyEntries.vue:196-201` — `dayTotals` (gross, commission, salon)
  - `resources/js/Pages/CashTransactions.vue:138-140` — `totalAmount`
  - `resources/js/Pages/CashRegister.vue:104-119` — `entriesByMethod` and `transactionsByType`
  - `resources/js/Pages/Reports.vue:129-131` — `totalExpenses`
- Verified: `npm run build` exits 0.
