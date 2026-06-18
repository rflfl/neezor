---
provider: manual
pr:
round: 4
round_created_at: 2026-06-09T18:20:32Z
status: resolved
file: resources/js/Pages/Admin/Dashboard.vue
line: 125
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: `Dashboard.vue` JSON-refresh path is dead code

## Review Comment

`Dashboard.vue` defines a "JSON refresh" data path that is never invoked. Lines 125-159
introduce three refs and a function:

```ts
const api = useApi();
const jsonData = ref<DashboardData | null>(null);
const loading = ref(false);
const jsonError = ref<string | null>(null);

async function fetchJsonMetrics(range: string = '30d') {
  loading.value = true;
  jsonError.value = null;
  try {
    jsonData.value = await api.get(`/api/admin/metrics?range=${range}`);
    await nextTick();
    renderCharts();
  } catch (e: any) {
    jsonError.value = e?.response?.data?.message || 'Failed to load metrics';
  } finally {
    loading.value = false;
  }
}
```

But:

- `fetchJsonMetrics` is never called from `onMounted`, never wired to a watcher, and
  never invoked by a user action. The string `fetchJsonMetrics` appears only at the
  function definition (line 147).
- As a consequence, `jsonData` is always `null`, `loading` is always `false`, and
  `jsonError` is always `null` at runtime. The two template branches (the loading
  spinner and the error banner) render only if a future caller invokes
  `fetchJsonMetrics`.
- The chart rendering falls through to the Inertia props every time (line 175-178).
- The `loading` and `jsonError` template branches are dead at runtime.

The code is harmless (no runtime bug) but it is misleading: a future maintainer reading
this file will believe there is a "second data path" with its own loading/error
semantics, when in fact the dashboard reads Inertia props only.

There is also a minor conceptual bug: the dead `fetchJsonMetrics` would call
`renderCharts()` after `nextTick()`, but `renderCharts()` is also called by
`onMounted()`. The current code already destroys and re-creates the chart instances via
the Round 3 fix — so even if `fetchJsonMetrics` were wired up, the second call would
re-destroy and re-create the charts on top of an unmounted node.

## Suggested fix

Either:

1. **Delete the dead path.** Remove the `api`, `jsonData`, `loading`, `jsonError`, and
   `fetchJsonMetrics` declarations (lines 125-159), the template branches for `loading`
   (lines 202-204) and `jsonError` (lines 206-208), and the `jsonData` lookup in
   `renderCharts()` (line 175). This is the simplest option if the JSON refresh was
   abandoned.
2. **Wire the path up** if the JSON refresh is still desired. Add a range selector to
   the dashboard, call `fetchJsonMetrics(range)` from the selector change handler (and
   on `onMounted` if the intent is to override the Inertia props), and ensure
   `renderCharts()` does not destroy and re-create on every keystroke (e.g., debounce or
   update the chart via `chart.updateSeries()` instead of full re-render).

Option 1 is recommended — the Inertia props already carry the same payload and the API
duplicate adds no value.


## Triage

- Decision: `valid`
- Notes: Confirmed by reading `Dashboard.vue`. `fetchJsonMetrics` (line 147) is defined but is never called from `onMounted`, a watcher, or a user event. The `api` import (line 125), `jsonData` ref, `loading` ref, and `jsonError` ref are all dead. The two template branches `<div v-if="loading">` and `<div v-if="jsonError">` (lines 230-236) are dead at runtime. The `jsonData` lookup in `renderCharts()` (line 175) always falls through to the Inertia props. Also `useApi` import (line 6) is now unused.
- Fix approach: Followed the review's option 1 (delete the dead path). Removed:
  - `useApi` import.
  - The `api`, `jsonData`, `loading`, `jsonError` refs.
  - The `fetchJsonMetrics` function.
  - The `<div v-if="loading">` and `<div v-if="jsonError">` template branches.
  - The `!loading` qualifier on the `v-else` fallback.
  - The `jsonData.value ||` short-circuit in `renderCharts()` — the data source is now always the Inertia props.
- Tests: This is a UI cleanup; no automated test was added. The change was confirmed with `grep` for `fetchJsonMetrics|jsonData|jsonError|loading|useApi` — all removed.
