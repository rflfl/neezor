---
status: completed
title: Wire banner + disabled create actions into 3 cash pages
type: frontend
complexity: high
dependencies:
  - task_08
---

# Task 09: Wire banner + disabled create actions into 3 cash pages

## Overview

Wire the new `CashRegisterStatusBanner.vue` component (task 08) and the `useCashRegisterStatus()` composable (task 07) into the three cash-related pages: `resources/js/Pages/CashRegister.vue`, `resources/js/Pages/DailyEntries.vue`, and `resources/js/Pages/CashTransactions.vue`. Each page (a) calls `refresh()` on mount, (b) mounts the banner, (c) disables the "create" action when the state is not `open`, (d) calls `applyOpenChange()` after a successful open/close, and (e) calls `recordFailure()` after a 422 response that includes `cash_register_state`. This is the user-visible change that closes the trust boundary.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST update each of the three pages:
  - `resources/js/Pages/CashRegister.vue`
  - `resources/js/Pages/DailyEntries.vue`
  - `resources/js/Pages/CashTransactions.vue`
- For each page, MUST:
  - Import `useCashRegisterStatus`, `refresh`, `applyOpenChange`, `recordFailure` from `@/composables/useCashRegisterStatus`
  - Import `CashRegisterStatusBanner` from `@/Components/CashRegisterStatusBanner.vue`
  - Call `refresh()` in `onMounted` (replacing the current `fetchCashRegister()` call)
  - Remove the local `cashRegister` `ref` (or keep it only as a backwards-compat local that mirrors the composable's state)
  - Mount the `<CashRegisterStatusBanner />` component near the top of the page template, between the header and the main content
  - Disable the "create" / "Nova" / "Abrir" / "Fechar" button when the state is not `open` (with a `tooltip` element explaining why)
  - After a successful open, close, or write, call `applyOpenChange(newState)` where `newState` is the new state to broadcast
  - In the `try/catch` block of any write that returns 422, read `e.response.data.cash_register_state` and call `recordFailure(...)` with it
- MUST keep the existing `useApi()` pattern (the recent commit `242f254d` standardized the form-submission pattern; do not regress it)
- MUST keep the page-specific business logic intact (the form fields, the modal structure, the table rendering)
- MUST NOT change the URL routes
- MUST NOT introduce a new npm dependency
- MUST use `@/Components/`, `@/composables/`, `@/Pages/` import paths exactly (PascalCase per AGENTS.md)
- MUST use the existing Phosphor icon imports and the existing class names
- SHOULD keep the existing "Cash Register Alert" divs in `DailyEntries.vue` and `CashTransactions.vue` as-is for now (they are redundant with the banner; the cleanup can happen in a follow-up)
- SHOULD make the disabled-state tooltip a `<span class="cursor-help" :title="...">` for accessibility
</requirements>

## Subtasks
- [ ] 09.1 Update `CashRegister.vue`:
  - Replace `fetchCashRegister()` body with `await refresh()`
  - Remove the local `cashRegister` ref (or alias it to the composable's state)
  - Mount `<CashRegisterStatusBanner />` after the header
  - After successful `openCashRegister()`, call `applyOpenChange({ state: 'open', register: response })`
  - After successful `closeCashRegister()`, call `applyOpenChange({ state: 'closed' })`
  - Disable the "Fechar Caixa" button when `state.value.state !== 'open'`
- [ ] 09.2 Update `DailyEntries.vue`:
  - Replace `fetchCashRegister()` body with `await refresh()`
  - Mount `<CashRegisterStatusBanner />` after the header
  - After successful `saveEntry()`, call `applyOpenChange({ state: 'open', register: { id: response.cash_register_id } })` (or just leave the existing `fetchCashRegister()` refresh pattern in place)
  - In `saveEntry()`'s `try/catch`, read `e.response.data.cash_register_state` and call `recordFailure(...)`
  - Disable the "Novo Lançamento" button when `state.value.state !== 'open'`
- [ ] 09.3 Update `CashTransactions.vue`:
  - Replace `fetchCashRegister()` body with `await refresh()`
  - Mount `<CashRegisterStatusBanner />` after the header
  - After successful `saveTransaction()` and `deleteTransaction()`, call `applyOpenChange(...)` (the existing pattern is to call `fetchCashRegister()` after each)
  - In `saveTransaction()`'s `try/catch`, read `e.response.data.cash_register_state` and call `recordFailure(...)`
  - Disable the "Nova" button when `state.value.state !== 'open'` (the button is already disabled per the existing template; verify it tracks the composable's state)
- [ ] 09.4 Run `npm run build` to confirm the three pages compile
- [ ] 09.5 Run `npm run check:imports` to confirm import casing is correct
- [ ] 09.6 Run `composer run test` to confirm no backend regression

## Implementation Details

Each page currently has a local `cashRegister` `ref<any>(null)` and a `fetchCashRegister()` function that calls `api.get('/cash-registers/open')`. After this task, the local ref is replaced by the composable's read-only ref, and the fetch function is replaced by `refresh()`.

The `useApi()` composable's `get()` method returns `response.data`, which after task 03 will be the discriminated union (`{ state, register? }`). The composable's `refresh()` stores this as the module-level ref. The page reads `useCashRegisterStatus().state.value` to get the current value.

The 422 catch block is currently:
```ts
} catch (e: any) {
  if (e.response?.data?.errors) {
    errors.value = e.response.data.errors;
  }
  console.error('Erro...', e);
}
```

After this task, the catch block additionally calls:
```ts
if (e.response?.data?.cash_register_state) {
  recordFailure(e.response.data.cash_register_state);
}
```

The disabled-state tooltip uses the standard HTML `title` attribute or a small custom tooltip component. The simplest approach is `:title` on the button.

### Relevant Files
- `resources/js/Pages/CashRegister.vue` — target file (297 lines)
- `resources/js/Pages/DailyEntries.vue` — target file (443 lines)
- `resources/js/Pages/CashTransactions.vue` — target file (278 lines)
- `resources/js/Components/CashRegisterStatusBanner.vue` — read-only (introduced in task 08)
- `resources/js/composables/useCashRegisterStatus.ts` — read-only (introduced in task 07)
- `resources/js/composables/useApi.ts` — read-only (the existing `get`/`post`/`put`/`delete` helpers)

### Dependent Files
- None directly. The pages are the last consumer in the chain; tasks 10 (cleanup banner) builds on this work but does not modify these pages.

### Related ADRs
- [ADR-001: Single Source of Truth for Cash Register Status](../adrs/adr-001.md) — the user-facing requirement this task delivers.
- [ADR-003: 422 with cash_register_state Envelope for Write-Failure Responses](../adrs/adr-003.md) — the response shape the catch blocks parse.
- [ADR-004: In-Memory Composable for Cross-Page Cash Register Status Refresh](../adrs/adr-004.md) — the composable this task wires into the pages.

## Deliverables
- Three Vue pages updated to use the composable, mount the banner, and disable the create button on non-open
- `npm run build` exits 0
- `npm run check:imports` exits 0
- `composer run test` exits 0
- Manual smoke test covering the three user flows from the PRD (open + record + close, stale recovery, write-failure banner)
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A; the project has no Vitest infrastructure for Vue pages
- Integration tests for [feature] **(REQUIRED)** — N/A; the existing PHPUnit tests still pass; the front-end behavior is verified by manual QA

## Tests
- Unit tests:
  - [ ] N/A — no Vitest infrastructure
- Integration tests:
  - [ ] `npm run build` → exits 0
  - [ ] `npm run check:imports` → exits 0
  - [ ] `composer run test` → exits 0 (no backend regression)
- Manual smoke tests (covering the three PRD flows):
  - [ ] **Open + record + close flow**: open `/caixa`, click "Abrir Caixa", enter amount, submit → banner shows "Caixa aberto". Navigate to `/lancamentos`, click "Novo Lançamento", fill, select "Pago", submit → entry is saved, list refreshes, banner still shows "Caixa aberto". Return to `/caixa`, click "Fechar Caixa", enter amount, submit → banner shows "Caixa fechado".
  - [ ] **Stale recovery flow**: manually set a register's `open_date` to yesterday in the DB. Reload `/lancamentos` → banner shows the amber "stale" state. Log in as admin → click "Fechar Caixa", enter reason, confirm → banner updates to "closed".
  - [ ] **Write-failure flow**: open a cash register, navigate to `/lancamentos`, then in another tab close the same register. Back in the first tab, click "Novo Lançamento", fill, select "Pago", submit → the 422 banner appears, the status indicator updates to "closed", the "Novo Lançamento" button is disabled. Refresh the page → state is consistent.
- Test coverage target: N/A (no Vitest infrastructure)
- All tests must pass

## Success Criteria
- All three pages mount the banner
- All three pages disable the create button on non-open
- The 422 catch blocks parse `cash_register_state` and call `recordFailure()`
- The successful-write paths call `applyOpenChange()`
- The `npm run build` and `npm run check:imports` exit 0
- The `composer run test` exits 0 (no backend regression)
- The three PRD user flows work end-to-end in a manual smoke test
