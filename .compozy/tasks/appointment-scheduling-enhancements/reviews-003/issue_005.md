---
provider: manual
pr:
round: 3
round_created_at: 2026-06-17T14:37:00Z
status: resolved
file: resources/js/Pages/Appointments.vue
line: 208
severity: low
author: claude-code
provider_ref:
---

# Issue 005: loading ref declared after deleteAppointment which already references it

## Review Comment

In `Appointments.vue`, the `deleteAppointment` function at line 173-186 references `loading.value` (line 175, 183), but the `loading` ref is not declared until line 208:

```ts
async function deleteAppointment(appointment: any) {
  if (confirm(...)) {
    loading.value = true;           // line 175 — uses loading
    try {
      await api.delete(...);
      ...
    } catch (e: any) {
      ...
    } finally {
      loading.value = false;          // line 183 — uses loading
    }
  }
}

...

const loading = ref(false);           // line 208 — declared much later
```

This works at runtime because `const` declarations are hoisted (the binding exists throughout the function scope, even if the value is in the temporal dead zone until the line that assigns it). But the ordering is misleading to readers: the eye scans `deleteAppointment`, sees `loading.value`, then has to scroll past ~30 lines of unrelated logic (`updateStatus`, `openModal`, `closeModal`, `onAppointmentSaved`, `deleteAppointment` itself, `openFinalizeModal`, `closeFinalizeModal`, `onEntrySaved`, `openLaunch`, the `filteredAppointments` computed, and the `calendarDays` computed) to find where `loading` comes from.

The `loading` ref is also passed to `<AppointmentCard :loading="loading">` at line 372, which is a sibling binding the reader expects to see defined near the other top-level refs (lines 16-31).

## Suggested fix

Move the `loading` ref declaration up to the top of the `<script setup>` block, alongside the other refs (lines 16-31). The natural position is right after `finalizeTargetAppointment` (line 30) since `loading` is used by `deleteAppointment` and the `AppointmentCard` template prop.

## Triage

- Decision: `valid`
- Notes: Confirmed. `loading` ref is declared at line 208 but referenced in `deleteAppointment` (lines 175, 183) and passed to `<AppointmentCard :loading="loading">` at line 372. While hoisting makes this work at runtime, the ordering forces the reader to scroll past ~30 lines of unrelated logic to locate the declaration. The fix is to move the `const loading = ref(false)` declaration up to the top of `<script setup>`, right after `finalizeTargetAppointment` (line 30), alongside the other top-level refs.
