---
status: completed
title: Use `AppointmentCard` in `Appointments.vue` day view and add `xl:grid-cols-2` layout
type: frontend
complexity: medium
dependencies:
  - task_05
---

# Task 06: Use `AppointmentCard` in `Appointments.vue` day view and add `xl:grid-cols-2` layout

## Overview
Replaces the inline appointment card markup in `Appointments.vue` with the new shared `AppointmentCard` component and applies the responsive 2-column grid layout for the day view on screens ≥1280px. The card switches between chip and full variants automatically based on Tailwind breakpoints driven by a `isCompact` prop bound to a window-width check.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST replace the inline appointment card markup in `Appointments.vue` with `<AppointmentCard :appointment="apt" :isCompact="isCompact" @status-change="..." @edit="..." @delete="..." @click="..." />`.
- MUST compute `isCompact` reactively from the current window width using a `resize` event listener (or Tailwind's `useBreakpoints` if it exists in the codebase — verify with `rg` first).
- MUST keep the existing event handlers (`updateAppointmentStatus`, `editAppointment`, `deleteAppointment`, `openAppointmentDetail`) wired to the new component's emits.
- MUST apply `xl:grid-cols-2 gap-3` to the day view container that holds the appointment cards.
- MUST keep the existing day-view container structure (`lg:col-span-2` and the date header) intact.
- MUST keep the existing `PhCalendar`, `PhClock`, `PhUser`, `PhScissors`, `PhCheckCircle` imports in `Appointments.vue` only if they are still used outside the card; otherwise move them to the card component.
- MUST keep the existing `useApi()` + `reactive()` form pattern.
- MUST NOT introduce new packages.
- MUST NOT change any backend code.

## Subtasks
- [x] 06.1 Add `import AppointmentCard from '@/Components/Agenda/AppointmentCard.vue';` in `Appointments.vue`
- [x] 06.2 Add a `windowWidth` ref and a `resize` listener that flips `isCompact` at the 768px breakpoint
- [x] 06.3 Replace the inline card `<template>` block with `<AppointmentCard>`
- [x] 06.4 Apply `xl:grid-cols-2 gap-3` to the day view container
- [x] 06.5 Verify the legacy `packageSuggestion` post-create modal still works (manual smoke test)
- [x] 06.6 Run `npm run check:imports` and `npm run build`

## Implementation Details
See TechSpec "Component Overview" and "Development Sequencing" step 11-12. The day view container in `Appointments.vue` is the `<div class="lg:col-span-2 ...">` block that loops over the appointments array. The chip/full breakpoint is `md:` (768px) per ADR-003; the 2-column grid breakpoint is `xl:` (1280px). The `useBreakpoints` composable does not exist in the codebase (verified by the explore agent); use a native `addEventListener('resize', ...)` pattern. The `onUnmounted` lifecycle hook must remove the listener to avoid memory leaks.

### Relevant Files
- `resources/js/Pages/Appointments.vue` — Replace inline card; add resize listener; add `xl:grid-cols-2`.
- `resources/js/Components/Agenda/AppointmentCard.vue` — New component from task 05; consumed here.

### Dependent Files
- `resources/js/Components/Checkout/FinalizeAndChargeModal.vue` — Independent.
- `resources/js/composables/useApi.ts` — Unchanged.

### Related ADRs
- [ADR-003: Responsive Appointment Cards](../adrs/adr-003.md) — This task implements the responsive layout and grid.

## Deliverables
- Updated `resources/js/Pages/Appointments.vue` consuming the new component and applying the responsive grid.
- Manual visual smoke test at 375px, 768px, 1024px, 1280px, and 1920px viewports.
- Unit tests with 80%+ coverage **(REQUIRED)** — manual visual review in this codebase.
- Integration tests for the responsive layout **(REQUIRED)** — manual visual review.

## Tests
- Unit tests:
  - [ ] At 375px viewport: each appointment renders as a chip (single horizontal row, no labels, no status action buttons)
  - [ ] At 768px viewport: each appointment renders as the full card with time column, details, and status action buttons
  - [ ] At 1024px viewport: each appointment renders as the full card
  - [ ] At 1280px viewport: appointments reflow into a 2-column grid (`xl:grid-cols-2`)
  - [ ] At 1920px viewport: appointments remain in a 2-column grid (max density from PRD)
  - [ ] Resizing the browser from 800px → 700px updates `isCompact` reactively (chip variant appears)
  - [ ] Resizing the browser from 700px → 1300px updates the day view container to 2 columns
- Integration tests:
  - [ ] The legacy `packageSuggestion` post-create modal still triggers when an appointment is created for a customer with an active package (manual smoke test, no `auto_schedule`)
  - [ ] Tapping a chip on mobile opens the appointment detail modal (manual smoke test)
  - [ ] Clicking a status action button on the full card still updates the appointment status (manual smoke test)
- Test coverage target: >=80% (manual visual review; no Vitest in codebase)
- All tests must pass

## Success Criteria
- All tests passing (manual visual review)
- Test coverage >=80% (visual review of the 5 viewport sizes)
- `npm run check:imports` exits 0
- `npm run build` exits 0 with no warnings
- The agenda remains usable on all viewport sizes with no horizontal scroll
- No regression to the existing status-action workflows
