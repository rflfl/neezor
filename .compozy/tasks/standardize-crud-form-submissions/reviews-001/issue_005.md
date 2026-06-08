---
provider: manual
pr:
round: 1
round_created_at: 2026-06-04T20:59:16Z
status: resolved
file: resources/js/Pages/Appointments.vue
line: 260
severity: medium
author: claude-code
provider_ref:
---

# Issue 005: `confirmPackageUse` reads `customer_id` after `closeModal()` resets it

## Review Comment

`Appointments.vue:saveAppointment()` (line 175–202) calls `closeModal()` (line 185) before checking for `response.package_suggestion`. `closeModal()` (line 168–173) resets both `editingAppointment.value = null` and the `form` reactive object via `Object.assign(form, initialState)`. This means after the save, the `editingAppointment` ref is null and `form.customer_id` is `''` (the empty default).

When the user then clicks "Usar 1 sessão" in the package-suggestion modal, `confirmPackageUse()` (line 257–272) runs:

```ts
const customerId = editingAppointment.value?.customer_id || form.customer_id;
await api.post(`/customers/${customerId}/use-package`, { /* ... */ });
```

Both `editingAppointment.value` (null) and `form.customer_id` (`''`) have lost the original customer. The `customerId` becomes `''`, and the URL becomes `/api/customers//use-package` — a malformed request that returns 404 or 500 from the backend.

This is the same pre-existing bug in `DailyEntries.vue:175` (the same logic, same flow, same result).

The refactor did NOT cause this bug — it existed identically in the previous `useForm`-based implementation. However, the refactor was a natural opportunity to fix it, and the new pattern (separate `editingAppointment` ref + reset `form` on close) makes the bug more visible.

Fix: capture the customer_id at save time and store it alongside the appointment id:

```ts
async function saveAppointment() {
  // ... save logic ...
  if (response.package_suggestion) {
    pendingAppointmentId.value = response.id;
    pendingCustomerId.value = response.customer_id;  // <-- new
    packageSuggestion.value = response.package_suggestion;
  }
  // ...
}

async function confirmPackageUse() {
  if (!packageSuggestion.value || !pendingAppointmentId.value) return;
  try {
    await api.post(`/customers/${pendingCustomerId.value}/use-package`, {
      purchase_id: packageSuggestion.value.purchase_id,
      appointment_id: pendingAppointmentId.value,
    });
    // ...
  }
}
```

Add a `const pendingCustomerId = ref<any>(null);` declaration. The same fix applies to `DailyEntries.vue`.

## Triage

- Decision: `VALID` — Pre-existing bug exposed by the refactor. After `closeModal()` resets `editingAppointment.value = null` and `form` to defaults, the `confirmPackageUse` function would have produced a malformed URL `/api/customers//use-package` (empty customer ID).
- Root cause: The customer_id was sourced from the modal's `editingAppointment` ref or `form.customer_id`, both of which are reset by `closeModal()` before the package-suggestion modal appears.
- Fix applied: Added a `pendingCustomerId` ref that captures the customer_id at save time, alongside the existing `pendingAppointmentId` ref.
- Files changed:
  - `resources/js/Pages/Appointments.vue:19` — added `const pendingCustomerId = ref<any>(null);`
  - `resources/js/Pages/Appointments.vue:188` — set `pendingCustomerId.value = response.customer_id;` after a successful save
  - `resources/js/Pages/Appointments.vue:257-272` — `confirmPackageUse` now sources from `pendingCustomerId.value` and clears it on completion
  - `resources/js/Pages/DailyEntries.vue:18` — added `const pendingCustomerId = ref<any>(null);`
  - `resources/js/Pages/DailyEntries.vue:129` — set `pendingCustomerId.value = response.customer_id;` after a successful save
  - `resources/js/Pages/DailyEntries.vue:172-187` — `confirmPackageUse` now sources from `pendingCustomerId.value` and clears it on completion
- Verified: `npm run build` exits 0.
