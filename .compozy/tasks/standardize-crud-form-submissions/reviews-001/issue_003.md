---
provider: manual
pr:
round: 1
round_created_at: 2026-06-04T20:59:16Z
status: resolved
file: resources/js/Pages/Reports.vue
line: 12
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: Single `loading` ref shared between report fetch and expense save

## Review Comment

`Reports.vue` declares a single `loading` ref at line 12 and uses it for two unrelated operations: `fetchReport()` (line 41–51) and `saveExpense()` (line 88–108). Both functions set `loading.value = true` at the start and `loading.value = false` in `finally`.

This causes the following problems:

1. **UI feedback ambiguity**: The loading spinner (line 187–189) renders when `loading` is true. If a user opens the expense modal, types a value, then changes the date filter (triggering `fetchReport()`) while the modal is still open, the page-level spinner renders during what is effectively a report fetch — but the modal is also visible. The user sees a confusing combination of a loading spinner and an open modal.
2. **Race conditions**: If the user changes the date filter and the modal save fires nearly simultaneously, both calls toggle the same ref, and `loading` can resolve to `false` between them, hiding the spinner prematurely.
3. **Per-ADR-002 guidance**: The TechSpec's "Core Interfaces" section and [ADR-002](../adrs/adr-002.md) § "Implementation Notes" step 7 explicitly call out that each mutation should have its own `loading` state because `useApi.loading` is a single flag per composable instance. The same principle applies to per-page loading refs.

Fix: split into two refs:

```ts
const reportLoading = ref(false);
const expenseLoading = ref(false);

async function fetchReport() {
  reportLoading.value = true;
  try { /* ... */ } finally { reportLoading.value = false; }
}

async function saveExpense() {
  expenseLoading.value = true;
  try { /* ... */ } finally { expenseLoading.value = false; }
}
```

Then bind `:disabled="expenseLoading"` on the expense submit button and use `v-if="reportLoading"` for the page spinner. This pattern is already established in all the other 10 refactored pages (where a single `loading` ref is sufficient because each page has only one mutation at a time).

## Triage

- Decision: `VALID` — A single `loading` ref was shared between the report fetch (page-level spinner) and the expense save/delete (modal-level submit button), causing UI ambiguity and race conditions.
- Root cause: When the refactor introduced the `loading` ref to `Reports.vue`, it was not split into per-operation refs as called out in ADR-002.
- Fix applied: Split into two refs in `resources/js/Pages/Reports.vue`:
  - `reportLoading` — bound to the page-level spinner (line 187) and the `fetchReport` function
  - `expenseLoading` — bound to the expense submit button `:disabled` (line 397) and the `saveExpense` / `deleteExpense` functions
- Verified: `npm run build` exits 0.
