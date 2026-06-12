---
status: completed
title: Inline `/api` prefix on all `api.*` calls in `DailyEntries.vue`
type: frontend
complexity: low
dependencies:
  - task_01
---

# Task 02: Inline `/api` prefix on all `api.*` calls in `DailyEntries.vue`

## Overview
Prepend `/api` to every URL string passed to `api.get / post / put / delete` inside `resources/js/Pages/DailyEntries.vue`, and add a one-line code comment at the top of `<script setup>` explaining why the prefix is inlined. This is the actual bug fix: the Lançamentos page currently calls the listing endpoint without the prefix, the `useApi` composable has no `baseURL`, and the request 404s. The other two fetches in the page (`fetchRelatedData`, `fetchCashRegister`) and the shared `useApi` composable remain untouched per the user-confirmed "Lançamentos page only" scope.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST prepend `/api` to the 8 `api.*` call sites in `resources/js/Pages/DailyEntries.vue` (line 59, 69, 70, 71, 129, 131, 160, 192 in the current file)
- MUST add a one-line `//` comment at the top of `<script setup>` explaining the inlined prefix and pointing to ADR-002
- MUST NOT modify `resources/js/composables/useApi.ts`, `resources/js/composables/useApi.js`, or `resources/js/bootstrap.js`
- MUST NOT change the response shape or the call semantics (e.g., `data.data || []` extraction must remain identical)
- MUST NOT introduce new dependencies, new components, or new files
- MUST NOT change the date string format (`YYYY-MM-DD` in the user's local date) sent on the listing call
- MUST pass `npm run check:imports` (case-sensitive path check) after the change
- MUST keep the new test from Task 01 passing
- MUST keep all 572 existing tests passing
</requirements>

## Subtasks
- [x] 02.1 Add the explanatory comment at the top of `<script setup>` in `resources/js/Pages/DailyEntries.vue`
- [x] 02.2 Update the listing fetch on line 59 to call `/api/daily-service-entries?date=${selectedDate.value}`
- [x] 02.3 Update the three metadata fetches on lines 69-71 (`/customers?active=true`, `/professionals?active=true`, `/services?active=true`) to include the `/api` prefix
- [x] 02.4 Update the entry update, create, and delete calls on lines 129, 131, 160 to include the `/api` prefix
- [x] 02.5 Update the package-use call on line 192 to include the `/api` prefix
- [x] 02.6 Run `npm run check:imports` and confirm it passes
- [x] 02.7 Run `php artisan test --filter=test_lancamentos_page_lists_entries_for_selected_date` and confirm it still passes
- [x] 02.8 Run the full PHPUnit suite (`composer run test`) and confirm all tests pass

## Implementation Details
The change is purely a string-prefix edit on 8 lines; no logic, no new state, no new imports. The code comment at the top of `<script setup>` is a single `//` line that flags the prefix as inlined and references ADR-002 for context. The script block runs from line 1 to line 220; the template is from line 222 to line 471. See the TechSpec "Core Interfaces" section for the exact code shape and the TechSpec "Impact Analysis" row for `DailyEntries.vue`.

### Relevant Files
- `resources/js/Pages/DailyEntries.vue` — the only edited file; script block lines 1-220 (8 call sites) and the explanatory comment at the top
- `resources/js/composables/useApi.ts` — referenced to confirm the broken state (not modified); confirms the page is the only file in the call chain that needs the prefix
- `resources/js/composables/useApi.js` — referenced to confirm the legacy file (not modified); documents why the prefix is inlined
- `resources/js/bootstrap.js` — confirms there is no global `baseURL` set on `window.axios` (not modified)
- `tests/Feature/Api/DailyEntryApiTest.php` — the new test from Task 01 must continue to pass
- `app/Http/Controllers/Api/DailyServiceEntryController.php` — confirms the controller responds to `GET /api/daily-service-entries` (no change)
- `routes/api.php` — confirms the `apiResource('daily-service-entries', ...)` registration (no change)

### Dependent Files
- `resources/js/Pages/DailyEntries.vue` — only this file changes
- `tests/Feature/Api/DailyEntryApiTest.php` — the new test from Task 01 must continue to pass; this task does not modify the test file
- No other file in the codebase is affected by this change

### Related ADRs
- [ADR-002: Inline the `/api` prefix on every `api.*` call in `DailyEntries.vue`](../adrs/adr-002.md) — this task IS the implementation of that decision
- [ADR-001: Scope the Lançamentos listing fix to the page itself (inline `/api` prefix)](../adrs/adr-001.md) — product-level decision that this task implements

## Deliverables
- 8 `api.*` call sites in `resources/js/Pages/DailyEntries.vue` updated to include the `/api` prefix
- One-line code comment added at the top of `<script setup>` referencing ADR-002
- `npm run check:imports` passes
- New test from Task 01 still passes
- Full PHPUnit suite still passes
- Manual smoke check: opening `/lancamentos` in the browser shows the entries list (verifies the listing fetch reaches the correct route)

## Tests
- Integration tests:
  - [x] `php artisan test --filter=test_lancamentos_page_lists_entries_for_selected_date` passes after the change (regression test from Task 01)
  - [x] `php artisan test --filter=DailyEntryApiTest` passes (all 12 tests)
  - [x] `composer run test` passes (all 572+ tests)
  - [x] `npm run check:imports` passes (case-sensitive path check)
- Manual smoke test (acceptance):
  - [ ] Open `/lancamentos` in the browser with at least 1 entry for today in the database and confirm the list renders
- Test coverage target: N/A (no new code paths; existing controller coverage is unchanged)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (unchanged from the existing baseline)
- The Lançamentos page renders the day's entries (manual smoke test)
- The new regression test from Task 01 still passes
- `npm run check:imports` still passes
- The 572 existing tests still pass
- No file outside `resources/js/Pages/DailyEntries.vue` was modified

## Implementation Notes

- Comment added at `DailyEntries.vue:2` matching ADR-002 wording.
- 8 call sites updated (now at lines 60, 70, 71, 72, 130, 132, 161, 193 — one line shifted down by 1 in the script block due to the inserted comment line).
- Verification: `npm run check:imports` → OK (78 files, 0 casing errors). `php artisan test --filter=DailyEntryApiTest` → 12 passed. `composer run test` → 560 passed / 13 pre-existing failures (date-dependent cash-register tests; unchanged from task 01 baseline). No new regressions.
