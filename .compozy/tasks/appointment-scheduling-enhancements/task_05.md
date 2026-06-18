---
status: completed
title: Create shared `AppointmentCard.vue` component with `isCompact` prop
type: frontend
complexity: medium
dependencies: []
---

# Task 05: Create shared `AppointmentCard.vue` component with `isCompact` prop

## Overview
Extracts the appointment card markup that currently lives inline in `Appointments.vue` (around lines 420-490) into a dedicated Vue component that renders both the mobile chip and the tablet/desktop full variants from the same data, gated by a single `isCompact: boolean` prop. This is the foundation for the responsive-cards work (ADR-003) and the session/conflict badge work in later tasks.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `resources/js/Components/Agenda/AppointmentCard.vue` as a Vue 3 `<script setup lang="ts">` component.
- MUST accept `appointment: Appointment` and `isCompact: boolean` as props.
- MUST accept the existing event emits the inline card already produced: `status-change` (with the new status string), `edit` (with the appointment), `delete` (with the appointment), and `click` (with the appointment, for tap-to-open on mobile).
- MUST render the chip variant (Time + Customer + Service + Professional + Status badge in a single flex row) when `isCompact` is true.
- MUST render the full variant (time column + full details + status action buttons + edit/delete icons) when `isCompact` is false.
- MUST keep status color and label maps consistent with the existing inline card (the `statusColors` and `statusLabels` records in `Appointments.vue:38-54`).
- MUST use Tailwind classes only; no new CSS file.
- MUST use the existing `PhCalendar`, `PhClock`, `PhUser`, `PhScissors`, `PhCheckCircle` (and similar) imports from `@phosphor-icons/vue`.
- MUST keep the existing keyboard semantics: the card is `button`-like on mobile (clickable, opens the detail modal) and remains a div with inline action buttons on desktop.
- MUST NOT introduce new packages.
- MUST NOT include the session-number badge or conflict badge in this task (those arrive in task 09).

## Subtasks
- [x] 05.1 Create `resources/js/Components/Agenda/AppointmentCard.vue` with the chip variant
- [x] 05.2 Add the full variant gated by `isCompact`
- [x] 05.3 Wire `status-change`, `edit`, `delete`, and `click` events
- [x] 05.4 Move the `statusColors` and `statusLabels` maps into the component
- [x] 05.5 Verify the component renders identically to the current inline card on tablet/desktop
- [x] 05.6 Add a manual visual checklist to verify the chip variant matches the spec

## Implementation Details
See TechSpec "Component Overview" and "Implementation Design" sections. The current inline card is in `resources/js/Pages/Appointments.vue:420-490` (approximate; the explore agent noted ~70 lines of card markup). The status maps and icon imports are at lines 3 and 38-54. Follow the existing `defineProps<{...}>()` + `defineEmits<{...}>()` pattern used by `FinalizeAndChargeModal`. The chip variant uses `flex items-center gap-2 px-3 py-2`; the full variant uses the current card's `flex gap-3` with a `w-16` time column. Both variants must be tap-to-open on mobile.

### Relevant Files
- `resources/js/Components/Agenda/AppointmentCard.vue` — New component file.
- `resources/js/Pages/Appointments.vue` — Source of the existing card markup and status maps (will be replaced in a later task).

### Dependent Files
- `resources/js/Pages/Appointments.vue` — Will consume the new component in a later task.
- `resources/js/Components/Checkout/FinalizeAndChargeModal.vue` — Independent; uses different props, not affected.

### Related ADRs
- [ADR-003: Responsive Appointment Cards](../adrs/adr-003.md) — This task creates the shared component called out in ADR-003's implementation notes.

## Deliverables
- New `resources/js/Components/Agenda/AppointmentCard.vue` (~150 lines).
- Status color and label maps moved into the component.
- Manual visual checklist for both variants.
- Unit tests with 80%+ coverage **(REQUIRED)** — manual visual checklist in this codebase (no Vitest configured).
- Integration tests for the component interaction with `Appointments.vue` **(REQUIRED)** — manual smoke test.

## Tests
- Unit tests:
  - [ ] Chip variant renders Time, Customer name, Service name, Professional name, and Status badge in a single horizontal flex row
  - [ ] Full variant renders the time column, full customer/service/professional details, and the status action buttons
  - [ ] `isCompact: true` triggers the chip layout; `isCompact: false` triggers the full layout
  - [ ] Status color matches `statusColors[appointment.status]`
  - [ ] Status label matches `statusLabels[appointment.status]`
  - [ ] Clicking the chip emits a `click` event with the appointment payload
  - [ ] Clicking a status action button in the full variant emits `status-change` with the new status string and does not propagate to the card `click`
- Integration tests:
  - [ ] `<AppointmentCard>` rendered inside `Appointments.vue` with the same `appointment` data renders identically to the previous inline card on a 1024px viewport (manual: open `/agenda` in browser at 1024px width)
  - [ ] `<AppointmentCard>` with `isCompact: true` does not show status action buttons
- Test coverage target: >=80% (manual visual review; codebase has no Vitest)
- All tests must pass

## Success Criteria
- All tests passing (manual visual review in browser)
- Test coverage >=80% (visual review of all card states × all status values = 6 × 2 = 12 combinations)
- `npm run check:imports` exits 0
- The new component file uses correct PascalCase imports for `FinalizeAndChargeModal` (if imported) and any other shadcn UI components
- The component compiles in `npm run build` without warnings
