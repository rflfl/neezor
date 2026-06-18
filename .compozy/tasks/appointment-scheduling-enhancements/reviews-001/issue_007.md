---
provider: manual
pr:
round: 1
round_created_at: 2026-06-17T03:11:57Z
status: resolved
file: resources/js/Pages/Appointments.vue
line: 27
severity: low
author: claude-code
provider_ref:
---

# Issue 007: pendingAppointmentId and pendingCustomerId typed as `any`

## Review Comment

`Appointments.vue:27-28` declares:

```ts
const pendingAppointmentId = ref<any>(null);
const pendingCustomerId = ref<any>(null);
```

These refs hold numeric IDs (or `null`) returned by the `package_suggestion` post-create modal flow. The `any` type defeats TypeScript's compile-time checks: a future code change that assigns a non-numeric value (e.g. a string, an object, or `undefined` from a destructuring mistake) would not be flagged.

The same Vue file already uses stricter types elsewhere (`form.customer_id` is implicitly `string | number` from the `v-model` binding, `serviceCategories` is explicitly typed as `Array<{ id: number; name: string }>`, `useApi` returns typed responses). The two `pending*` refs are the only `any` declarations in the new code path.

## Suggested fix

```ts
const pendingAppointmentId = ref<number | null>(null);
const pendingCustomerId = ref<number | null>(null);
```

The assignment sites in `saveAppointment` (line 313-314) and `confirmPackageUse` (line 572-578) already use the values as numbers, so the tightening is safe.

## Triage

- Decision: `valid`
- Notes: Confirmed at `resources/js/Pages/Appointments.vue:27-28` that `pendingAppointmentId` and `pendingCustomerId` are declared as `ref<any>(null)`. These refs are only assigned numeric IDs from `response.id` and `response.customer_id` of the appointments create endpoint (lines 313-314), and are consumed as numbers in `confirmPackageUse` (lines 572-578). Tightening to `ref<number | null>(null)` matches the file's existing convention (e.g. `serviceCategories` is already typed `Array<{ id: number; name: string }>`) and removes the silent `any` escape hatch. Template-literal interpolation in the URL path (e.g. `` `/customers/${pendingCustomerId.value}/use-package` ``) coerces the number to a string, so the type tightening is safe.
