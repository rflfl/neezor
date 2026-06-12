---
provider: manual
pr:
round: 1
round_created_at: 2026-06-12T17:21:11Z
status: resolved
file: resources/js/Pages/Reports.vue
line: 41
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: Pagamentos donut is missing the `window.resize` listener

## Review Comment

ADR-004 explicitly mandates a `resize` listener for the donut chart: *"A `resize` listener is attached to keep the chart responsive on window resize."* The implementation in `Reports.vue:41-89` does not attach one:

```ts
watch([activeTab, () => report.value?.payment_methods], async ([tab, methods]) => {
  if (paymentsChart.value) {
    paymentsChart.value.destroy();
    paymentsChart.value = null;
  }
  if (tab === 'pagamentos' && methods && methods.length > 0) {
    await nextTick();
    const el = document.getElementById('payments-donut');
    if (!el) return;
    const ApexCharts = (window as any).ApexCharts;
    if (!ApexCharts) return;
    paymentsChart.value = new ApexCharts(el, { ... });
    paymentsChart.value.render();
  }
});

onBeforeUnmount(() => {
  if (paymentsChart.value) {
    paymentsChart.value.destroy();
    paymentsChart.value = null;
  }
});
```

ApexCharts installs a default internal resize handler that uses `window.resize` (debounced) and re-fits the chart, so the donut does resize in practice. The deviation is therefore not user-visible, but ADR-004 calls for an explicit handler, and the companion `onBeforeUnmount` removes only `chart.destroy()` — there is nothing to remove because nothing was added.

**Suggested fix:** add a `window.addEventListener('resize', onResize)` next to the chart creation, and remove it in the `if (paymentsChart.value)` cleanup branch and in `onBeforeUnmount`. The handler can be a no-op (ApexCharts already resizes itself) but its presence documents the contract and lets future tweaks (e.g., re-rendering with a different `height`) reuse the hook.

```ts
const onResize = () => { paymentsChart.value?.render(); /* or no-op */ };
// inside the watch after render():
window.addEventListener('resize', onResize);
// inside the cleanup:
window.removeEventListener('resize', onResize);
```

Also: the `paymentsChart` ref is `shallowRef<any>(null)` and assigned a `new ApexCharts(...)` instance, which works but bypasses Vue's reactivity for the object. Fine here because the chart lifecycle is imperative, but worth noting in a comment.

## Triage

- Decision: `VALID`
- Notes: ADR-004 mandates explicit resize listener. ApexCharts has built-in resize, so no visible bug, but the ADR contract requires the listener. Fix: add `window.addEventListener('resize', onResize)` after chart render, remove in cleanup and onBeforeUnmount.
