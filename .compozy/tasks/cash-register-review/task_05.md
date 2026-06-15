---
status: completed
title: Add `CloseCashRegisterModal.vue` shared component
type: frontend
complexity: medium
dependencies:
    - task_01
---

# Task 05: Add `CloseCashRegisterModal.vue` shared component

## Overview
Extracts the close form, submit logic, error handling, and success state into a single shared Vue component used by both the global `CashRegisterStatusBanner` (task 07) and the `/caixa` page stale card (task 06/task 10). Replaces the three duplicated inline modals in `CashRegisterStatusBanner.vue`, `CashRegister.vue`, and `CashRegisterStaleCleanupBanner.vue` with one source of truth.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add `resources/js/Components/CashRegister/CloseCashRegisterModal.vue` as a SFC with `<script setup lang="ts">`, `<template>`, and (no) `<style>` (uses Tailwind classes only)
- MUST accept two props: `register: CashRegister` (typed via `@/types/cash-register`) and `isStale: boolean`
- MUST emit one event: `close` (no payload) when the modal is dismissed or the close succeeds
- MUST render a `DialogModal` (imported from `@/Components/DialogModal.vue`) with `max-width="md"` and `:closeable="!isSubmitting"`
- MUST show a visible amber warning block when `isStale` is true with copy "Caixa de DD/MM — justificativa obrigatória" formatted from `register.open_date`
- MUST show the expected amount (`register.expected_amount`) as a read-only summary line above the input
- MUST validate locally: when `isStale` is true, `closingNote.trim().length` MUST be >= 5 before submit; show an inline error next to the textarea
- MUST submit via `api.put('/cash-registers/{id}', { closing_amount, closing_note: closing_note.trim() || null })` using the existing `useApi` composable
- MUST handle 422 responses by reading `e.response.data.cash_register_state` and calling `recordFailure(state)` from `@/composables/useCashRegisterStatus`, AND reading `e.response.data.errors.closing_note[0]` for the inline error
- MUST handle 403 responses by showing the PT-BR message "Você não tem permissão para fechar este caixa."
- MUST handle other errors with the generic PT-BR message "Ocorreu um erro ao fechar o caixa. Tente novamente."
- MUST abort the in-flight request if the user closes the modal mid-submit (use `AbortController` with a 15s timeout, matching the existing bulk banner pattern)
- MUST call `applyOpenChange(returnedState)` from the composable on a successful response and emit `close` to the parent
- MUST use a PT-BR number format for the expected amount (`Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' })`)
- MUST use a PT-BR date format for the warning copy (`Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: '2-digit' })`)
- MUST follow the existing `@/Components/CashRegisterStaleCleanupBanner.vue` and `@/Components/CashRegisterStatusBanner.vue` styling (rounded-lg, focus ring, Phosphor icons where appropriate)
- MUST NOT add a new npm dependency
- MUST NOT introduce a separate `useCloseCashRegister` composable (the submit logic stays inside the component to match the codebase style)
</requirements>

## Subtasks
- [x] 5.1 Create `resources/js/Components/CashRegister/` directory (case-sensitive, per AGENTS.md)
- [x] 5.2 Create `resources/js/Components/CashRegister/CloseCashRegisterModal.vue` with the props, emits, submit, and template per the requirements
- [x] 5.3 Import the existing `DialogModal` from `@/Components/DialogModal.vue` and the existing `InputError` from `@/Components/InputError.vue`
- [x] 5.4 Wire the local validation for stale `closingNote` (5-char minimum) and the inline error display
- [x] 5.5 Wire the 422 / 403 / generic error handling and the `recordFailure` call
- [x] 5.6 Wire the `AbortController` and 15s timeout
- [x] 5.7 Execute all 6 manual smoke tests from the Tests section (smoke tests 1–6): mount with an open register and submit; mount with a stale register and test missing note, short note, and valid note; trigger 422 and 403 responses
- [x] 5.8 Run `npm run check:imports` to confirm the new file uses the correct case-sensitive aliases

