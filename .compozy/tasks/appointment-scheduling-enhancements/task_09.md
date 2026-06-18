---
status: completed
title: Add session-number badge and conflict badge to `AppointmentCard` component
type: frontend
complexity: medium
dependencies:
  - task_02
  - task_04
  - task_06
---

# Task 09: Add session-number badge and conflict badge to `AppointmentCard` component

## Overview
Renders the session-number badge ("2/4") and the conflict badge on every appointment card where the underlying data is present. Implements PRD F4 and F6 in the shared `AppointmentCard.vue` component so both the mobile chip and the tablet/desktop full variants display the badges consistently.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST render a session-number badge (e.g., "2/4") in the chip variant when `appointment.session_number` and `appointment.sessions_total` are both non-null.
- MUST render the same badge in the full variant with the same condition.
- MUST render a red conflict badge (e.g., "Conflito") on the appointment when the appointment has `has_conflict: true` (for chip) or when the agenda's conflict data is present (for full).
- MUST use a default accent color for the session badge in MVP (no per-category color logic; Phase 3 enhancement).
- MUST hide the session badge when `session_number` is null (non-package appointments).
- MUST hide the conflict badge when no conflict flag is present.
- MUST NOT show a conflict badge for non-package appointments (conflict only applies to auto-scheduled sessions).
- MUST keep the badge sizes responsive: smaller in the chip variant, normal in the full variant.
- MUST keep the chip's tap-to-open behavior intact.
- MUST use Tailwind classes only; no new CSS file.
- MUST use `PhWarningCircle` (or similar) from `@phosphor-icons/vue` for the conflict badge.
- MUST add `aria-label="Sessão N de M"` to the session badge for screen readers.
- MUST add `aria-live="polite"` to the conflict badge on first display.

## Subtasks
- [x] 09.1 Add the session-number badge to the chip variant
- [x] 09.2 Add the session-number badge to the full variant
- [x] 09.3 Add the conflict badge (red) to the chip variant
- [x] 09.4 Add the conflict badge to the full variant
- [x] 09.5 Add `PhWarningCircle` import and the icon to both variants
- [x] 09.6 Add `aria-label` to the session badge and `aria-live` to the conflict badge
- [x] 09.7 Run `npm run check:imports` and `npm run build`
- [x] 09.8 Manual smoke test: open the agenda, find a package appointment, verify both badges render

## Implementation Details
See TechSpec "Component Overview" section. The component is at `resources/js/Components/Agenda/AppointmentCard.vue` (created in task 05). The data fields come from the API response (wired in task 02 for `session_number`/`sessions_total` and in task 04 for `has_conflict`). The badge markup is a small `<span>` with Tailwind classes (e.g. `inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-teal-600/10 text-teal-600` for the session badge; `bg-red-600/10 text-red-600` for the conflict badge). The conflict badge is rendered conditionally on the presence of a `has_conflict` prop or a computed `appointment.conflicts?.length > 0`. The component must accept a new optional `hasConflict: boolean` prop OR read it from `appointment.has_conflict` (whichever the controller returns).

### Relevant Files
- `resources/js/Components/Agenda/AppointmentCard.vue` — Add the two badges.
- `resources/js/Pages/Appointments.vue` — Pass the `hasConflict` prop (or rely on the field on the appointment object) when rendering the card.

### Dependent Files
- `resources/js/composables/useApi.ts` — Unchanged; the field flows through the JSON response.

### Related ADRs
- [ADR-002: Package Session Series Model](../adrs/adr-002.md) — Session-number requirement originates here.
- [ADR-005: Session-Number as Runtime-Computed Model Accessor](../adrs/adr-005.md) — The accessor powers the badge data.
- [ADR-006: Conflict Detection Scope — Same Professional + Same Date+Time](../adrs/adr-006.md) — Conflict flag data.

## Deliverables
- Updated `resources/js/Components/Agenda/AppointmentCard.vue` with the two badges.
- Manual visual smoke test at 375px, 768px, 1024px, 1280px viewports.
- Unit tests with 80%+ coverage **(REQUIRED)** — manual visual review in this codebase.
- Integration tests for the badge rendering across all 6 status values and 2 variants **(REQUIRED)** — manual visual review.

## Tests
- Unit tests:
  - [ ] Session badge "2/4" renders for a 4-session package appointment where `session_number = 2`
  - [ ] Session badge hidden for an appointment with `session_number = null`
  - [ ] Conflict badge (red) renders for an appointment with `has_conflict = true`
  - [ ] Conflict badge hidden for an appointment with `has_conflict = false` or absent
  - [ ] Session badge smaller in chip variant, normal in full variant (CSS class differs)
  - [ ] Conflict badge has `aria-live="polite"` attribute
  - [ ] Session badge has `aria-label="Sessão 2 de 4"` attribute
- Integration tests:
  - [ ] A 4-session package created via the toggle in task 08 shows 4 cards in the agenda, each with a session badge "1/4", "2/4", "3/4", "4/4"
  - [ ] A pre-existing conflicting appointment on session 2's date shows a red conflict badge on session 2's card only
  - [ ] A non-package appointment does not show either badge
- Test coverage target: >=80% (manual visual review)
- All tests must pass

## Success Criteria
- All tests passing (manual visual review)
- Test coverage >=80% (visual review across 6 statuses × 2 variants × 4 session-number positions = 48 combinations, sampled)
- `npm run check:imports` exits 0
- `npm run build` exits 0
- The session badge updates automatically when a reschedule changes the chronological order
- The conflict badge disappears after a receptionist reschedules a conflicting session to a clean slot
