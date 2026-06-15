---
provider: manual
pr:
round: 4
round_created_at: 2026-06-15T01:54:25Z
status: resolved
file: resources/js/Pages/Reports.vue
line: 506
severity: medium
author: claude-code
provider_ref:
---

# Issue 015: Drill-down table rows are not keyboard-accessible

## Review Comment

The drill-down is the must-have primary user flow (PRD user story #3 at `_prd.md:25`, ADR-001 at `adrs/adr-001.md:24`: *"Clicking a table row drills into the existing daily-entries listing pre-filtered by that method"*). The current rows are rendered as plain `<tr @click="goToMethodEntries(m.method)">` with `cursor-pointer` and a hover background:

```vue
<tr
  v-for="(m, idx) in report.payment_methods"
  :key="m.method"
  @click="goToMethodEntries(m.method)"
  class="border-b border-border/50 hover:bg-white dark:hover:bg-zinc-800 cursor-pointer transition-colors"
>
```

There is no `tabindex`, no `role="button"`, no `@keydown.enter` or `@keydown.space` handler, and no `aria-label` describing the destination. Mouse users see a hover state and a pointer; keyboard-only users (and screen-reader users tabbing through the page) cannot reach the drill-down — the new feature is silently broken for them. This is a real accessibility gap on a feature that is being shipped as the central interaction of the new tab.

**Suggested fix:** add the keyboard affordances to the row. Either convert the cell content to a real interactive element (preferred) or annotate the `<tr>` with the button semantics:

```vue
<tr
  v-for="m in report.payment_methods"
  :key="m.method"
  tabindex="0"
  role="button"
  :aria-label="`Ver lançamentos pagos em ${m.label} entre ${startDate} e ${endDate}`"
  @click="goToMethodEntries(m.method)"
  @keydown.enter.prevent="goToMethodEntries(m.method)"
  @keydown.space.prevent="goToMethodEntries(m.method)"
  class="border-b border-border/50 hover:bg-white dark:hover:bg-zinc-800 focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:bg-white dark:focus-visible:bg-zinc-800 cursor-pointer transition-colors"
>
```

The `focus-visible` ring is important: the page is dark-mode-friendly and the default focus outline is too subtle. Pick the project's teal token for the ring to match the rest of the page (`focus-visible:ring-teal-600`).

A complementary fix: move the click target to a real `<button>` inside the cell (Tailwind `class="contents"` keeps the layout intact while making the keyboard semantics automatic). That is more idiomatic than `tabindex` on a `<tr>`.

## Triage

- Decision: `VALID`
- Root cause: `<tr>` at Reports.vue:506-516 is interactive via `@click` but lacks `tabindex`, `role`, keyboard event handlers, `aria-label`, and focus ring — breaking keyboard accessibility for the primary drill-down interaction.
- Fix applied: Added `tabindex="0"`, `role="button"`, `aria-label` with method label and date range, `@keydown.enter.prevent` and `@keydown.space.prevent` handlers, and `focus-visible:ring-2 focus-visible:ring-teal-600` for visible focus indication matching the project's teal token.
