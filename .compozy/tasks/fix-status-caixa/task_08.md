---
status: completed
title: Build CashRegisterStatusBanner.vue (3 states + admin action)
type: frontend
complexity: medium
dependencies:
  - task_07
---

# Task 08: Build CashRegisterStatusBanner.vue (3 states + admin action)

## Overview

Build the `resources/js/Components/CashRegisterStatusBanner.vue` component. It is the user-facing surface of the status fix: a single banner that reads the `CashRegisterState` from `useCashRegisterStatus()` and renders one of three visual states (`open`, `closed`, `stale`). For the `stale` state, the banner offers an admin-only "close stale" action that calls the new `PUT /api/cash-registers/{id}/close-stale` endpoint (task 03). The component is the centerpiece of every cash-related page (mounted in task 09).

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create the file `resources/js/Components/CashRegisterStatusBanner.vue`
- MUST read the current `CashRegisterState` from `useCashRegisterStatus()` (the composable introduced in task 07)
- MUST render three visual states with color-blind safe colors and an icon + text label:
  - **open**: green (`bg-green-50`, `text-green-800`, `border-green-200`, `PhCheckCircle` icon); label: "Caixa aberto. Transações serão vinculadas automaticamente."
  - **closed**: gray (`bg-zinc-50`, `text-zinc-800`, `border-zinc-200`, `PhXCircle` icon); label: "Caixa fechado. Abra o caixa para registrar pagamentos."; optional link to `/caixa`
  - **stale**: amber (`bg-amber-50`, `text-amber-800`, `border-amber-200`, `PhWarning` icon); label: "Existe um caixa em aberto de DD/MM/AAAA aberto às HH:MM. Peça ao administrador para fechá-lo."
- MUST render a "Fechar Caixa" button in the `stale` state ONLY when `usePage().props.auth.user.role === 'admin'`
- The "Fechar Caixa" button MUST open a confirmation modal that requires a reason (textarea, min 5 chars, max 500) and a confirm button
- On confirm, MUST call `api.put('/cash-registers/{id}/close-stale', { reason })` using the `useApi()` composable
- On successful close, MUST call `useCashRegisterStatus().applyOpenChange({ state: 'closed' })` and close the modal
- On 422 from the close-stale endpoint, MUST display the error reason in the modal
- MUST use the existing Phosphor icon imports pattern (`PhCheckCircle`, `PhXCircle`, `PhWarning` from `@phosphor-icons/vue`)
- MUST be a `<script setup lang="ts">` component (matches the existing project pattern)
- MUST NOT introduce new npm dependencies
- MUST NOT call any backend endpoint on mount (the parent page is responsible for the initial `refresh()`)
- SHOULD have a `role="status"` and `aria-live="polite"` for screen-reader announcements (per the PRD's accessibility requirement)
- SHOULD format the stale date in `pt-BR` format using `Intl.DateTimeFormat`
</requirements>

## Subtasks
- [x] 08.1 Create `resources/js/Components/CashRegisterStatusBanner.vue` with the three-state template and the modal
- [x] 08.2 Wire the `useCashRegisterStatus()` composable to the template's reactive state
- [x] 08.3 Wire the admin "Fechar Caixa" button to the close-stale endpoint and to `applyOpenChange()` on success
- [x] 08.4 Add the accessibility attributes (`role`, `aria-live`)
- [x] 08.5 Verify the component compiles via `npm run build`
- [x] 08.6 Verify the component passes the import-casing check via `npm run check:imports`

## Implementation Details

The component is mounted by the three pages in task 09. It does not own the initial fetch; the parent page calls `refresh()` in `onMounted` (or relies on the per-tab state from a previous navigation).

The component's state machine:

- If `state.value.state === 'open'`: render the green "open" banner.
- If `state.value.state === 'closed'`: render the gray "closed" banner.
- If `state.value.state === 'stale'`: render the amber "stale" banner. If the user is an admin, render the "Fechar Caixa" button. Clicking the button opens a modal with a reason field. Confirming the modal calls the endpoint.

The endpoint call uses `useApi().put('/cash-registers/{id}/close-stale', { reason })` (note: no `/api` prefix per the existing `useApi` convention).

The reason field uses a `<textarea>` with `minlength="5"` and a visible validation error if the user tries to submit an empty/short reason.

The date formatting for the stale banner uses:
```
new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(register.open_date))
```

### Relevant Files
- `resources/js/Components/CashRegisterStatusBanner.vue` — new file (~150 lines)
- `resources/js/composables/useCashRegisterStatus.ts` — read-only (introduced in task 07)
- `resources/js/composables/useApi.ts` — read-only (the `put` helper at lines 43-55)
- `resources/js/types/cash-register.ts` — read-only (the discriminated union from task 07)
- `resources/js/Components/AppReconsentBanner.vue` — read-only reference (the existing banner pattern, ~80 lines)

### Dependent Files
- `resources/js/Pages/CashRegister.vue` (modified in task 09) — mounts the banner
- `resources/js/Pages/DailyEntries.vue` (modified in task 09) — mounts the banner
- `resources/js/Pages/CashTransactions.vue` (modified in task 09) — mounts the banner

### Related ADRs
- [ADR-001: Single Source of Truth for Cash Register Status](../adrs/adr-001.md) — the three states the banner renders come from this decision.
- [ADR-004: In-Memory Composable for Cross-Page Cash Register Status Refresh](../adrs/adr-004.md) — the composable the banner reads from.

## Deliverables
- `resources/js/Components/CashRegisterStatusBanner.vue` with the three states, the admin modal, and the accessibility attributes
- `npm run build` exits 0
- `npm run check:imports` exits 0
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A; the project has no Vitest infrastructure for Vue components. Coverage is by manual QA.
- Integration tests for [feature] **(REQUIRED)** — N/A; the banner is exercised in the page-level manual smoke tests in task 09

## Tests
- Unit tests:
  - [ ] N/A — no Vitest infrastructure for Vue components
- Integration tests:
  - [x] `npm run build` → exits 0
  - [x] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] Mount the banner on a page with `state = { state: 'open', register: {...} }` → confirm the green "Caixa aberto" banner is rendered
  - [ ] Mount the banner with `state = { state: 'closed' }` → confirm the gray "Caixa fechado" banner is rendered
  - [ ] Mount the banner with `state = { state: 'stale', register: { open_date: '2026-06-04', open_time: '08:12:00' } }` as an admin → confirm the amber banner + the "Fechar Caixa" button
  - [ ] Mount the banner with the same stale state as an attendant → confirm the amber banner WITHOUT the button
  - [ ] Click "Fechar Caixa", enter a reason, click confirm → confirm the API call is made, the modal closes, and the banner re-renders as "closed"
  - [ ] Click "Fechar Caixa", enter a 3-character reason, click confirm → confirm the inline error appears and the modal stays open
- Test coverage target: N/A (no test infrastructure for the component)
- All tests must pass

## Success Criteria
- The banner renders all three states correctly
- The admin action is gated by `auth.user.role === 'admin'`
- The reason field enforces the 5-character minimum client-side (and the server enforces it too per task 03)
- The component is fully accessible (`role="status"`, `aria-live="polite"`, color-blind safe colors with icons + text labels)
- The component is a pure consumer of `useCashRegisterStatus()`; it does not own any state outside the modal
- `npm run build` exits 0
- `npm run check:imports` exits 0
