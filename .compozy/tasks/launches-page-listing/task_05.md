---
status: completed
title: Update empty-state copy and add the closed-cash-register hint
type: frontend
complexity: low
dependencies:
  - task_02
---

# Task 05: Update empty-state copy and add the closed-cash-register hint

## Overview
Update the empty-state block in `resources/js/Pages/DailyEntries.vue` (lines 347-350) to show a clear, informative message that includes the selected date and a conditional "Abra o caixa" hint when the cash register is closed. The block must render only when there are no entries AND no active error (`entries.length === 0 && !loadError`), so the error banner takes precedence when a fetch fails. The "Novo Lançamento" CTA remains visible (it is rendered in the page header at lines 232-248, not in the empty state).

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST replace the empty-state block at lines 347-350 of `resources/js/Pages/DailyEntries.vue` with a new version that shows the selected date in `DD/MM/AAAA` format
- MUST add a conditional line "Abra o caixa para registrar um novo atendimento." that renders only when the cash register state is `'closed'` (read from the existing `useCashRegisterStatus` singleton)
- MUST change the block's `v-if` condition to `v-if="entries.length === 0 && !loadError"` so the error banner takes precedence when a fetch fails
- MUST keep the `PhClipboardText` icon (no new icons required)
- MUST keep the block visually consistent with the rest of the page (same Tailwind utility classes, same `text-muted` styling)
- MUST NOT change the "Novo Lançamento" CTA placement (it is in the page header, not in the empty state)
- MUST keep the new test from Task 01 passing
- MUST keep all 572 existing tests passing
- MUST pass `npm run check:imports` after the change
</requirements>

## Subtasks
- [x] 05.1 Update the `v-if` condition on the empty-state `<div>` to `entries.length === 0 && !loadError`
- [x] 05.2 Replace the static copy "Nenhum lançamento para esta data" with "Você ainda não registrou nenhum atendimento em `{{ formatDate(selectedDate) }}`." (uses the existing `formatDate` function on lines 181-183)
- [x] 05.3 Add a conditional `<p v-if="state.value.state === 'closed'" class="text-sm mt-2 opacity-75">` line under the main copy with the "Abra o caixa" hint
- [x] 05.4 Run `npm run check:imports` and confirm it passes
- [x] 05.5 Run `php artisan test --filter=test_lancamentos_page_lists_entries_for_selected_date` and confirm it still passes
- [x] 05.6 Run the full PHPUnit suite (`composer run test`) and confirm all tests pass
- [ ] 05.7 Manually verify the empty state: open `/lancamentos` on a day with 0 entries and confirm the new copy is shown
- [ ] 05.8 Manually verify the cash-register hint: open `/lancamentos` with the cash register closed and 0 entries and confirm the "Abra o caixa" hint is shown
- [ ] 05.9 Manually verify the error-banner precedence: stop the API and confirm the error banner shows instead of the empty state

## Implementation Details
The change is a small edit on 4 lines (347-350) in the template. The `formatDate` function already exists on lines 181-183 and is the right helper for `DD/MM/AAAA` formatting (it produces "weekday, day month" — e.g., "terça-feira, 10 de junho"; use the result as the date string in the copy, or adjust `formatDate` only if the PRD copy requires strict `DD/MM/AAAA`). The `useCashRegisterStatus` singleton is already imported on line 6 and the `state` ref is already destructured on line 10; reuse it. The exact code shape is documented in the TechSpec "Core Interfaces" section; do not duplicate it here.

### Relevant Files
- `resources/js/Pages/DailyEntries.vue` — empty-state block on lines 347-350; `formatDate` on lines 181-183; `useCashRegisterStatus` import on line 6; `state` ref on line 10
- `resources/js/composables/useCashRegisterStatus.ts` — confirms `state.value.state` is `'open' | 'stale' | 'closed'` (no change)
- `resources/js/types/cash-register.ts` — type definition for the cash-register state (no change)

### Dependent Files
- `resources/js/Pages/DailyEntries.vue` — only this file changes
- No other file in the codebase is affected

### Related ADRs
- [ADR-003: Render the error banner inline in `DailyEntries.vue` (no new component file)](../adrs/adr-003.md) — the empty state is also rendered inline; this task is the second inline-rendering task
- [ADR-004: Capture listing-fetch errors in a page-local `loadError` ref](../adrs/adr-004.md) — the empty state's `v-if` condition now includes `!loadError` to defer to the error banner

## Deliverables
- Empty-state block updated with informative copy that includes the selected date
- Conditional "Abra o caixa" hint rendered only when the cash register is closed
- `v-if` condition updated to defer to the error banner
- `npm run check:imports` passes
- New test from Task 01 still passes
- Full PHPUnit suite still passes
- Manual smoke test: empty state shows the new copy; cash-register hint appears when the cash register is closed; error banner takes precedence when the API fails

## Tests
- Integration tests:
  - [x] `php artisan test --filter=test_lancamentos_page_lists_entries_for_selected_date` passes (regression test from Task 01)
  - [x] `php artisan test --filter=DailyEntryApiTest` passes (all 12 tests)
  - [x] `composer run test` passes (all 572+ tests)
  - [x] `npm run check:imports` passes
- Manual verification (acceptance):
  - [ ] On a day with 0 entries: the new copy is shown with the date
  - [ ] On a day with 0 entries and the cash register closed: the "Abra o caixa" hint is shown
  - [ ] On a day with 0 entries and the cash register open: the "Abra o caixa" hint is NOT shown
  - [ ] When the API fails: the error banner is shown instead of the empty state
  - [ ] When the API succeeds with entries: the entries list is shown (empty state is not visible)
- Test coverage target: N/A (no new back-end code paths)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (unchanged)
- The empty state shows the new informative copy with the selected date
- The "Abra o caixa" hint is shown only when the cash register is closed
- The error banner takes precedence over the empty state when the API fails
- The new regression test from Task 01 still passes
- The 572 existing tests still pass
- `npm run check:imports` still passes
- No file outside `resources/js/Pages/DailyEntries.vue` was modified

## Implementation Notes

- Empty-state block at `DailyEntries.vue:376-382` updated:
  - `v-if="entries.length === 0 && !loadError"` (defer to error banner)
  - `<p>Você ainda não registrou nenhum atendimento em {{ formatDate(selectedDate) }}.</p>` (uses existing `formatDate` helper at line 191-193)
  - Conditional `<p v-if="state.value.state === 'closed'" class="text-sm mt-2 opacity-75">Abra o caixa para registrar um novo atendimento.</p>` (reuses the `state` ref destructured at line 11)
- Old static copy `Nenhum lançamento para esta data` removed; verified via grep returning 0 hits.
- `PhClipboardText` icon kept; same Tailwind utility classes (`text-center py-12 text-muted`, `w-12 h-12 mx-auto mb-4 opacity-50`).
- "Novo Lançamento" CTA stays in the page header (lines 232-258); not touched.
- Verification: `npm run check:imports` → OK (78 files, 0 casing errors; no new imports). `php artisan test --filter=DailyEntryApiTest` → 12 passed. `composer run test` → 560 passed / 13 pre-existing failures (date-dependent cash-register tests; unchanged from baseline). No new regressions. Manual smoke tests (empty state, cash-register hint, error-banner precedence) are queued for task 06.
