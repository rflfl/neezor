---
provider: manual
pr:
round: 3
round_created_at: 2026-06-12T19:05:11Z
status: resolved
file: resources/js/Pages/DailyEntries.vue
line: 198
severity: medium
author: claude-code
provider_ref:
---

# Issue 010: `changeDate` does not update the URL when in URL-filter mode

## Review Comment

The round-2 fix for issue 008 added a `router.replace` call to `clearUrlFilter` so that clearing the filter also strips the query string from the URL. The same concern applies to `changeDate` in the URL-filter branch, but the fix did not propagate here.

The current `changeDate` function (lines 198-212) mutates `urlFilterStartDate.value` and `urlFilterEndDate.value` in place and then calls `fetchEntries()`. The URL is never updated. Concrete failure modes:

1. **Refresh reverts the user's position.** The owner is on `/lancamentos?payment_method=credit&start_date=2026-06-01&end_date=2026-06-07`. They click `&rarr;` five times — the data advances to the 06-06 → 06-12 window. They hit F5 to share the screen with a colleague. The component re-mounts, `onMounted` reads the (still-stale) URL, and the data snaps back to 06-01 → 06-07. The owner's last five clicks are silently lost.
2. **Sharing the URL is wrong.** The owner copies the URL from the address bar thinking it captures their current view, but it captures the original drill-down range. The recipient sees a different week.
3. **The fix is half-applied.** The round-2 fix added `router.replace({ url: window.location.pathname })` to `clearUrlFilter` (line 219) but did not touch `changeDate`. The two code paths are siblings — both mutate URL-derived state — and should both keep the URL in sync.

**Suggested fix:** in the `if (urlFilterStartDate.value && urlFilterEndDate.value)` branch, after computing the new dates, also call `router.replace` with a rebuilt query string. Something like:

```ts
if (urlFilterStartDate.value && urlFilterEndDate.value) {
  const start = new Date(urlFilterStartDate.value);
  start.setDate(start.getDate() + days);
  urlFilterStartDate.value = localDateStr(start);
  const end = new Date(urlFilterEndDate.value);
  end.setDate(end.getDate() + days);
  urlFilterEndDate.value = localDateStr(end);

  const params = new URLSearchParams(window.location.search);
  params.set('start_date', urlFilterStartDate.value);
  params.set('end_date', urlFilterEndDate.value);
  if (urlFilterPaymentMethod.value) {
    params.set('payment_method', urlFilterPaymentMethod.value);
  }
  router.replace({ url: `${window.location.pathname}?${params.toString()}` });
} else {
  // single-day branch — no URL to update
}
```

A back-end test cannot catch this (it is a URL-state-sync concern). Add a manual smoke check to the QA checklist: navigate to a drill-down, click `&rarr;` 3 times, refresh, and confirm the new range is preserved.

## Triage

- Decision: `VALID`
- Notes: The `changeDate` function updated `urlFilterStartDate` / `urlFilterEndDate` in-memory but never called `router.replace` to sync the URL query string. Refreshing the page would revert to original URL dates. Added `router.replace` inside the URL-filter branch that rebuilds the query string with updated dates and preserves `payment_method`. Pattern matches the existing `clearUrlFilter` fix from round 2.
