---
provider: manual
pr:
round: 8
round_created_at: 2026-06-17T19:56:16Z
status: resolved
file: resources/js/Pages/Appointments.vue
line: 264
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: confirmPackageUse error handling is silent and leaves the modal stuck open

## Review Comment

`Appointments.vue:252-267` (`confirmPackageUse`) is the legacy post-create modal flow that decrements `sessions_remaining` via `POST /customers/{id}/use-package`. The catch block (line 264–266) only logs to the console:

```ts
} catch (e) {
  console.error('Erro ao usar pacote:', e);
}
```

If the call fails (cash register closed, network error, server-side validation 422, etc.), the user sees no feedback and the modal stays open with `packageSuggestion.value`, `pendingAppointmentId.value`, and `pendingCustomerId.value` all still populated. The user must either:
- Click "Usar 1 sessão" again, which re-fires the same failing call.
- Refresh the page, which silently discards the unsaved intent.

The new series-creation flow has no equivalent failure path to worry about (`storeSeries` rolls back atomically and returns 422 with a `package_purchase_id` validation error that the modal already surfaces), so the bug is specific to the legacy path. But the legacy path is the documented fallback per ADR-001 ("the legacy post-create modal continues to be available as a safety net") and the PRD UX section ("the legacy post-create modal continues to be available as a safety net (in case the receptionist misses the toggle)").

Two changes are needed:
1. **Surface the error to the user.** Show a non-blocking alert in the same modal (e.g., a red banner above the two buttons) with the error message, mirroring how the `errors` ref in `NewAppointmentModal.vue:633-635` renders validation errors. The server returns `{message, errors: {...}}` on a 422; the client can read `e.response?.data?.message` for the user-facing text.
2. **Reset the local state on failure** so a second click on "Não, obrigado" or a page navigation does not leave stale IDs. The cleanest fix is to clear `packageSuggestion.value` / `pendingAppointmentId.value` / `pendingCustomerId.value` in the catch as well, so the modal either succeeds or closes cleanly with a clear error toast.

The simplest implementation is option 1 alone — keep the modal open with a visible error so the receptionist can read the message and decide whether to retry or dismiss.

## Verification

Manual visual checklist (no Vitest in this codebase):
- [ ] Create a single (non-series) appointment for a customer with an active package → legacy package-suggestion modal appears.
- [ ] Close the cash register in another tab, then click "Usar 1 sessão" → a red error banner appears in the modal with the server's message; the user can read it and click "Não, obrigado" to dismiss cleanly.
- [ ] Same flow with the cash register open → modal closes and `sessions_remaining` decrements correctly (regression check).

## Triage

- Decision: `valid`
- Notes: Confirmed at `Appointments.vue:264-266`. The new-appointment modal (`NewAppointmentModal.vue:634-636`) surfaces validation errors via the `errors` ref as a red-text block above the action buttons, so the pattern to mirror already exists in the same codebase. The legacy flow is documented in the PRD as a "safety net" path, so the bug is a degraded experience on the documented fallback, not a new defect introduced by this feature. Fix is a small refactor of the catch block (capture `e.response?.data?.message` into a `packageUseError` ref) plus a conditional red banner in the template (mirroring the `errors` rendering in `NewAppointmentModal.vue:634-636`), and resetting `packageUseError` on success / dismiss so stale messages don't persist. The legacy flow keeps the modal open on failure so the user can read the message and decide to retry or decline.

## Resolution

- File: `resources/js/Pages/Appointments.vue`
  - Added `packageUseError = ref<string | null>(null)` next to the existing `packageSuggestion` / `pendingAppointmentId` / `pendingCustomerId` state.
  - `confirmPackageUse` (lines 254-272): clear `packageUseError` at the start; on success clear it again after resetting the other refs; on failure set `packageUseError` to `e?.response?.data?.message` (with a Portuguese fallback) and keep the modal open so the user can read the message and choose to retry or dismiss.
  - `declinePackageUse` (lines 274-281): clear `packageUseError` so a stale message never re-appears on a future package suggestion.
  - Template (lines 428-436): added a conditional red banner above the action buttons (`v-if="packageUseError"`, `role="alert"`, `aria-live="polite"`, `data-testid="package-use-error"`) that mirrors the red-text error block in `NewAppointmentModal.vue:634-636`. The banner is conditionally rendered, so it is absent on the success path and during the legacy decline flow.
- Tests: no new automated test — the repo has no Vitest harness (per `AppointmentCard.vue:20` and the established QA channel in past review issues). The visual checklist in this issue (single-appointment with active package → cash-register-closed 422 → red banner appears) is the QA channel, exactly as in past review rounds.

## Verification

- `npm run check:imports` → `OK: 85 files checked, all @/ imports match on-disk casing.`
- `npm run build` → `built in 2.79s`, exit 0. (Pre-existing 500 kB chunk-size warning, unrelated.)
- `vendor/bin/pint --test resources/js/Pages/Appointments.vue` → `{"result":"passed"}`.
- `composer run test` → `Tests: 7 skipped, 822 passed (2540 assertions)`, 41.28s, 0 failures, 0 errors.
