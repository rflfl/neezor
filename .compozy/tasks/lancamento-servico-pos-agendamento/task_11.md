---
status: completed
title: Create FinalizeAndChargeModal.vue standalone component
type: frontend
complexity: medium
dependencies:
  - task_09
---

# Task 11: Create FinalizeAndChargeModal.vue standalone component

## Overview

Creates the new Vue 3 component `resources/js/Components/Checkout/FinalizeAndChargeModal.vue` that implements the pre-filled, fully-editable checkout modal for the "Finalizar e Cobrar" flow. The component is a self-contained modal that takes the appointment, related entities (services, professionals, customers), and the current cash register state as props, recalculates gross_amount/percentage in real time when the service is changed, handles the caixa-fechado banner with a "Salvar como Pendente" escape hatch, and emits `saved(entry)` and `close()` events on success/cancel.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create the file at `resources/js/Components/Checkout/FinalizeAndChargeModal.vue` (a new subfolder `Checkout/` under `Components/`)
- MUST use Vue 3 Composition API with `<script setup lang="ts">`
- MUST define the 5 required props: `appointment: Appointment`, `services: Service[]`, `professionals: Professional[]`, `customers: Customer[]`, `cashRegisterState: CashRegisterState`
- MUST define the 2 required emits: `saved(entry: DailyServiceEntry)`, `close()`
- MUST follow the project's existing modal pattern (overlay manual: `<div v-if="show" class="fixed inset-0 z-50 flex items-center justify-center p-4">` + backdrop + max-w-md + rounded-2xl), matching `Appointments.vue:451-510` and `DailyEntries.vue:391-475`
- MUST use the project's `useApi()` composable from `@/composables/useApi` for the POST request to `/daily-service-entries`
- MUST use `@phosphor-icons/vue` icons (already a project dependency): `PhX`, `PhCurrencyDollar`, `PhWarningCircle`, `PhCheckCircle`, `PhUser`, `PhScissors`, `PhCalendarBlank`, `PhCreditCard`
- MUST initialize the form from the appointment: `service_id`, `gross_amount = appointment.service_price`, `professional_percentage = appointment.professional_percentage`, `payment_status = 'paid'`, `payment_method = 'pix'`, `notes = ''`
- MUST implement a `watch(() => form.service_id, ...)` that calls `recalculateFromService(newId)` when the service changes
- MUST implement `recalculateFromService(serviceId: number)` that finds the `Service` in `props.services` and sets `form.gross_amount` and `form.professional_percentage` from it
- MUST implement computeds: `professionalAmount`, `salonAmount`, `isPaidBlockedByCash`, `canSubmit`
- MUST submit the form via `api.post('/daily-service-entries', payload)` with the full body including `appointment_id` from the prop
- MUST handle 422 responses: populate `errors` ref, and if `cash_register_state` is in the response, call `recordFailure(...)` from `useCashRegisterStatus` to sync the global state
- MUST handle 201 responses: set `savedEntry.value = entry` to trigger the success sub-modal; do NOT auto-close
- MUST render a cash register banner at the top when `props.cashRegisterState.state !== 'open'` and `form.payment_status === 'paid'`, with a "Abrir Caixa" link (opens `/caixa` in new tab) and a "Salvar como Pendente" button that sets `form.payment_status = 'pending'` and re-enables the submit
- MUST render a success sub-modal (inline `v-if="savedEntry"`) showing: client name, service name, gross amount formatted as BRL, payment method label; with two buttons "Reagendar Cliente" (emits `close`; Phase 2 will route to a new appointment form) and "Fechar" (emits `close`)
- MUST support keyboard: `Esc` closes the modal (via `@keydown.esc` on the overlay or a global keyup listener in `onMounted`/`onUnmounted`)
- MUST have proper accessibility: `aria-modal="true"`, `role="dialog"`, `aria-labelledby` on the title, focus trap (auto-focus the first input on open)
- MUST use Tailwind tokens from the project (`text-text`, `bg-primary`, `text-muted`, `border-border/50`, etc.)
- MUST be case-correct in import paths (project uses Linux case-sensitive imports per AGENTS.md)
- MUST NOT add a new package dependency
- MUST NOT make any API call to read data (all data is passed in via props; `useApi` is used only for the POST)

## Subtasks

