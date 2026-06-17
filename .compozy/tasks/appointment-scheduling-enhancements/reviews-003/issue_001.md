---
provider: manual
pr:
round: 3
round_created_at: 2026-06-17T14:37:00Z
status: resolved
file: resources/js/Components/Agenda/NewAppointmentModal.vue
line: 438
severity: low
author: claude-code
provider_ref:
---

# Issue 001: defineExpose({ resetForm }) is dead code in NewAppointmentModal

## Review Comment

`NewAppointmentModal.vue:438` exposes `resetForm` to the parent:

```ts
defineExpose({ resetForm });
```

But the only consumer — `Appointments.vue:391-402` — does not capture a template ref on the modal:

```html
<NewAppointmentModal
  v-if="showModal"
  :appointment="editingAppointment"
  :customers="customers"
  ...
  @close="closeModal"
  @saved="onAppointmentSaved"
/>
```

Without a `ref="modalRef"` binding, the parent has no handle to call `modalRef.value.resetForm()`. The modal's internal reset path is the `watch(() => props.appointment, ..., { immediate: true })` at line 129, which calls `resetForm()` itself whenever the parent passes a new `appointment` prop (or `null` for a new-appointment open). So the `defineExpose` is a no-op in the current codebase.

The dead export is also a small YAGNI hazard: a future maintainer might add `ref="modalRef"` and call `modalRef.value.resetForm()` from `closeModal`, not realizing the `watch` already does the same thing on the next open, and end up with two reset paths that diverge over time.

## Suggested fix

Delete line 438. If a future component test needs to call `resetForm` directly, it can use `wrapper.findComponent(NewAppointmentModal).vm.resetForm()` via the `setup` return value (no `defineExpose` needed in `<script setup>` for that pattern).

## Triage

- Decision: `VALID`
- Notes: Confirmed by codebase inspection:
  - `Appointments.vue:390-401` renders `<NewAppointmentModal v-if="showModal" ...>` with no `ref="modalRef"` attribute, so the parent has no handle to invoke `resetForm`.
  - The modal's only consumer of `resetForm` is the internal `watch(() => props.appointment, ..., { immediate: true })` at `NewAppointmentModal.vue:129-150`, which calls it on mount and on every prop change (including `null` when opening for a new appointment).
  - Repo-wide grep for `modalRef` / `resetForm` returns only the three lines inside the modal itself — no external consumer.
  - No Vue unit tests exist for this component (no `tests/**/NewAppointmentModal*` and no Jest/Vitest config in `package.json`), so removing the `defineExpose` does not break any test that depends on the exposed handle.
- Root cause: leftover scaffolding from an earlier refactor. The `defineExpose` is dead in the current architecture.
- Intended fix: delete `defineExpose({ resetForm });` at line 438. No other change required. `resetForm` remains a function inside `<script setup>` and is still callable from the `watch`.

## Resolution

- Action: Removed the `defineExpose({ resetForm });` line from `resources/js/Components/Agenda/NewAppointmentModal.vue`. The function `resetForm` itself stays in place; it is still invoked by the internal `watch` on line 132.
- Verification: `composer run test` (805 passed), `npm run check:imports` (84 files clean), `npm run build` (vite build succeeded) — all exit 0.
