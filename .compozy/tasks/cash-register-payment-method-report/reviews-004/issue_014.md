---
provider: manual
pr:
round: 4
round_created_at: 2026-06-15T01:54:25Z
status: resolved
file: resources/js/Pages/Reports.vue
line: 531
severity: medium
author: claude-code
provider_ref:
---

# Issue 014: Donut chart has no accessible label or description

## Review Comment

The donut chart is rendered into a bare `<div id="payments-donut"></div>` (line 531) with no `role`, no `aria-label`, and no visually-hidden description. Screen readers announce it as an empty element; the table next to it is screen-reader-friendly but the chart, which is the visual headline of the new "Pagamentos" tab, is completely opaque to assistive tech.

The PRD at `_prd.md:77` explicitly requires an accessible description: *"The donut has an accessible label / description that mirrors the table contents."* The acceptance is missing.

The fix is small — a single computed description bound to `aria-label`, and a visually-hidden `<table>`-equivalent for users who skip between landmarks.

**Suggested fix:**

```vue
<div
  id="payments-donut"
  role="img"
  :aria-label="paymentsAriaLabel"
></div>
<span class="sr-only">{{ paymentsAriaLabel }}</span>
```

```ts
const paymentsAriaLabel = computed(() => {
  const methods = report.value?.payment_methods ?? [];
  if (!methods.length || methods.every((m: any) => m.count === 0)) {
    return 'Distribuição de formas de pagamento: sem dados no período.';
  }
  return 'Distribuição de formas de pagamento: ' + methods
    .filter((m: any) => m.count > 0)
    .map((m: any) => `${m.label} ${m.percentage}% (R$ ${m.total.toLocaleString('pt-BR', { minimumFractionDigits: 2 })})`)
    .join('; ');
});
```

The companion table can keep its existing semantics — it is already a real `<table>` and screen readers can navigate it. The donut gets the missing label and the two presentations are now parity.

## Triage

- Decision: `VALID`
- Notes: Donut chart `<div id="payments-donut">` had no `role`, `aria-label`, or visually-hidden description. Added `paymentsAriaLabel` computed (mirrors table — method, percentage, formatted total), bound `role="img"` + `:aria-label` to the div, and added a `<span class="sr-only">` for parity. Verified: build passes, check:imports passes. Pre-existing test failures in CashRegisterStatus are unrelated.
