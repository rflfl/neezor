---
provider: manual
pr:
round: 3
round_created_at: 2026-06-09T16:29:32Z
status: resolved
file: resources/js/Pages/Admin/Dashboard.vue
line: 150
severity: high
author: claude-code
provider_ref:
---

# Issue 003: `renderCharts()` creates new ApexCharts instances on every call without destroying previous ones

## Review Comment

`Dashboard.vue:150-189` builds chart instances without keeping a reference or destroying previous ones:

```ts
function renderCharts() {
  const ApexCharts = (window as any).ApexCharts;
  if (!ApexCharts) return;
  ...
  const mrrChartEl = document.getElementById('mrr-chart');
  if (mrrChartEl) {
    new ApexCharts(mrrChartEl, { ... }).render();
  }
  const acqChartEl = document.getElementById('acquisition-chart');
  if (acqChartEl) {
    new ApexCharts(acqChartEl, { ... }).render();
  }
}
```

`renderCharts()` is invoked from three places: `onMounted` (line 144-148), `fetchJsonMetrics` after every successful API call (line 130-142, then 135 `await nextTick(); renderCharts();`), and indirectly via Inertia re-renders.

Every call constructs **two new `ApexCharts` instances** and binds them to the same `#mrr-chart` / `#acquisition-chart` DOM nodes. The old chart instances are not destroyed. ApexCharts' `render()` does not call `destroy()` on a previous instance bound to the same element — instead, the new chart's render overlays a fresh SVG inside the same `<div>`, while the old chart's internal listeners, ResizeObserver, and requestAnimationFrame handles stay attached.

Effects:

- **Memory leak**: each render accumulates chart instances. After N fetches, the page holds N donut + N area chart instances.
- **Zombie listeners**: ResizeObserver, intersection observers, and rAF callbacks from old charts still fire and try to re-render into the (now replaced) DOM nodes, which can throw or no-op.
- **Performance degradation**: the dashboard slows down visibly after a few range changes.

The bigger concern is the **dual data source pattern** (Issue 1 in the explore map): Inertia props load first, then `onMounted` and `fetchJsonMetrics` rebuild the charts. The JSON fetch path always re-creates charts even if the data has not changed (e.g., a 304-equivalent re-fetch).

## Suggested fix

Keep module-level (or `ref()`) references to the chart instances and call `.destroy()` before re-creating:

```ts
let mrrChart: any = null;
let acqChart: any = null;

async function renderCharts() {
  const ApexCharts = (window as any).ApexCharts;
  if (!ApexCharts) return;

  if (mrrChart) { mrrChart.destroy(); mrrChart = null; }
  if (acqChart) { acqChart.destroy(); acqChart = null; }

  const mrrChartEl = document.getElementById('mrr-chart');
  if (mrrChartEl) {
    mrrChart = new ApexCharts(mrrChartEl, { ... });
    await mrrChart.render();
  }
  ...
}
```

Also call these destroy hooks from `onBeforeUnmount` so a route change cleans up. And consider whether the JSON fetch is even necessary — the Inertia props already carry the data, and the same payload can be reused to render the charts on the first paint. The JSON fetch only adds value if the user can change the range interactively, which the current UI does not expose.


## Triage

- Decision: `valid`
- Notes: Confirmed. `renderCharts()` (`resources/js/Pages/Admin/Dashboard.vue:150-189`) constructs new `ApexCharts` instances on every call without retaining references to previous instances. The DOM elements `#mrr-chart` and `#acquisition-chart` get re-rendered (new SVG inserted) but the old chart instances' internal listeners (ResizeObserver, intersection observers, requestAnimationFrame) are never torn down.
- The function is called from `onMounted` (line 144-148), from `fetchJsonMetrics` after each successful API call (line 130-142), and indirectly via Inertia re-renders. So a typical session can leak dozens of chart instances.
- Fix approach:
  1. Keep module-level (or `ref()`) references to the chart instances: `let mrrChart: any = null; let acqChart: any = null;`.
  2. At the top of `renderCharts()`, destroy any prior instances and null the references.
  3. Store the new instances after `await new ApexCharts(...).render()` returns.
  4. Register an `onBeforeUnmount` hook that destroys both instances on route change.
- The JSON fetch is in fact unnecessary on the initial paint — Inertia props already carry `mrr` and `acquisition_chart`. But the `range` query parameter is exposed in the API and could be used by an admin to switch ranges; we will keep `fetchJsonMetrics` for the explicit range-change flow but only call `renderCharts()` after a successful fetch, and gate the call to the `chartData` actually changing. For the initial mount we rely on Inertia props. We will not add a UI range selector (out of scope) but will preserve the existing call sites.