## Implementation Details
See TechSpec "Core Interfaces" section for the component's TypeScript contract. The component is intentionally page-agnostic: it does not know whether it was opened from the global banner or from the `/caixa` page; the parent decides. The parent owns the open/close state via a `ref<boolean>` and passes it as a `:show` prop... wait, no — the modal renders a `DialogModal` directly, which is the open/close primitive. The parent mounts the component (which mounts the `DialogModal`) and the component manages its own visibility through the `DialogModal` props.

The cleanest pattern is: the parent has a `ref<boolean>` for "show the modal" and uses `v-if="showCloseModal"` to mount the modal. When the modal emits `close`, the parent sets `showCloseModal.value = false`. This matches the existing `CashRegister.vue:289` pattern (`v-if="showCloseModal"`).

### Relevant Files
- `resources/js/Components/CashRegister/CloseCashRegisterModal.vue` — new
- `resources/js/Components/DialogModal.vue` — imported (existing Jetstream component)
- `resources/js/Components/InputError.vue` — imported (existing Jetstream component)
- `resources/js/composables/useApi.ts` — used for the submit
- `resources/js/composables/useCashRegisterStatus.ts` — `applyOpenChange` and `recordFailure` imported
- `resources/js/types/cash-register.ts` — `CashRegister` type imported
- `resources/js/Components/CashRegisterStatusBanner.vue:144-192` — the inline modal to be replaced (refactored in task 07)
- `resources/js/Pages/CashRegister.vue:289-325` — the inline modal to be replaced (refactored in task 10)

### Dependent Files
- `resources/js/Components/CashRegisterStatusBanner.vue` — refactored in task 07 to use this component
- `resources/js/Components/CashRegister/CashRegisterStaleResolutionCard.vue` — created in task 06; the card's "Fechar Caixa" button triggers this modal in the page
- `resources/js/Pages/CashRegister.vue` — refactored in task 10 to use this component

### Related ADRs
- [ADR-002: Unify the normal and stale close flows](../adrs/adr-002-unify-close-flow.md) — the component embodies the single close modal requirement
- [ADR-001: Permit attendants to close stale cash registers](../adrs/adr-001-permit-attendants-close-stale.md) — the `isStale` prop surfaces the conditional warning copy

## Deliverables
- `resources/js/Components/CashRegister/CloseCashRegisterModal.vue` (new)
- `resources/js/Components/CashRegister/` directory (new)
- Manual smoke test in dev environment **(REQUIRED — no automated test runner is configured)**
- `npm run check:imports` passes **(REQUIRED)**

## Tests
- Unit tests:
  - [ ] (No automated unit test runner is configured for Vue; coverage is via manual smoke test and the server-side test for the request shape from task 01)
- Integration tests:
  - [ ] Manual smoke test 1: mount the modal from a scratch page with a `state.open` register; submit a valid `closing_amount`; confirm the close succeeds, the modal emits `close`, and the global composable state becomes `closed`
  - [ ] Manual smoke test 2: mount the modal with a `state.stale` register; submit without a `closing_note`; confirm the local validation shows the inline error
  - [ ] Manual smoke test 3: mount the modal with a `state.stale` register; submit with a 4-char `closing_note`; confirm the inline error
  - [ ] Manual smoke test 4: mount the modal with a `state.stale` register; submit with a 5+ char `closing_note`; confirm the close succeeds
  - [ ] Manual smoke test 5: trigger a 422 response (e.g., double-close the register); confirm the `recordFailure` is called and the error message is shown
  - [ ] Manual smoke test 6: trigger a 403 response (e.g., log in as a user with no access to the register); confirm the 403 PT-BR message
- Test coverage target: 100% of the component's branches are covered by the 6 manual smoke tests (no automated metric)
- All manual tests must pass
- `npm run check:imports` must pass

## Success Criteria
- `CloseCashRegisterModal.vue` exists and follows the established pattern
- The 6 manual smoke tests pass
- The component handles `isStale=true` and `isStale=false` correctly (warning block, required note, optional note)
- The 422 / 403 / generic error paths work
- `applyOpenChange` and `recordFailure` are called from the composable at the right times
- `npm run check:imports` passes
- The component is ready to be wired into the global banner (task 07) and the page (task 10)
