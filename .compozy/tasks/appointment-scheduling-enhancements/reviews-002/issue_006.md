---
provider: manual
pr:
round: 2
round_created_at: 2026-06-17T14:10:21Z
status: resolved
file: resources/js/Pages/Appointments.vue
line: 955
severity: low
author: claude-code
provider_ref:
---

# Issue 006: Appointments.vue still exceeds the 800-line TechSpec extraction threshold

## Review Comment

The TechSpec section "Component Overview" set an explicit extraction threshold for `Appointments.vue`:

> `NewAppointmentModal.vue` (new, optional extraction) | The new-appointment form modal extracted from `Appointments.vue` if its size justifies the split. Conditional on implementation.

The current file is 955 lines (up from 953 at round 1). The new-appointment modal template alone spans lines 714-909 (~196 lines of JSX with the customer picker, package toggle, service picker, date/time inputs, auto-schedule preview, and the cascade/reschedule warning banners), which is well above what is comfortable to scan in a single page component.

The TechSpec is now 9 PRs old, and the new-appointment modal is the single most complex view in the application: it carries the F1 category-grouped picker (F1), the F2 package toggle, the F3 auto-schedule preview, the F5 reschedule warning, the F6 conflict surfacing, the F7 layout. Each feature added logic to the same template. The two warnings (`seriesCascadeNote`, `seriesRescheduleWarning`), the preview computed, the package fetcher, the toggle enable/disable handlers, the `enablePackageSession` default-selection logic, and the `selectService` helper are all part of a logical "new-appointment modal" unit.

A split into `resources/js/Components/Agenda/NewAppointmentModal.vue` would let the parent `Appointments.vue` focus on the day view and calendar grid, with a thin `<NewAppointmentModal v-model:open="showModal" ... />` wrapper. This is also the prerequisite for adding proper component tests (the file is currently untestable as a unit because the day view, the modal, and the package-suggestion modal are all entangled).

## Suggested fix

Extract the modal block (lines 714-909) plus its supporting refs/computed/handlers (lines 33-37, 232-257, 261-283, 285-332, 396-530 — the toggle, the form, the preview, the warnings) into `resources/js/Components/Agenda/NewAppointmentModal.vue`. The page-level `Appointments.vue` should retain only the day view, the calendar grid, the package-suggestion modal (legacy flow), and the `FinalizeAndChargeModal` integration.

The extraction also gives a natural place to add a `data-testid="new-appointment-modal"` wrapper and Vitest component tests (the codebase currently has none; the AppointmentCard header comment documents "no Vitest in this codebase — visual review only" as the only QA channel).

## Triage

- Decision: `valid`
- Notes: Confirmed the TechSpec (Component Overview and Risk rows for `Appointments.vue` in `_techspec.md` lines 23-24, 206) states "Optional extraction to `NewAppointmentModal.vue` if file exceeds 800 lines." File was 955 lines at round 2 — well above the threshold. The new-appointment modal is the single most complex view (category-grouped picker F1, package toggle F2, auto-schedule preview F3, reschedule warning F5, conflict surfacing F6, layout F7). Extracting it leaves the parent `Appointments.vue` focused on the day view, the calendar grid, the package-suggestion modal (legacy flow), and `FinalizeAndChargeModal` integration — a thin `<NewAppointmentModal ... />` wrapper replaces ~200 lines of modal template. The page-level `Appointments.vue` now sits at 446 lines (under threshold) and the modal at 638 lines, each independently scannable.

## Resolution

Implemented in commit for reviews-002 batch.

- Created `resources/js/Components/Agenda/NewAppointmentModal.vue` (638 lines). Owns: `form` reactive state, `errors`, `loading`, `serviceSearch`, the package refs (`usePackageSession`, `availablePackages`, `selectedPackageId`, `packageSeriesSessions`, `seriesConflicts`), `fetchAvailablePackages`/`fetchPackageSeriesSessions`, `selectService`, the package toggle handlers (`enablePackageSession`, `disablePackageSession`, `onPackageChange`), `saveAppointment`, the preview computed (`previewSessions`, `selectedServiceSummary`, `selectedPackage`), the two warnings (`seriesCascadeNote`, `seriesRescheduleWarning`), the `groupedServices` computed, and the formatters.
- Refactored `resources/js/Pages/Appointments.vue` (446 lines, down from 955). The page-level `Appointments.vue` now keeps: `showModal`, `editingAppointment`, the day-view refs and fetchers, the calendar, the package-suggestion modal (legacy post-create flow), and `FinalizeAndChargeModal` integration. The page drives the modal via a single `<NewAppointmentModal v-if="showModal" :appointment="editingAppointment" :customers="customers" :professionals="professionals" :services="services" :service-categories="serviceCategories" :default-date="selectedDate" :default-start-time="'09:00'" @close="closeModal" @saved="onAppointmentSaved" />`.
- The new modal exposes a `data-testid="new-appointment-modal"` wrapper, ready for Vitest component tests when the harness is added.
- Behavior preserved: package-suggestion flow still runs in the parent (`onAppointmentSaved` checks `response.package_suggestion` and routes to `packageSuggestion` modal). Save errors (including series conflicts) are surfaced via the modal's own `errors` and `seriesConflicts` refs, identical to the previous inline behavior.
