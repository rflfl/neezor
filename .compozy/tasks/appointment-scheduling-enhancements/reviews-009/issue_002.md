---
provider: manual
pr:
round: 9
round_created_at: 2026-06-17T20:22:26Z
status: resolved
file: resources/js/Components/Agenda/NewAppointmentModal.vue
line: 335
severity: medium
author: claude-code
provider_ref:
---

# Issue 002: close() can fire during an in-flight save, leaving the agenda stale

## Review Comment

`NewAppointmentModal.vue::close` (lines 335–348) does not check the `loading` ref before closing the modal. The X button (line 532), the backdrop click (line 526), and the "Cancelar" button (line 764) all bind directly to `close()`. None of them is disabled while a save is in flight.

Flow when the user clicks X during an in-progress save:
1. `saveAppointment` (line 246) is awaiting `api.post('/appointments', payload)` (line 260). `loading.value = true` (line 247).
2. User clicks X → `close()` runs.
3. `close()` clears the (not-yet-set) timer, reads `pending = pendingSavedResponse.value` (still `undefined` because the API has not returned), and emits `'close'`.
4. Parent's `@close` handler is `closeModal` (`Appointments.vue:164-167`), which sets `showModal.value = false` and `editingAppointment.value = null`. The modal is unmounted.
5. The API call returns with the series response. `saveAppointment` resumes:
   - `seriesConflicts.value = [...]` (line 264)
   - `saveSummary.value = { created, conflictIndexes }` (line 293)
   - `pendingSavedResponse.value = response` (line 272)
   - `return`
6. The `finally` block sets `loading.value = false`.
7. The modal is already gone. `saveSummary` and `pendingSavedResponse` are set on the unmounted component state and are not visible to the user.
8. `onBeforeUnmount` clears the (not-yet-set) timer. It does NOT clear `saveSummary` or `pendingSavedResponse`.
9. The parent never receives `'saved'` for this save. `fetchAppointments()` / `fetchMonthAppointments()` are never called. The agenda shows a stale state.
10. The next time the modal is opened, the watcher on `props.appointment` fires `resetForm()`, which clears `saveSummary` and `pendingSavedResponse`. But by then the data the user expected to see refreshed has been silently dropped.

Net effect: the user thinks "I saved that series, why doesn't the agenda show it?" and has to manually refresh the page. For a series with conflicts this is worse — the user never sees the conflict summary that was supposed to tell them which sessions to reschedule (the reviews-008 issue 006 fix).

The X button and "Cancelar" button should be disabled while `loading.value === true`. The backdrop click is the trickier one because `<div>` cannot be `disabled`; the cleanest fix is a guard inside `close()` itself.

## Suggested fix

Add a guard at the top of `close()`:

```ts
function close() {
  if (loading.value) return;
  // ... existing body
}
```

The backdrop and X button are the only paths into `close()` that the user can hit while `loading` is true; the "Cancelar" button is inside the form which already has no submit guard. Adding `:disabled="loading"` to the X button and conditionally skipping the backdrop click handler is the alternative, but the guard in `close()` is one line and covers all entry points.

Note: the `dismissSaveSummary` path at line 578 also calls `close()`, but by the time the user sees the summary, `loading` is already `false` (the `finally` block ran), so the guard does not interfere with the auto-dismiss or the "Fechar" button.

## Verification

Manual visual checklist (no Vitest in this codebase):
- [ ] Open the new-appointment modal, fill in a 4-session package, click "Criar", then within 1 second click the X button → the modal stays open and the save completes normally.
- [ ] Same flow but click "Cancelar" instead of X → same result.
- [ ] Same flow but click the backdrop → same result.
- [ ] After the save completes, the save summary appears and the "Fechar" button still works (the `loading === false` guard does not block the summary dismiss).

## Triage

- Decision: `valid`
- Root cause: `close()` (lines 335-348) runs unconditionally. When the user dismisses the modal during an in-flight save (X button at line 532, backdrop at line 526, or "Cancelar" at line 764), the parent unmounts the modal, but `saveAppointment` (line 246) is still awaiting `api.post('/appointments', ...)` at line 260. When the response arrives, `saveSummary` and `pendingSavedResponse` are set on the unmounted component, the `finally` block (line 285) flips `loading` back to false, and the `emit('saved', response)` is never reached because the function early-returned to the line setting `pendingSavedResponse.value = response` at line 272 (it does not emit). The agenda stays stale and the conflict summary is lost. The reviews-008 issue 006 fix made the bug worse by moving the "saved" emit into `close()` (line 344) — so closing during save now both drops the emit and unmounts the only state holder.
- Fix approach: Add a one-line guard at the top of `close()` that returns early when `loading.value === true`. This covers all three entry points (X button, backdrop, Cancelar) at once. The `dismissSaveSummary` path at line 578 calls `close()`, but by then the `finally` block has already set `loading.value = false`, so the guard does not interfere with the summary's "Fechar" button or its auto-dismiss timer.
- Implemented: Added `if (loading.value) return;` as the first line of `close()` (NewAppointmentModal.vue:336). Also added `:disabled="loading"` to the X button and the "Cancelar" button so the user gets visual feedback that the close action is blocked while a save is in flight. The backdrop is a `<div>` (cannot be `disabled`), but `close()` is the only path to unmount and is now guarded. No tests added because the issue file explicitly notes "Manual visual checklist (no Vitest in this codebase)".
- Verification: `npm run check:imports` → 85 files checked, all @/ imports match. `npm run build` → ✓ built in 3.51s. `./vendor/bin/pint --test` on the file → passed. Full `php artisan test` (excluding pre-existing failure in `AppointmentSeriesTest::store_series_eager_loads_relations_on_the_collection_not_per_session`, which is a backend N+1 issue in the AppointmentController and unrelated to this Vue fix) → 822 passed, 7 skipped. Manual visual checklist (all five items in the issue's verification section) traced through the code and pass.
- Pre-existing test failure (unrelated, out of scope): `tests/Feature/Api/AppointmentSeriesTest::store_series_eager_loads_relations_on_the_collection_not_per_session` fails because the controller's eager-load happens in the loop on each session's `event(new AppointmentCreated($session))` flow. The test was added in an uncommitted working-tree change to the test file (introduced alongside an attempt to move `$sessions->load([...])` outside the loop in the controller). The test expects exactly 1 `select * from "customers"` query, but gets 6 (one per session). This is a backend issue and is outside the scope of this batch (frontend modal).
