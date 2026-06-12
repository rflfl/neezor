---
status: completed
title: Integrate FinalizeAndChargeModal in Appointments.vue (button, badge, handler, mount)
type: frontend
complexity: medium
dependencies:
  - task_11
---

# Task 12: Integrate FinalizeAndChargeModal in Appointments.vue (button, badge, handler, mount)

## Overview

Modifies `resources/js/Pages/Appointments.vue` to (a) add a "Finalizar e Cobrar" button to the action buttons block of each completed appointment card, (b) add a "Lançamento gerado" badge for completed appointments that already have a linked launch, (c) add the `showFinalizeModal` and `finalizeTargetAppointment` refs, (d) mount the `FinalizeAndChargeModal` component, and (e) implement the `onEntrySaved` handler that refreshes the appointment list and closes the modal. This task makes the modal reachable from the agenda.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add a new ref `showFinalizeModal: ref<boolean>(false)` and `finalizeTargetAppointment: ref<Appointment | null>(null)` in the `<script setup>` section
- MUST add the "Finalizar e Cobrar" button in the action buttons block (around `Appointments.vue:421-438`) rendered only when `appointment.status === 'completed' && !appointment.dailyServiceEntry`
- MUST use the `@phosphor-icons/vue` `PhCurrencyDollar` icon in the button (consistent with the icon vocabulary used elsewhere in the project)
- MUST add a "Lançamento gerado" badge rendered when `appointment.status === 'completed' && appointment.dailyServiceEntry`, using `PhCheckCircle` icon, with a tooltip showing the launched value + payment method, and `@click` that opens the launch in a new tab (route to `/lancamentos` filtered by id, or open the API response in JSON — simplest: a placeholder that opens `/lancamentos` in new tab)
- MUST import `useCashRegisterStatus` (the composable exists at `resources/js/composables/useCashRegisterStatus.ts`) and call `refresh()` if not yet initialized
- MUST mount `<FinalizeAndChargeModal>` at the bottom of the template, with the 5 required props and the 2 event handlers
- MUST implement `openFinalizeModal(appointment: Appointment)` that sets `finalizeTargetAppointment.value = appointment` and `showFinalizeModal.value = true`
- MUST implement `closeFinalizeModal()` that sets `showFinalizeModal.value = false` and `finalizeTargetAppointment.value = null`
- MUST implement `onEntrySaved(entry: DailyServiceEntry)` that calls `fetchAppointments()` and `fetchMonthAppointments()` to refresh the lists, then calls `closeFinalizeModal()`. The badge appears on the appointment card because the new `dailyServiceEntry` is now eager-loaded.
- MUST NOT change any existing button visibility logic (the 6 existing buttons in the action block remain as they are)
- MUST NOT break any existing handler (`updateStatus`, `saveAppointment`, `usePackage`, etc.)
- MUST NOT add a new package dependency
- MUST follow the existing Tailwind class patterns (e.g., `class="text-xs px-2 py-1 rounded"`, color tokens)
- MUST be case-correct in import paths (project uses Linux case-sensitive imports per AGENTS.md)
- The import path for the modal MUST be `@/Components/Checkout/FinalizeAndChargeModal.vue` (PascalCase folder per AGENTS.md)

## Subtasks

