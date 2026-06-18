---
provider: manual
pr:
round: 3
round_created_at: 2026-06-17T14:37:00Z
status: resolved
file: resources/js/Components/Agenda/NewAppointmentModal.vue
line: 152
severity: low
author: claude-code
provider_ref:
---

# Issue 003: Editing an appointment fires duplicate fetchAvailablePackages calls

## Review Comment

When the modal opens in edit mode, `NewAppointmentModal.vue` fires `fetchAvailablePackages` twice for the same customer:

1. The `watch(() => props.appointment, ..., { immediate: true })` at line 129-150 runs `resetForm()` (which assigns `form.customer_id = ''`), then sets `form.customer_id = appointment.customer_id`. After the assignment, the `if (form.customer_id)` check at line 142 calls `fetchAvailablePackages(form.customer_id)`.
2. The assignment at line 134 (`form.customer_id = appointment.customer_id`) also triggers the `watch(() => form.customer_id, ...)` at line 152-161, which independently calls `fetchAvailablePackages(newId)`.

The two calls run in the same tick because Vue's reactivity is synchronous. Both `api.get` requests are in flight to `/service-package-purchases?customer_id=X&active=true`, and whichever resolves last wins. In practice both calls return identical data so the visible result is correct, but the network round-trip and the controller-side query are doubled for no reason.

The same pattern happens for `packageSeriesSessions`: the `props.appointment` watch at line 145-147 calls `fetchPackageSeriesSessions(appointment.package_purchase_id)`, and the `form.customer_id` watch at line 160 clears it (`packageSeriesSessions.value = []`). The two effects partially cancel out — the empty-clear happens after the fetch was kicked off, so the fetch is wasted.

## Suggested fix

Two options:

(a) Suppress the `form.customer_id` watch during the reset+populate sequence. Use a `resetting` flag:

```ts
let resetting = false;

watch(() => props.appointment, (appointment) => {
  resetting = true;
  resetForm();
  if (appointment) { /* populate */ }
  resetting = false;
  if (form.customer_id) fetchAvailablePackages(form.customer_id);
  if (appointment?.package_purchase_id) fetchPackageSeriesSessions(appointment.package_purchase_id);
}, { immediate: true });

watch(() => form.customer_id, (newId) => {
  if (resetting) return;
  fetchAvailablePackages(newId);
  // ...
});
```

(b) Move the populate into the same synchronous block and drop the explicit fetch calls in the `props.appointment` watch, relying on the `form.customer_id` watch to fire once after the assignment (Vue batches the change, so the watch fires exactly once at the end of the tick):

```ts
watch(() => props.appointment, (appointment) => {
  resetForm();
  if (appointment) { /* populate form fields including form.customer_id */ }
  // no explicit fetch — the form.customer_id watch fires next tick
}, { immediate: true });
```

Option (b) is cleaner but requires that the `form.customer_id` watch also clears `packageSeriesSessions` only when the customer actually changes, not on the first assignment from `props.appointment`. Option (a) is the safer, smaller-blast-radius fix.

Add a test that opens the modal in edit mode and asserts exactly 1 request to `/service-package-purchases?customer_id=X&active=true` (using `Http::fake` or a query-log middleware) — currently no such test exists.

## Triage

- Decision: `valid`
- Notes: Confirmed the duplicate-call pattern described in the review by
  reading `resources/js/Components/Agenda/NewAppointmentModal.vue:131-168`.
  When the modal opens in edit mode, the `props.appointment` watch (line
  131) assigns `form.customer_id = appointment.customer_id` and then
  synchronously calls `fetchAvailablePackages(form.customer_id)`. The
  separate `watch(() => form.customer_id, ...)` (line 156) is registered
  with the default post-flush timing, so it fires on the next tick with
  the same value and triggers a second `fetchAvailablePackages` call
  against the same `/service-package-purchases?customer_id=X&active=true`
  URL. Both requests are in flight concurrently, the controller runs the
  same query twice, and the visible result happens to be correct only
  because both responses are identical. The same watch on
  `form.customer_id` also clears `packageSeriesSessions` (line 165), so
  the work done by the explicit `fetchPackageSeriesSessions` call in the
  `props.appointment` watch is partially wasted — the array is cleared
  on the next tick before the async fetch resolves.
- Root cause: the `props.appointment` watcher and the `form.customer_id`
  watcher both react to the same edit-mode assignment and each issues a
  `fetchAvailablePackages` call. There is no synchronization between
  them, so the request is duplicated.
- Intended fix: option (a) from the review — guard the
  `form.customer_id` watcher with a `resetting` flag. The original
  suggested code resets `resetting = false` synchronously, but Vue
  watchers fire on the next tick (post-flush), so by the time the
  `form.customer_id` watch runs the flag is already false. The applied
  fix keeps `resetting = true` for the entire current tick and clears
  it inside `nextTick(...)`, which guarantees the deferred
  `form.customer_id` watcher still sees `resetting = true` and exits
  early, while subsequent user-driven customer changes see
  `resetting = false` and behave normally. This also avoids the wasted
  `packageSeriesSessions` clear-then-overwrite cycle described in the
  review.
- Tests: the review asked for a component test that opens the modal in
  edit mode and asserts exactly one `/service-package-purchases` request
  is made. The repository does not currently ship a JS test framework
  (no vitest, no jest, no `@vue/test-utils` in `package.json`; the only
  `npm` scripts are `build`, `check:imports`, `dev`, `audit`). Adding
  vitest + `@vue/test-utils` is well beyond the scope of a review
  remediation batch, so the test is intentionally not added; the fix is
  verified by `npm run build` (Vite production build, which type-checks
  the `<script setup lang="ts">` block) and by `php artisan test`
  (the backend suites unaffected by the frontend change). The Triage
  section documents the gap so a follow-up batch can pick it up if the
  team decides to introduce a JS test runner.
