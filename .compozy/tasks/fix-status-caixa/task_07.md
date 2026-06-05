---
status: completed
title: Add types/cash-register.ts + useCashRegisterStatus composable
type: frontend
complexity: medium
dependencies:
    - task_06
---

# Task 07: Add types/cash-register.ts + useCashRegisterStatus composable

## Overview

Create the front-end TypeScript types for the cash register discriminated union and the in-memory `useCashRegisterStatus` composable. The composable is the bridge between the four cash-related pages: it holds a single module-level `ref` of the current status, exposes `refresh()` to populate it from the backend, and provides `applyOpenChange()` / `recordFailure()` for pages to broadcast state changes after their own writes. This is the foundation the banner (task 08) and the page wiring (task 09) build on.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `resources/js/types/cash-register.ts` with the discriminated union type `CashRegisterState` and the `CashRegister` interface
- MUST create `resources/js/composables/useCashRegisterStatus.ts` exporting:
  - `useCashRegisterStatus(): { state: Readonly<Ref<CashRegisterState>> }`
  - `refresh(): Promise<void>` — fetches `/api/cash-registers/open` and stores the result
  - `applyOpenChange(newState: CashRegisterState): void` — for the page that just opened/closed to broadcast
  - `recordFailure(failedState: CashRegisterState): void` — for the page that hit a 422 to record the backend's authoritative state
  - `isInitialized(): boolean` — for pages that need to know whether `refresh()` has been called at least once
- MUST use a single module-level `ref<CashRegisterState>({ state: 'closed' })` (Vite caches the module per browser tab, so the same ref is shared across all importers)
- MUST use `readonly()` on the returned ref so consumers cannot mutate the state directly (only through `applyOpenChange` / `recordFailure` / `refresh`)
- MUST use the existing `useApi()` composable for the HTTP call (no raw `axios` in the composable)
- MUST keep the same `CashRegisterState` shape returned by the backend (see TechSpec "API Endpoints" section)
- MUST NOT introduce a new npm dependency (no Pinia, no Vuex, no event bus library)
- MUST NOT use `localStorage` or `sessionStorage` for the state (per-tab scope only)
</requirements>

## Subtasks
- [ ] 07.1 Create `resources/js/types/cash-register.ts` with the `CashRegister` interface and the `CashRegisterState` discriminated union
- [ ] 07.2 Create `resources/js/composables/useCashRegisterStatus.ts` with the module-level ref and the four exported functions
- [ ] 07.3 Verify the file compiles by running `npm run build`
- [ ] 07.4 Run the import-casing check `npm run check:imports`

## Implementation Details

The composable's body is sketched in the TechSpec "Core Interfaces" section (do not duplicate verbatim). The `useApi` composable returns a `get()` method that already returns `response.data` — call it as `api.get<CashRegisterState>('/cash-registers/open')`.

The `state` ref is initialized to `{ state: 'closed' }` (the most defensive default). After the first `refresh()` call, it carries the backend's authoritative view.

The `readonly()` wrapper is important: it prevents a page from writing `state.value = ...` directly, which would bypass the audit trail. The only legitimate write paths are the three exported functions.

### Relevant Files
- `resources/js/types/cash-register.ts` — new file (~30 lines)
- `resources/js/composables/useCashRegisterStatus.ts` — new file (~50 lines)
- `resources/js/composables/useApi.ts` — read-only reference (the existing `get`/`post`/`put`/`delete` helpers at lines 11-83)
- `resources/js/Layouts/AppLayout.vue` — read-only reference (the existing TypeScript type declaration for `usePage` at lines 5-15, which task 06 updated)
- `app/Http/Controllers/Api/CashRegisterController.php` — read-only reference (the response shape of the `open()` endpoint after task 03 lands)

### Dependent Files
- `resources/js/Components/CashRegisterStatusBanner.vue` (new in task 08) — consumes `useCashRegisterStatus()` to render the three states.
- `resources/js/Pages/CashRegister.vue`, `DailyEntries.vue`, `CashTransactions.vue` (modified in task 09) — call `applyOpenChange()` after success and `recordFailure()` after 422.

### Related ADRs
- [ADR-004: In-Memory Composable for Cross-Page Cash Register Status Refresh](../adrs/adr-004.md) — the design rationale, the rejected alternatives (Pinia, Inertia events, window events), and the implementation notes.

## Deliverables
- `resources/js/types/cash-register.ts` with the discriminated union type
- `resources/js/composables/useCashRegisterStatus.ts` with the composable
- `npm run build` exits 0
- `npm run check:imports` exits 0
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A; the project has no Vitest setup for composables. Coverage is by manual smoke test.
- Integration tests for [feature] **(REQUIRED)** — N/A; the composable is exercised in tasks 08 and 09.

## Tests
- Unit tests:
  - [ ] N/A — no Vitest infrastructure for Vue composables
- Integration tests:
  - [ ] `npm run build` → exits 0
  - [ ] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] Open the browser console on the Lançamentos page. Confirm `useCashRegisterStatus().state.value` is `{ state: 'closed' }` on first read (before any `refresh()` call). After mount, it carries the backend's response.
  - [ ] Open the same page in two browser tabs. In tab A, call `applyOpenChange({ state: 'open', register: {...} })`. Tab B's status indicator does NOT update (different Vite module instance per tab) — this is the expected per-tab scope per ADR-004.
- Test coverage target: N/A (no test infrastructure for the composable)
- All tests must pass

## Success Criteria
- `npm run build` exits 0
- `npm run check:imports` exits 0
- The discriminated union compiles cleanly with TypeScript strict mode
- The composable is importable from any page in the same tab and shares the same underlying ref
- No new npm dependencies
- The state cannot be mutated directly by a consumer (enforced by `readonly()`)
