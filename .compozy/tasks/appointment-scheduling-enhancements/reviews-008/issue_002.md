---
provider: manual
pr:
round: 8
round_created_at: 2026-06-17T19:56:16Z
status: resolved
file: resources/js/Components/Agenda/NewAppointmentModal.vue
line: 418
severity: medium
author: claude-code
provider_ref:
---

# Issue 002: seriesRescheduleWarning shows even when the user has not changed the date

## Review Comment

`NewAppointmentModal.vue:418-443` computes `seriesRescheduleWarning` against `form.appointment_date` (the value currently in the date input) without comparing it to `props.appointment.appointment_date` (the value the appointment was saved with). The warning fires on **every** edit of a package appointment whose current date is < 7 days from another session, even when the receptionist has not touched the date field.

PRD F5 specifies the warning as a reaction to the user's edit:

> If the new date conflicts with the next session in the series (less than 7 days later), the receptionist sees a non-blocking warning: "This session is now less than 7 days from session N+1. Continue?"

The current code shows the warning when the **current** date is < 7 days from another session, regardless of whether the user changed it. A package whose cadence was previously broken (or that simply has a 6-day gap because of an earlier reschedule) shows the red banner the moment the modal opens, before the receptionist has done anything. That is misleading: the receptionist has not created a new violation.

The fix is a single guard at the top of the computed:

```ts
if (form.appointment_date === props.appointment.appointment_date) return null;
```

The warning should only show when the new date is **different from the saved date** AND the new date is < 7 days from another session. Both conditions are needed:
- Different from saved date → the user actually changed something.
- New date < 7 days from another session → the change introduces a cadence violation.

Note: the cascade note (`seriesCascadeNote`, line 445) is a different signal — a permanent reminder that reschedules don't cascade — and should remain visible whenever the receptionist is editing a package session, regardless of whether they changed the date. The bug is only in the specific `< 7 days` warning.

## Verification

Manual visual checklist (no Vitest in this codebase):
- [ ] Edit a package appointment whose current date is < 7 days from another session in the same package → red `seriesRescheduleWarning` should NOT appear on modal open.
- [ ] Change the date to a value < 7 days from another session → red warning appears.
- [ ] Change the date back to the original value → red warning disappears.
- [ ] Change the date to a value > 7 days from every other session → no red warning.

## Triage

- Decision: `valid`
- Notes: Confirmed at `NewAppointmentModal.vue:418-443`. The computed reads `form.appointment_date` and iterates `packageSeriesSessions` but never compares against `props.appointment.appointment_date`. The cascade note at line 445–448 is intentionally always-on and is the correct shape; the bug is only in the specific 7-day-cadence banner. Fix is a single guard at the top of the computed that returns `null` when the user has not changed the date. No test harness for this component (`AppointmentCard.vue:20` documents "no Vitest in this codebase — visual review only"), so the manual checklist is the QA channel.
