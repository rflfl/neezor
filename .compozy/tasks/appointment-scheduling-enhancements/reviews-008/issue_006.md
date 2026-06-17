---
provider: manual
pr:
round: 8
round_created_at: 2026-06-17T19:56:16Z
status: resolved
file: resources/js/Components/Agenda/NewAppointmentModal.vue
line: 254
severity: medium
author: claude-code
provider_ref:
---

# Issue 006: Series-creation response is discarded; conflicts only surface via the agenda badge, not the modal

## Review Comment

`NewAppointmentModal.vue:254-258` handles the series-creation response as:

```ts
if (usePackageSession.value && response && Array.isArray(response.data)) {
  seriesConflicts.value = Array.isArray(response.conflicts) ? response.conflicts : [];
  emit('saved', response);
  return;
}
```

The modal sets `seriesConflicts.value` (a local ref) and emits `'saved'`. The parent `Appointments.vue:167-178` (`onAppointmentSaved`) checks for the legacy `package_suggestion` shape; for the series shape it falls through to `closeModal()`. The modal is destroyed, the `seriesConflicts` ref is GC'd, and the conflict information is no longer rendered anywhere in the page.

The receptionist who clicks "Criar" on a 4-session series with 2 flagged conflicts gets:
- The modal closes immediately.
- The agenda refreshes.
- The two flagged sessions appear with the red conflict badge (because each `Appointment` in `data` has `has_conflict` set via `setAttribute` at `AppointmentController.php:224`).

So the conflict information IS preserved — but only in the badge, which the receptionist has to scan for. There is no in-modal summary like "4 sessões criadas, 2 com conflito" before the modal closes. The current preview panel (lines 596–632) only renders conflicts from the local `seriesConflicts` ref, which is empty at preview time (it is only populated on the response).

The two affected user paths are:
- **Primary (happy path):** Receptionist creates a 4-session package, 0 conflicts → modal closes cleanly. No information loss.
- **Conflicted path:** Receptionist creates a 4-session package, 2 conflicts → modal closes, receptionist must scan the agenda for the red badges. The conflict summary is lost.

The conflicted path is exactly the workflow the PRD's F6 highlights: "The reception workflow is to 'save the series, then reschedule the reds.'" The receptionist should be told, immediately after save, which session indices conflicted so they can prioritize. The current implementation makes them count red dots in the agenda.

Two reasonable fixes, depending on intent:
- **(a) Show a non-blocking toast/alert before closing.** Add a `useToast` (or a simple in-page alert component) that the parent fires from `onAppointmentSaved` when the response has `data` + `conflicts`. The toast text: "Sessão 2 e 4 com conflito — reagende." with a click-through to the agenda.
- **(b) Block close on conflicts and keep the modal open with a summary.** This is heavier UX (the receptionist has to acknowledge) and conflicts with the "save then reschedule the reds" workflow the PRD documents. Not recommended.

Option (a) is the lighter, additive change. The parent already has the full response (it is passed to `onAppointmentSaved`), so adding a one-line check on the conflict count and firing a toast is straightforward.

Note: the local `seriesConflicts` ref is still useful — it is consumed by `previewSessions` (line 403) during the modal session to highlight conflicts in the preview panel. So the ref itself should stay; the bug is only that the value is lost on modal close.

## Verification

Manual visual checklist (no Vitest in this codebase):
- [ ] Create a 4-session series with 0 conflicts → modal closes, agenda refreshes with 4 cards, no red badges.
- [ ] Create a 4-session series with 2 pre-seeded conflicts on sessions 2 and 4 → modal closes, agenda refreshes with 4 cards, 2 red badges, AND a toast/alert with text "Sessão 2 e 4 com conflito" is visible for 4-5 seconds.
- [ ] Same flow with 1 conflict on session 2 → toast text "Sessão 2 com conflito" (singular).
- [ ] Click through to the agenda → the conflict badges match the toast text.

## Triage

- Decision: `valid`
- Notes: Confirmed at `NewAppointmentModal.vue:254-258` and `Appointments.vue:168-179`. The conflict flag IS preserved on each `Appointment` in the response (set via `setAttribute` at `AppointmentController.php:236`), so the data is not lost — it is just not surfaced in the modal that the receptionist is looking at when they hit "Criar". The fix is one check on `response.conflicts` in the parent's `onAppointmentSaved` plus a toast component. No prior review round flagged this. Not a data-integrity issue (per the conflict flag is persisted on each session), but a UX gap relative to the PRD F6 narrative ("save the series, then reschedule the reds") which assumes the receptionist knows which sessions to reschedule.

**Root cause:** The `seriesConflicts` ref is local to the modal component. When the modal emits `saved` and unmounts, the ref is GC'd. The parent `Appointments.vue:168-179` (`onAppointmentSaved`) only checks for the legacy `package_suggestion` shape; for the series shape it does not surface the conflict list at all, just closes the modal and refreshes.

**Fix approach (option a from the review):** Keep the modal open for a brief, non-blocking confirmation banner showing the conflict summary, then auto-close. The banner is a local ref in `NewAppointmentModal.vue` (no parent refactor needed — the batch scope is limited to this file). Banner text is built from the `response.conflicts` array using the same singular/plural rules as the rest of the codebase ("Sessão 2 com conflito" / "Sessões 2 e 4 com conflito"). The banner auto-dismisses after ~3.5s and a close button is provided. The `seriesConflicts` ref stays as it is — it is still consumed by `previewSessions` during preview. This is additive (no breaking changes to the emit contract) and stays within the batch scope (`NewAppointmentModal.vue` only).

**Note on emit ordering:** To keep the banner visible long enough for the receptionist to read it, the `emit('saved', response)` is deferred until the banner is dismissed (Fechar button click or 3.5s auto-timer). A `pendingSavedResponse` ref holds the response until then. The `close()` exit path also drains the pending response, so if the user clicks the X button or backdrop, the parent still receives `saved` (so the agenda refreshes) and only then closes — no regression on the "X to skip summary" path. The form fields are hidden while the summary is rendered (`<form v-if="!saveSummary">`).

**Verification status:** `composer run test` → 822 passed, 7 skipped, 0 failures (2540 assertions). `npm run check:imports` → 85 files, all clean. `npm run build` → built in 2.86s, no errors. `pint --test` shows pre-existing style violations in PHP files (policies, mailers, listeners, controllers); these are unrelated to this Vue-only fix and were present in the repo before this batch.