- [x] 11.1 Create the `resources/js/Components/Checkout/` subfolder
- [x] 11.2 Scaffold the file with `<script setup lang="ts">`, `<template>`, and (if needed) `<style scoped>`
- [x] 11.3 Import the required composables and icons
- [x] 11.4 Define props, emits, and reactive form state
- [x] 11.5 Implement `recalculateFromService` and the `watch` on `form.service_id`
- [x] 11.6 Implement the computeds (`professionalAmount`, `salonAmount`, `isPaidBlockedByCash`, `canSubmit`)
- [x] 11.7 Implement `submit()` (POST + error handling + success handling)
- [x] 11.8 Implement `saveAsPending()` (escape hatch from the cash-closed banner)
- [x] 11.9 Render the cash register banner conditionally
- [x] 11.10 Render the success sub-modal conditionally on `savedEntry`
- [x] 11.11 Add `Esc` keyboard handling and focus trap
- [x] 11.12 Verify the component compiles without TypeScript errors (`npm run build`)
- [x] 11.13 Verify the component mounts in the dev server (manual smoke) without console errors

## Implementation Details

See TechSpec "Frontend Components > `FinalizeAndChargeModal.vue`" section for the full prop/emit/state specification and the data flow diagram. The component reuses data already loaded by `Appointments.vue` (`services`, `professionals`, `customers` from `fetchRelatedData()` at `Appointments.vue:90-103`) and the `useCashRegisterStatus` composable singleton. The overlay pattern is a verbatim copy of `Appointments.vue:451-510` for visual consistency. The `useApi` composable returns `r.data` directly (no need to unwrap), throws on error, and the error object is `e.response.data` shaped like Laravel's validation error format.

### Relevant Files

- `resources/js/Components/Checkout/FinalizeAndChargeModal.vue` — file to create
- `resources/js/Pages/Appointments.vue:451-510` — reference modal pattern (overlay, header, form, footer)
- `resources/js/Pages/DailyEntries.vue:391-475` — second reference (cash register state integration, error handling)
- `resources/js/composables/useApi.js` — `useApi()` composable to use for the POST
- `resources/js/composables/useCashRegisterStatus.ts` — `recordFailure` and `refresh` exports
- `resources/js/types/cash-register.ts` — `CashRegisterState` type (already exists)
- `resources/js/types/` — may need to add `Appointment`, `Service`, `Professional`, `Customer`, `DailyServiceEntry` types if not present

### Dependent Files

- `resources/js/Pages/Appointments.vue` — task_12 mounts this component

### Related ADRs

- [ADR-004: Recálculo de valor/comissão no frontend em tempo real](adrs/adr-004.md) — The watcher on `form.service_id` implements the real-time recalculation
- [ADR-005: Componente `FinalizeAndChargeModal.vue` standalone em subpasta `Components/Checkout/`](adrs/adr-005.md) — Mandates the file location and isolation

## Deliverables

- New `resources/js/Components/Checkout/FinalizeAndChargeModal.vue` file (~250 lines)
- Compiles without TypeScript errors (`npm run build`)
- Mounts without console errors in dev (`npm run dev` + open `/agenda`)
- Implements all 5 props, 2 emits, and the 8+ reactive state fields from the TechSpec
- Implements the cash register banner, success sub-modal, and keyboard accessibility
- No new package dependencies

## Tests

- Unit/smoke tests:
  - The project does not have a Vue component test setup (no Vitest in `package.json`). The TechSpec Open Question 8 explicitly defers Vitest setup. **For this MVP, manual smoke testing is the contract:**
    - [ ] Manual: open an agenda with a completed appointment; click "Finalizar e Cobrar"; verify the modal opens with all fields pre-populated
    - [ ] Manual: change the service in the dropdown; verify `gross_amount` and `professional_percentage` update instantly
    - [ ] Manual: with caixa closed, verify the banner is visible and the "Confirmar" button is disabled while `payment_status='paid'`
    - [ ] Manual: click "Salvar como Pendente"; verify `payment_status` switches to `pending` and "Confirmar" becomes enabled
    - [ ] Manual: with caixa open, click "Confirmar e Lançar"; verify the success sub-modal appears
    - [ ] Manual: press `Esc` with the modal open; verify it closes (and emits `close`)
- Integration tests:
  - Covered by task_13 (manual end-to-end smoke + full test suite)
- Test coverage target: >=80% (deferred to Vitest setup; documented as tech debt)
- All tests must pass (interpreted as: manual smoke checklist passes; backend feature tests pass — covered by task_09)

## Success Criteria

- All tests passing (manual smoke + backend regression covered by task_09)
- Component compiles without TypeScript errors
- Component mounts without console errors
- Form pre-population is correct
- Real-time recalculation on service change works
- Cash register banner and "Salvar como Pendente" escape hatch work
- Success sub-modal appears and emits `close` correctly
- Keyboard accessibility (`Esc` to close) works
- The component is reusable (props are clean; no hidden coupling to `Appointments.vue`)
- No regression in any existing frontend page
