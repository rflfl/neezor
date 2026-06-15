---
provider: manual
pr:
round: 5
round_created_at: 2026-06-15T02:23:39Z
status: resolved
file: resources/js/Pages/Reports.vue
line: 553
severity: medium
author: claude-code
provider_ref:
---

# Issue 019: Donut chart announces its accessible label twice

## Review Comment

`Reports.vue:553-554` renders the chart with both a `role="img"` + `aria-label` *and* a sibling `<span class="sr-only">` carrying the same text:

```vue
<div id="payments-donut" role="img" :aria-label="paymentsAriaLabel"></div>
<span class="sr-only">{{ paymentsAriaLabel }}</span>
```

A `role="img"` element with an `aria-label` is announced by AT as "image: {label}". The sibling `<span class="sr-only">` is visually hidden but **not** hidden from AT — screen readers (NVDA, JAWS, VoiceOver) read it as a second, separate text node right after the first. The user hears the same breakdown twice in quick succession.

This was introduced in round 4 by the fix to issue 014. The double-announcement was not caught at review because no front-end a11y test exists (`package.json` has no test script, no `vitest.config.*` per `_techspec.md:198`).

**Suggested fix:** keep exactly one of the two mechanisms. The canonical pattern for a chart-as-image is the `role="img"` + `aria-label` pair — drop the redundant span:

```vue
<div
  id="payments-donut"
  role="img"
  :aria-label="paymentsAriaLabel"
></div>
```

If the team prefers a fallback for AT that does not honour `role="img"` (older AT, some mobile readers), the alternative is to remove the `role="img"` and `aria-label` and rely on the `<span class="sr-only">` as the accessible name — but never both.

Either way the chart's tooltip is still discoverable for sighted users via `Reports.vue:83-90` (`tooltip.y.formatter`).

A small smoke test (or a note in the QA checklist) that opens the page in NVDA / VoiceOver and confirms the breakdown is announced once is the only way to catch this category of bug in the absence of a unit-test infrastructure for Vue components.

## Triage

- Decision: `VALID`
- Notes: The reported double-announcement bug is confirmed. The `<span class="sr-only">` on line 554 duplicates the `aria-label` already present on the `role="img"` div (line 553), causing screen readers to announce the breakdown twice. The canonical fix is to keep `role="img"` + `aria-label` (which AT announces as "image: {label}") and drop the redundant span. Implemented by removing line 554.
