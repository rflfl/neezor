---
provider: manual
pr:
round: 1
round_created_at: 2026-06-11T02:43:57Z
status: resolved
file: resources/js/Pages/DailyEntries.vue
line: 378
severity: medium
author: claude-code
provider_ref:
---

# Issue 002: Empty-state date uses long localized format instead of DD/MM/AAAA per PRD spec

## Review Comment

The PRD (`_prd.md` Feature 2 — "Informative empty state") explicitly requires the empty state to show the date in `DD/MM/AAAA` format:

> "shows an icon, the date the user is looking at in `DD/MM/AAAA` format, and a short message: 'Você ainda não registrou nenhum atendimento em `DD/MM/AAAA`.'"

The implementation reuses the existing `formatDate(selectedDate)` helper (line 192), which returns the long Portuguese form via `toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' })` — producing strings like "quarta-feira, 10 de junho". That is appropriate for the date-navigation header (line 289, pre-existing) but does not satisfy the PRD for the empty-state message.

**Fix:** add a small `formatDateBR` helper that returns `DD/MM/AAAA` and use it in the empty-state block:

```ts
function formatDateBR(dateStr: string): string {
  const [y, m, d] = dateStr.split('-');
  return `${d}/${m}/${y}`;
}
```

```vue
<p>Você ainda não registrou nenhum atendimento em {{ formatDateBR(selectedDate) }}.</p>
```

The existing `formatDate` stays in place for the date-navigation header.

## Triage

- Decision: `VALID`
- Root cause: Empty-state reused `formatDate()` which outputs long Portuguese format (e.g. "quarta-feira, 10 de junho"), but PRD requires `DD/MM/AAAA`.
- Fix: Added `formatDateBR()` helper (splits `YYYY-MM-DD` and returns `DD/MM/AAAA`). Used it in the empty-state `<p>` at line 378. The existing `formatDate()` for the date-navigation header is unchanged.
- Verification: `composer run test` — 559 passed, 4 skipped, 14 pre-existing failures (all in cash register state tests, unrelated to this change). No regressions introduced.
