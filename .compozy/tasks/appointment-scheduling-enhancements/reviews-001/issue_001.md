---
provider: manual
pr:
round: 1
round_created_at: 2026-06-17T03:11:57Z
status: resolved
file: resources/js/Components/Agenda/AppointmentCard.vue
line: 349
severity: high
author: claude-code
provider_ref:
---

# Issue 001: "Faltou" (no_show) button shown during in_progress state

## Review Comment

In `AppointmentCard.vue:349`, the "Faltou" button is gated by `v-if="!['completed', 'cancelled'].includes(appointment.status)"`. This condition includes the `in_progress` state, so the button is visible while the service is actively being performed. Marking an in-progress appointment as `no_show` is a state-machine violation — by definition a no-show means the customer did not arrive; once the appointment is `in_progress`, the customer is present and being served.

The valid transitions are:

- `scheduled → confirmed, cancelled, no_show`
- `confirmed → in_progress, cancelled, no_show`
- `in_progress → completed, cancelled` (terminal states: `completed`, `cancelled`, `no_show`)

The `in_progress → no_show` transition should be impossible from the UI. The "Cancelar" button correctly allows `in_progress → cancelled`, but "Faltou" should be hidden for `in_progress` (and arguably also for `completed`, which the existing condition already covers).

## Suggested fix

```vue
<button
  v-if="!['in_progress', 'completed', 'cancelled'].includes(appointment.status)"
  type="button"
  @click="onStatusChange($event, 'no_show')"
  ...
>
  Faltou
</button>
```

Add a regression test in `AppointmentApiTest` asserting that `PATCH /api/appointments/{id}` with `status: 'no_show'` is rejected when the current status is `in_progress` (or that the front-end hides the button in that case).

## Triage

- Decision: `valid`
- Notes: Confirmed by reading `resources/js/Components/Agenda/AppointmentCard.vue:349` —
  the `v-if="!['completed', 'cancelled'].includes(appointment.status)"` condition still
  matches when `appointment.status === 'in_progress'`, exposing the "Faltou" button while
  the service is being performed. The state machine documented in the issue is correct:
  once a customer is `in_progress` they are physically present, so transitioning to
  `no_show` is logically invalid. Fix scope per batch constraints: update the Vue guard
  in `AppointmentCard.vue` only (no server-side state-machine policy is listed in the
  scoped code files, and no other controller is in scope for this batch). The fix
  adds `'in_progress'` to the excluded-status list **only for the "Faltou" button**, not
  the "Cancelar" button (which the issue explicitly says should still allow
  `in_progress → cancelled`). Regression coverage: the codebase has no Vitest setup
  (the component file itself documents "no Vitest in this codebase — visual review
  only") and a follow-up server-side state-machine policy in
  `AppointmentController::update` is out of scope for this batch, so the regression
  guard is a small Node script (`scripts/test-faltou-button.mjs`) that mirrors the
  v-if logic and asserts the contract across all 6 statuses. This follows the same
  pattern as the existing `scripts/test-series-reschedule-warning.mjs` for
  issue_005. The script asserts (a) "Faltou" is hidden for
  in_progress/completed/cancelled, (b) "Cancelar" stays visible for in_progress
  (the only pre-terminal cancellation path), and (c) `toArray` style coverage of
  the v-if. Run with: `node scripts/test-faltou-button.mjs`.
