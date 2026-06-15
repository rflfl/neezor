---
provider: manual
pr:
round: 2
round_created_at: 2026-06-12T18:14:27Z
status: resolved
file: resources/js/Pages/DailyEntries.vue
line: 322
severity: medium
author: claude-code
provider_ref:
---

# Issue 007: Page header shows the wrong date when a drill-down filter is active

## Review Comment

The round-1 fix (issue 005) added a `changeDate` function that slides the URL date range forward/backward and a `clearUrlFilter` button, but the visible day header at `DailyEntries.vue:322-323` still binds to `selectedDate`, which is not updated when the URL filter is active:

```vue
<!-- Date Navigation -->
<div class="bg-white dark:bg-zinc-900 rounded-2xl p-4 border border-border/50">
  <div class="flex items-center justify-between">
    <button @click="changeDate(-1)" ...>&larr;</button>
    <div class="text-center">
      <h3 ...>{{ formatDate(selectedDate) }}</h3>
    </div>
    <button @click="changeDate(1)" ...>&rarr;</button>
  </div>
</div>
```

Concrete user flow that exposes the gap:

1. Owner is on `/relatorios`, picks "this week" 2026-06-01 → 2026-06-07.
2. Clicks "Cartão de Crédito" → lands on `/lancamentos?payment_method=credit&start_date=2026-06-01&end_date=2026-06-07`.
3. The page header shows "Friday, June 12" (today — the value of `selectedDate`, which was initialised to today and never changed). The "Filtro ativo" banner below the header shows `Cartão de Crédito (01/06/2026 → 07/06/2026)`. **The two date displays disagree by 5 days.**
4. The day totals (`dayTotals.gross` / `commission` / `salon`) are computed from the API response, which is the URL range — so they show 7 days of totals, not "today's" totals.
5. Owner clicks `&rarr;` (next) — `changeDate(1)` slides the range to 2026-06-02 → 2026-06-08. The header still says "Friday, June 12". Nothing on the page visibly changes (the Filtro banner updates, the entries list updates, the day totals update — but the prominent header doesn't move).
6. The owner concludes the button is broken.

**Suggested fix:** when `urlFilterStartDate.value && urlFilterEndDate.value`, hide the single-day header and show the range instead. Something like:

```vue
<div class="text-center">
  <h3 v-if="!urlFilterStartDate" ...>{{ formatDate(selectedDate) }}</h3>
  <h3 v-else ...>
    {{ formatDateBR(urlFilterStartDate) }} → {{ formatDateBR(urlFilterEndDate) }}
  </h3>
</div>
```

And label the `&larr;` / `&rarr;` buttons as "período anterior / próximo período" (or "deslocar") when the filter is active, so the user understands the sliding-window semantic.

A back-end test cannot catch this (it is a UI concern). A manual smoke test in the QA checklist covers it.

## Triage

- Decision: `valid`
- Notes: The date navigation header at DailyEntries.vue:328-331 was hardcoded to `selectedDate` (today). When URL filter params are present, the header now shows the range `start_date → end_date` using `formatDateBR`. Arrow buttons have dynamic `title` attributes ("Período anterior"/"Próximo período" vs "Dia anterior"/"Próximo dia"). Empty state message also reflects the filter range when active. This is a pure UI concern — no backend test exists. The project has no front-end test infrastructure for Vue components; verified by code review.