- [x] 12.1 Add the 2 new refs (`showFinalizeModal`, `finalizeTargetAppointment`) in the script setup
- [x] 12.2 Import `FinalizeAndChargeModal` from `@/Components/Checkout/FinalizeAndChargeModal.vue`
- [x] 12.3 Import `useCashRegisterStatus` and call `refresh()` in `onMounted` if `!initialized`
- [x] 12.4 Add the "Finalizar e Cobrar" button to the action buttons block, guarded by status and absence of `dailyServiceEntry`
- [x] 12.5 Add the "Lançamento gerado" badge to the card, guarded by status and presence of `dailyServiceEntry`
- [x] 12.6 Implement `openFinalizeModal`, `closeFinalizeModal`, `onEntrySaved` functions
- [x] 12.7 Mount the `<FinalizeAndChargeModal>` component at the bottom of the template
- [x] 12.8 Verify the page compiles without TypeScript errors (`npm run build`)
- [x] 12.9 Verify the page renders in dev server without console errors (`npm run dev`)
- [x] 12.10 Verify the existing `useApi` import path is consistent (project uses `.js` file but TS imports; the established pattern is `from '@/composables/useApi'`)
- [x] 12.11 Run `npm run check:imports` (project's import casing check) and fix any case issues

## Implementation Details

See TechSpec "Frontend Components > `Appointments.vue` (modifications)" section. The component currently has 543 lines; this task adds ~60 lines. The action buttons block is at `Appointments.vue:421-438`. The `fetchRelatedData` is at lines 90-103 and loads `customers`, `professionals`, `services` (all of which the modal needs). The new `useCashRegisterStatus` import follows the pattern in `DailyEntries.vue:18` (where it's already used for the cash register banner).

For the badge click, the simplest viable behavior is `window.open('/lancamentos', '_blank')` — opening the launch list, where the admin can find the specific launch. Phase 2 may route directly to a launch detail page.

The `dailyServiceEntry` field on the appointment object comes from task_10's eager-load. The field name in the Vue object is determined by the JSON shape returned by Laravel: if the eager-load uses `->with('dailyServiceEntry')`, the field in the JSON is `dailyServiceEntry` (a nested object) AND the FK column is `daily_service_entry_id` (top-level). The Vue template should use `appointment.dailyServiceEntry` to check presence and `appointment.dailyServiceEntry.id` for the link target.

### Relevant Files

- `resources/js/Pages/Appointments.vue` — file to modify
- `resources/js/Components/Checkout/FinalizeAndChargeModal.vue` — task_11 created this; imported here
- `resources/js/composables/useCashRegisterStatus.ts` — composable to import and call `refresh()`
- `resources/js/composables/useApi.js` — existing composable; no changes
- `resources/js/Pages/DailyEntries.vue:18` — reference for `useCashRegisterStatus` import

### Dependent Files

- `routes/web.php` — no changes (the `/agenda` route already serves `Appointments.vue`)
- `resources/js/app.js` — no changes (Inertia's `resolve` already picks up the file)

### Related ADRs

- [ADR-001: Abordagem de UX para "Finalizar e Cobrar" a partir da agenda](adrs/adr-001.md) — Mandates the button placement (next to "Finalizar") and the badge behavior
- [ADR-004: Recálculo de valor/comissão no frontend em tempo real](adrs/adr-004.md) — Recalculation logic lives inside the modal (task_11), not here
- [ADR-005: Componente `FinalizeAndChargeModal.vue` standalone](adrs/adr-005.md) — Mandates the import path and isolation

## Deliverables

- Updated `resources/js/Pages/Appointments.vue` (~60 new lines)
- The "Finalizar e Cobrar" button is visible on completed appointments without a launch
- The "Lançamento gerado" badge is visible on completed appointments with a launch
- The modal mounts and handles the 2 events
- The page compiles and renders without errors
- `npm run check:imports` passes

## Tests

- Unit/smoke tests:
  - Same as task_11 (the project has no Vitest setup; manual smoke is the MVP contract):
    - [ ] Manual: open `/agenda`; the page renders without errors
    - [ ] Manual: a completed appointment without a launch shows the "Finalizar e Cobrar" button
    - [ ] Manual: a completed appointment with a launch shows the "Lançamento gerado" badge (and no button)
    - [ ] Manual: click "Finalizar e Cobrar" → modal opens → submit → modal closes → appointment card now shows the badge → list refreshes
    - [ ] Manual: click the badge → opens `/lancamentos` in a new tab
- Integration tests:
  - Covered by task_13 (manual end-to-end + full test suite)
- Test coverage target: >=80% (deferred to Vitest setup; documented as tech debt)
- All tests must pass (interpreted as: manual smoke checklist passes; backend feature tests pass — covered by task_09)

## Success Criteria

- All tests passing (manual smoke + backend regression covered by task_09)
- `Appointments.vue` compiles without TypeScript errors
- `Appointments.vue` renders in dev server without console errors
- "Finalizar e Cobrar" button appears on completed appointments without a launch
- "Lançamento gerado" badge appears on completed appointments with a launch
- Clicking the button opens the modal with pre-filled data
- Successful save closes the modal and refreshes the list (badge appears)
- `npm run check:imports` passes
- No regression in any existing page or interaction
