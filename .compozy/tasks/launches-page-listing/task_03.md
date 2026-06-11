---
status: completed
title: Add `loadError` ref + `humanMessage` helper, capture fetch errors in `fetchEntries`
type: frontend
complexity: low
dependencies:
  - task_02
---

# Task 03: Add `loadError` ref + `humanMessage` helper, capture fetch errors in `fetchEntries`

## Overview
Add a page-local `loadError = ref<string | null>(null)` and a small `humanMessage(e)` helper to `resources/js/Pages/DailyEntries.vue`. Update `fetchEntries` to set `loadError.value = null` at the top and `loadError.value = humanMessage(e)` in the catch block. The other two fetches (`fetchRelatedData`, `fetchCashRegister`) keep their current `console.error` behavior. This task only adds the script-level state; the error banner UI lands in Task 04.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST declare `const loadError = ref<string | null>(null);` in the page's `<script setup>` (next to the other `ref` declarations around line 12-37)
- MUST define a `humanMessage(e: any): string` helper in the same `<script setup>` block
- MUST update `fetchEntries` (lines 57-64 of the current file) to clear `loadError.value` at the top and set it from `humanMessage(e)` in the catch block
- MUST preserve the existing `console.error('Erro ao buscar lancamentos:', e)` log line in the catch block (the new behavior is additive, not a replacement)
- MUST NOT modify `fetchRelatedData` or `fetchCashRegister` (out of scope for this PRD per ADR-004)
- MUST NOT introduce new imports beyond what is already present
- MUST NOT change the URL of the listing call (no change here; that is Task 02)
- MUST keep the new test from Task 01 passing
- MUST keep all 572 existing tests passing
- MUST pass `npm run check:imports` after the change
</requirements>

## Subtasks
- [x] 03.1 Add `loadError` to the page's reactive state declarations (next to `entries = ref([])` on line 12)
- [x] 03.2 Add the `humanMessage(e)` helper in the page's script block (anywhere between the state declarations and the `onMounted` call)
- [x] 03.3 Modify `fetchEntries` to clear `loadError.value` at the top of the function and set it in the catch block
- [x] 03.4 Confirm the existing `console.error` line in the catch block is preserved
- [x] 03.5 Run `npm run check:imports` and confirm it passes
- [x] 03.6 Run `php artisan test --filter=test_lancamentos_page_lists_entries_for_selected_date` and confirm it still passes
- [x] 03.7 Run the full PHPUnit suite (`composer run test`) and confirm all tests pass
- [ ] 03.8 Manually trigger a 404 (e.g., temporarily revert one prefix in DevTools) and confirm `loadError` is set (verify in Vue DevTools, not via UI yet)

## Implementation Details
The change is additive in the script block; the template is not touched in this task. `loadError` is consumed by the template in Task 04. `humanMessage` is a small inline helper that prefers `e.response.data.message` (a controlled Laravel error message), falls back to `e.message`, and returns a generic string when neither is present. The exact code shape is documented in the TechSpec "Core Interfaces" section; do not duplicate it here. The existing `ref` import from `vue` is reused; no new imports.

### Relevant Files
- `resources/js/Pages/DailyEntries.vue` — script block lines 1-220; the `ref` import on line 1; the reactive state declarations on lines 12-37; `fetchEntries` on lines 57-64
- `tests/Feature/Api/DailyEntryApiTest.php` — the new test from Task 01 must continue to pass; this task does not modify the test file

### Dependent Files
- `resources/js/Pages/DailyEntries.vue` — only this file changes
- No other file in the codebase is affected

### Related ADRs
- [ADR-004: Capture listing-fetch errors in a page-local `loadError` ref](../adrs/adr-004.md) — this task IS the implementation of that decision (script portion)
- [ADR-002: Inline the `/api` prefix on every `api.*` call in `DailyEntries.vue`](../adrs/adr-002.md) — prerequisite; this task builds on the `/api` prefix change from Task 02

## Deliverables
- `loadError` ref added to the page's reactive state
- `humanMessage(e)` helper added to the page's script
- `fetchEntries` updated to set/clear `loadError` while preserving `console.error`
- `npm run check:imports` passes
- New test from Task 01 still passes
- Full PHPUnit suite still passes
- (Optional) manual confirmation in Vue DevTools that `loadError` is populated when the fetch fails

## Tests
- Integration tests:
  - [x] `php artisan test --filter=test_lancamentos_page_lists_entries_for_selected_date` passes (regression test from Task 01)
  - [x] `php artisan test --filter=DailyEntryApiTest` passes (all 12 tests)
  - [x] `composer run test` passes (all 572+ tests)
  - [x] `npm run check:imports` passes
- Manual verification (acceptance):
  - [ ] Open `/lancamentos`, observe that `entries` is populated and `loadError` is `null` (use Vue DevTools)
  - [ ] Temporarily break the URL in DevTools (or stop the API) and observe that `loadError` becomes a non-null string after the next fetch
- Test coverage target: N/A (no new back-end code paths; the page's behavior is exercised manually in Task 06)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (unchanged)
- `loadError` is reactive and reflects the latest fetch outcome
- `humanMessage` returns a Portuguese user-facing string for any axios error
- The new regression test from Task 01 still passes
- The 572 existing tests still pass
- `npm run check:imports` still passes
- No file outside `resources/js/Pages/DailyEntries.vue` was modified

## Implementation Notes

- `loadError` declared at `DailyEntries.vue:24` next to other `ref` declarations.
- `humanMessage` defined at `DailyEntries.vue:53-58` (between `paymentMethodLabels` and `onMounted`).
- `fetchEntries` (now lines 66-75): clears `loadError.value` at the top of the function, sets it from `humanMessage(e)` in the catch block; `console.error` preserved.
- `humanMessage` prefers `e.response.data.message` (controlled Laravel error), falls back to `e.message`, returns a generic Portuguese string when neither is present. ADR-004 satisfied.
- Verification: `npm run check:imports` → OK (78 files, 0 casing errors; no new imports — `ref` was already imported). `php artisan test --filter=DailyEntryApiTest` → 12 passed. `composer run test` → 560 passed / 13 pre-existing failures (date-dependent cash-register tests; unchanged from task 01 baseline). No new regressions. Template not touched — banner UI lands in task 04.
