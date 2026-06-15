---
provider: manual
pr:
round: 2
round_created_at: 2026-06-12T18:14:27Z
status: resolved
file: resources/js/Pages/DailyEntries.vue
line: 214
severity: medium
author: claude-code
provider_ref:
---

# Issue 008: "Limpar" filter button does not update the URL

## Review Comment

The round-1 fix (issue 005) added a "Limpar" button on the active-filter banner:

```vue
<button @click="clearUrlFilter" class="...">Limpar</button>
```

`clearUrlFilter` only resets the local refs:

```ts
function clearUrlFilter() {
  urlFilterPaymentMethod.value = null;
  urlFilterStartDate.value = null;
  urlFilterEndDate.value = null;
  fetchEntries();
}
```

The browser URL is **not** updated. Three concrete failure modes follow:

1. **Refresh re-applies the filter the user just cleared.** The user clicks "Limpar", the banner disappears, the listing shows all entries. The user then hits F5 — `onMounted` reads the (still-present) query params and the filter is silently restored.
2. **Sharing the URL sends a stale filter to the recipient.** The user copies `/lancamentos?payment_method=credit&start_date=2026-06-01&end_date=2026-06-07` from the address bar after clearing, expecting the recipient to see all entries. The recipient sees only credit entries. The URL is a contract that the page no longer honours.
3. **Browser back/forward becomes inconsistent.** After clearing, the user clicks the browser's back button. The URL is restored (with the filter), the component is re-mounted, the filter banner re-appears. Then the user clicks forward again. The URL goes back to "no filter" but the local state still has the filter (because the back/forward triggered a remount that re-reads the URL — actually this works, but the asymmetry of the back/forward vs Limpar paths is confusing).

**Suggested fix:** push the URL update through Inertia. The `clearUrlFilter` function should also call `router.replace` with the same path and no query (or with only the path):

```ts
import { router } from '@inertiajs/vue3';

function clearUrlFilter() {
  urlFilterPaymentMethod.value = null;
  urlFilterStartDate.value = null;
  urlFilterEndDate.value = null;
  fetchEntries();
  router.replace({ url: window.location.pathname });  // strip the query
}
```

`router.replace` (not `router.visit`) is the right call: it does not push a new history entry, it just rewrites the current one. The back button still works as expected.

A complementary fix for the back/forward case would be to also call `router.replace` when the filter is set (e.g., from a future "edit filter" flow), but the current code only sets the filter via the URL on mount, so this is not strictly required today.

A back-end test cannot catch this. A manual smoke check in the QA checklist (refresh after Limpar, then inspect the listing) would.

## Triage

- Decision: `VALID`
- The `clearUrlFilter` function resets local refs (`urlFilterPaymentMethod`, `urlFilterStartDate`, `urlFilterEndDate`) and calls `fetchEntries()`, but never updates the browser URL. This causes three concrete failure modes: (1) refresh silently re-applies the filter from the still-present query params, (2) sharing the URL sends a stale filter, (3) browser back/forward becomes inconsistent with page state. The fix adds `router.replace({ url: window.location.pathname })` after state reset and `fetchEntries()`, so the URL query string is stripped whenever the user clicks "Limpar". `router.replace` is preferred over `router.visit` because it rewrites the current history entry instead of pushing a new one.

## Implementation

1. Added `router` to the import from `@inertiajs/vue3` (line 4, alongside existing `usePage`)
2. Added `router.replace({ url: window.location.pathname })` at the end of `clearUrlFilter()` (line 220 in DailyEntries.vue)

This is a frontend-only fix; no backend test can meaningfully verify it. Manual QA: open /lancamentos with filter params, click "Limpar", verify URL clears, verify F5 does not re-apply the filter.
