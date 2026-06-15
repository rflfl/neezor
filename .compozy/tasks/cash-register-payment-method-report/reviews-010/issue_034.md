---
provider: manual
pr:
round: 10
round_created_at: 2026-06-15T03:33:57Z
status: resolved
file: resources/js/Pages/Reports.vue
line: 105
severity: low
author: claude-code
provider_ref:
---

# Issue 034: `goToMethodEntries` builds the drill-down URL with raw string interpolation, not URL encoding

## Review Comment

`goToMethodEntries` in `resources/js/Pages/Reports.vue:105-107` builds the drill-down URL by interpolating `method`, `startDate.value`, and `endDate.value` directly into a template string:

```ts
function goToMethodEntries(method: string) {
  router.visit(`/lancamentos?payment_method=${method}&start_date=${startDate.value}&end_date=${endDate.value}`);
}
```

The current callers all pass values that are safe in a URL today:

- `method` comes from `m.method` on `report.payment_methods` (line 529), which is a server-validated value drawn from `App\Support\PaymentMethod::ALL` (`'cash' | 'pix' | 'credit' | 'debit' | 'mixed'`) — all URL-safe.
- `startDate.value` and `endDate.value` come from `localDateStr(new Date())` (lines 112-113) and from the `<input type="date">` binding (lines 255, 259) — both produce `YYYY-MM-DD` strings with no special characters.

So this is a **defense-in-depth** issue, not a current bug. But the pattern is fragile in two ways:

1. **A future caller could pass a value with a reserved character.** The TypeScript signature is `method: string`, so the type system permits any string. If a future page wires the drill-down to a URL query param (e.g. `/reports?method=…` reflected in the row click), an unencoded `&` or `?` in the value would silently truncate the query string and the user would land on the wrong filtered listing. The same applies to `start_date` and `end_date` if a future feature allows custom date pickers that produce non-ISO strings (locale formats, relative dates, etc.).
2. **The pattern is inconsistent with the rest of the file.** `fetchExpenses` (line 131-144) and the `fetchReport` URL construction (line 122) use the same ad-hoc interpolation. The codebase's "safe URL building" pattern is to use `URLSearchParams` (e.g. `fetchExpenses` at line 133-138 already builds one for the expense call). `goToMethodEntries` should follow the same convention.

The fix is mechanical and matches the existing pattern in the same file:

```ts
function goToMethodEntries(method: string) {
  const params = new URLSearchParams({
    payment_method: method,
    start_date: startDate.value,
    end_date: endDate.value,
  });
  router.visit(`/lancamentos?${params.toString()}`);
}
```

`URLSearchParams` percent-encodes each value, so a hypothetical `method = 'cash&date=2026-01-01'` would arrive at the server as `payment_method=cash%26date%3D2026-01-01` and the downstream `DailyServiceEntryController::index()` would correctly filter by the literal string `'cash&date=2026-01-01'` (which fails the `PaymentMethod::isValid` check and falls through to the unfiltered listing — same as today, but with a clear contract).

The same fix could be applied to `fetchReport` (line 119-129) and `fetchExpenses` (line 131-144) for consistency, but those endpoints are also currently safe for the same reasons. Filing the issue against `goToMethodEntries` because it is the most user-facing call (it triggers an SPA navigation) and the only one of the three where a future contributor is most likely to feed user-controlled input.

A manual smoke test (or note in the QA checklist) that the drill-down still navigates to `/lancamentos?payment_method=cash&start_date=2026-06-01&end_date=2026-06-30` after the fix is the only way to verify the behavior in the absence of a front-end test infrastructure for Vue components (`package.json` has no `test` script, no `vitest.config.*` per `_techspec.md:198`).

## Triage

- Decision: `VALID`
- Notes: Defense-in-depth fix. `goToMethodEntries` was using raw string interpolation; replaced with `URLSearchParams` matching the existing pattern in `fetchExpenses` in the same file. All callers currently pass URL-safe values, but this eliminates the fragility for future code changes.
