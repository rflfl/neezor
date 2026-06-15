---
provider: manual
pr:
round: 1
round_created_at: 2026-06-12T17:21:11Z
status: resolved
file: resources/js/Pages/DailyEntries.vue
line: 26
severity: medium
author: claude-code
provider_ref:
---

# Issue 005: Drill-down has no UI indicator for the active `payment_method` filter

## Review Comment

When the user clicks a payment method in `Reports.vue`, the router navigates to `/lancamentos?payment_method=credit&start_date=...&end_date=...`. The `DailyEntries.vue` page silently reads the params on mount and applies the filter. The user has no visible cue that a payment-method filter is active, and the date navigation buttons (`changeDate` on lines 198-206) clear the filter on first use without warning.

Concrete user flow that exposes the gap:
1. Owner opens the Pagamentos tab in the Reports, sees "Cartão de Crédito — 16% — R$ 240".
2. Clicks the row → lands on `/lancamentos?payment_method=credit&...` showing only credit entries.
3. Owner expects to see today's entries (the `selectedDate` is today), and indeed the listing shows today's credit entries. Looks fine.
4. Owner clicks the "next day" button (`changeDate(1)`) to see tomorrow's entries.
5. **The filter is silently dropped** (lines 199-201 explicitly null out `urlFilterPaymentMethod` / `urlFilterStartDate` / `urlFilterEndDate`), and the listing switches to "all payment methods for tomorrow" — which is not what the user wanted.

The page also exposes the day totals (`dayTotals.gross`) which now include non-credit entries, so the totals can shift between credit-only and all-methods without an explanation.

**Suggested fix:** show a banner / chip when a URL-driven filter is active, e.g.:

```vue
<div v-if="urlFilterPaymentMethod" class="bg-teal-50 ... rounded-xl p-3 flex items-center gap-2">
  <span>Filtro: <strong>{{ paymentMethodLabels[urlFilterPaymentMethod] }}</strong> ({{ urlFilterStartDate }} → {{ urlFilterEndDate }})</span>
  <button @click="clearUrlFilter" class="ml-auto text-sm underline">Limpar</button>
</div>
```

And in `changeDate`, do not silently clear the filter — instead either (a) show a confirmation, (b) navigate back to the unfiltered listing, or (c) keep the filter active for the new date (date range still applies). Option (c) is the most natural: "next day" should keep the payment-method filter and only advance the date, just like a normal paginated listing.

A corresponding test in `DailyEntryApiTest` would not catch this (it is a UI-level concern), but a manual smoke test in the QA checklist would.

## Triage

- Decision: `VALID` but **already fixed in HEAD**
- Notes: The issue correctly identifies a real UX gap. However, the required fixes (`changeDate` preserves filter + `clearUrlFilter` function + filter banner UI) are already present in `DailyEntries.vue` at HEAD, committed in a prior review session (see commit `c1e952bb`). The working tree hash matches HEAD — no changes needed.

## Resolution

- Status: **Already resolved in prior commit.** No code changes required.
- The `changeDate()` function already shifts URL date range (`urlFilterStartDate`/`urlFilterEndDate`) by `days` instead of clearing filters.
- The `clearUrlFilter()` function already exists.
- The filter banner UI with "Filtro ativo" and "Limpar" button is already rendered in the template.
- `php artisan test` — 695/695 passed, 6 skipped (MySQL-specific)
