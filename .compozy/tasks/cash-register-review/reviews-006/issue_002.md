---
provider: manual
pr:
round: 6
round_created_at: 2026-06-15T17:52:06Z
status: resolved
file: resources/js/lib/format.ts
line: 23
severity: low
author: claude-code
provider_ref:
---

# Issue 002: `formatTimeBR` has no default fallback; future callers will hit the null-display defect

## Review Comment

The round-5 issue 002 Triage proposed two fixes for the missing null-time fallback in `formatTimeBR`:

1. **Minimal** (applied): add `|| '--'` at each call site — `formatTimeBR(register.open_time || '--')` in `CashRegisterStatusBanner.vue:18` and `CashRegisterStaleResolutionCard.vue:13`.
2. **More robust** (not applied): add a default fallback to the helper itself in `resources/js/lib/format.ts`:

```ts
export function formatTimeBR(value: string, fallback: string = '--'): string {
  return value ? value.slice(0, 5) : fallback;
}
```

The "more robust" fix was not applied because the Triage noted "Option (a) is the minimal change" and the patch took the minimal path. But the minimal path is fragile: any future caller that forgets the `|| '--'` (the same defect the round-4 and round-5 fixes corrected in 2 separate files) will display an empty string or trigger a `TypeError` on null. The same round-4/5 lesson is now load-bearing in every future call site.

Currently there are 3 call sites (status banner, card, bulk banner), and the bulk banner is the only one that doesn't use the helper — it uses the inline expression `(r.open_time || '--').substring(0, 5)`. If a future contributor migrates the bulk banner to the helper (the round-3 extraction's intent), they'll likely copy the call-site pattern (`formatTimeBR(r.open_time || '--')`) rather than read the helper's source. Without a default fallback in the helper, the new caller will repeat the null-display defect if `r.open_time` is null.

Suggested fix: add a default `fallback` parameter to `formatTimeBR` as shown above, and simplify the 2 existing call sites to `formatTimeBR(register.open_time)` (drop the `|| '--'`). The 3rd call site (bulk banner) can be migrated to `formatTimeBR(r.open_time)` for consistency. This future-proofs the helper against the same class of defect.

This is a low-severity defensive concern, not an active bug. The codebase works correctly today. But the fix is a 2-line change to the helper plus 3-line simplification of the call sites, and it eliminates a recurring defect class.

## Triage

- Decision: `VALID`
- Root cause: The `formatTimeBR` helper at `resources/js/lib/format.ts:23-25` is `value.slice(0, 5)` — if `value` is null it throws a `TypeError`; if it's an empty string it returns empty. The round-4 and round-5 fixes added `|| '--'` at each call site to defend against null, but the helper itself has no default fallback. The round-5 issue 002 Triage proposed a "more robust" fix (add `fallback: string = '--'` parameter to the helper) that was not applied.
- Fix approach: Add a default `fallback` parameter to `formatTimeBR` as suggested in the round-5 Triage. Simplify the 2 call sites (`CashRegisterStatusBanner.vue:18` and `CashRegisterStaleResolutionCard.vue:45`) to drop the `|| '--'` since the helper now handles it. Migrate the bulk banner's inline expression `(r.open_time || '--').substring(0, 5)` at `CashRegisterStaleCleanupBanner.vue:139` to use the helper for consistency.
