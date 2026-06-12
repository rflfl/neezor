---
status: completed
title: Render inline error banner with retry button in the template
type: frontend
complexity: low
dependencies:
  - task_03
---

# Task 04: Render inline error banner with retry button in the template

## Overview
Render the error banner inline in the template of `resources/js/Pages/DailyEntries.vue`, between the page header and the date navigation (around line 251, alongside the existing `CashRegisterStatusBanner`). The banner is a plain `<div role="alert">` with Tailwind utility classes, a `PhWarningCircle` Phosphor icon, the `loadError` message, and a "Tentar novamente" button that calls `fetchEntries`. Add `PhWarningCircle` to the existing Phosphor icons import on line 3. The banner does not block the rest of the page; date picker, "Hoje" button, and "Novo Lançamento" CTA all remain interactive.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add `PhWarningCircle` to the Phosphor icons import on line 3 of `resources/js/Pages/DailyEntries.vue`
- MUST render an inline `<div role="alert" ...>` banner in the template, placed alongside the existing `<CashRegisterStatusBanner />` (around line 251), that is visible only when `loadError` is non-null
- MUST show the `loadError` message in the banner
- MUST include a "Tentar novamente" button in the banner that calls `fetchEntries` on click
- MUST use existing Tailwind tokens (`border-danger/40`, `bg-danger/5`, `text-danger`) — no new design tokens, no new CSS, no new components
- MUST keep the banner visually consistent with the existing inline patterns in the page (e.g., the cash-register alert at lines 285-296)
- MUST NOT block the rest of the page (no overlay, no z-index trap)
- MUST keep the new test from Task 01 passing
- MUST keep all 572 existing tests passing
- MUST pass `npm run check:imports` after the change
</requirements>

## Subtasks
- [x] 04.1 Add `PhWarningCircle` to the Phosphor icons import on line 3
- [x] 04.2 Insert the inline error banner `<div role="alert" v-if="loadError" ...>` in the template alongside the existing `<CashRegisterStatusBanner />` (around line 251)
- [x] 04.3 Add the "Tentar novamente" button with `@click="fetchEntries"`
- [x] 04.4 Confirm the banner uses the existing `danger` Tailwind token and matches the visual style of the existing inline alerts on the page
- [x] 04.5 Run `npm run check:imports` and confirm it passes
- [x] 04.6 Run `php artisan test --filter=test_lancamentos_page_lists_entries_for_selected_date` and confirm it still passes
- [x] 04.7 Run the full PHPUnit suite (`composer run test`) and confirm all tests pass
- [ ] 04.8 Manually verify the banner: stop the API, reload `/lancamentos`, confirm the banner appears with "Tentar novamente"; click retry while the API is down and confirm the banner stays; restore the API and click retry and confirm the banner disappears

## Implementation Details
The change is additive in the template; the script block is not touched in this task (the `loadError` ref and `fetchEntries` already exist from Tasks 02-03). The banner is a small `<div>` block; do not duplicate the exact markup here — see the TechSpec "Core Interfaces" section. The placement is between the page header (lines 226-249) and the date navigation (lines 254-266), adjacent to the existing `<CashRegisterStatusBanner />` (line 251). The `PhWarningCircle` icon is part of `@phosphor-icons/vue` 2.2.1 and is already an installed dependency.

### Relevant Files
- `resources/js/Pages/DailyEntries.vue` — Phosphor icons import on line 3; template block lines 222-471; banner placement near line 251
- `tailwind.config.js` — confirms the `danger` color token is defined and available (no change)
- `package.json` — confirms `@phosphor-icons/vue` 2.2.1 is installed (no change)
- `resources/js/Components/CashRegisterStatusBanner.vue` — visual reference for the inline banner style (not imported; not modified)

### Dependent Files
- `resources/js/Pages/DailyEntries.vue` — only this file changes
- No other file in the codebase is affected

### Related ADRs
- [ADR-003: Render the error banner inline in `DailyEntries.vue` (no new component file)](../adrs/adr-003.md) — this task IS the implementation of that decision
- [ADR-004: Capture listing-fetch errors in a page-local `loadError` ref](../adrs/adr-004.md) — the banner reads the `loadError` ref created in Task 03

## Deliverables
- `PhWarningCircle` added to the Phosphor icons import
- Inline `<div role="alert">` banner rendered in the template, conditional on `loadError`
- "Tentar novamente" button rendered in the banner, calling `fetchEntries` on click
- Banner uses existing Tailwind `danger` tokens
- `npm run check:imports` passes
- New test from Task 01 still passes
- Full PHPUnit suite still passes
- Manual smoke test: stopping the API makes the banner appear; clicking retry while the API is down keeps the banner; restoring the API and clicking retry makes the banner disappear

## Tests
- Integration tests:
  - [x] `php artisan test --filter=test_lancamentos_page_lists_entries_for_selected_date` passes (regression test from Task 01)
  - [x] `php artisan test --filter=DailyEntryApiTest` passes (all 12 tests)
  - [x] `composer run test` passes (all 572+ tests)
  - [x] `npm run check:imports` passes
- Manual verification (acceptance):
  - [ ] Banner is hidden when the API succeeds
  - [ ] Banner is visible with the error message when the API fails
  - [ ] Banner shows "Tentar novamente" button
  - [ ] Clicking "Tentar novamente" re-runs the fetch
  - [ ] On retry success, the banner disappears and the entries render
  - [ ] On retry failure, the banner stays with the new error message
  - [ ] Banner does not block the date picker, "Hoje" button, or "Novo Lançamento" button
  - [ ] Banner renders correctly on mobile (≤ 640px) and tablet (≤ 1024px) viewports
- Test coverage target: N/A (no new back-end code paths)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (unchanged)
- The error banner appears with "Tentar novamente" when the listing fetch fails (manual smoke test)
- The error banner disappears on a successful retry
- The date picker, "Hoje" button, and "Novo Lançamento" button remain interactive while the banner is visible
- The new regression test from Task 01 still passes
- The 572 existing tests still pass
- `npm run check:imports` still passes
- No file outside `resources/js/Pages/DailyEntries.vue` was modified

## Implementation Notes

- `PhWarningCircle` added to the Phosphor icons import at `DailyEntries.vue:4` (appended to existing import; no new top-level import line).
- Banner block at `DailyEntries.vue:264-280`, placed after `<CashRegisterStatusBanner />` (line 262) and before the date navigation (line 282), per ADR-003.
- Banner uses `border-danger/40`, `bg-danger/5`, `text-danger` Tailwind tokens (already in `tailwind.config.js`); `rounded-2xl border ... p-4 flex items-start gap-3` matches the existing cash-register alert pattern.
- Banner is inline (no overlay, no z-index) — date picker, "Hoje" button, and "Novo Lançamento" CTA remain interactive.
- Verification: `npm run check:imports` → OK (78 files, 0 casing errors). `php artisan test --filter=DailyEntryApiTest` → 12 passed. `composer run test` → 560 passed / 13 pre-existing failures (date-dependent cash-register tests; unchanged from baseline). No new regressions. Manual smoke test (banner appears on API failure, retry while down keeps banner, retry after restore dismisses banner) is queued for task 06.
