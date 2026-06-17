---
provider: manual
pr:
round: 3
round_created_at: 2026-06-17T14:37:00Z
status: resolved
file: resources/js/Pages/Appointments.vue
line: 41
severity: low
author: claude-code
provider_ref:
---

# Issue 004: handleResize not throttled/debounced; reads window.innerWidth on every event

## Review Comment

`Appointments.vue:41-43` registers a `resize` listener that runs on every browser resize event:

```ts
function handleResize() {
  windowWidth.value = window.innerWidth;
}

onMounted(() => {
  window.addEventListener('resize', handleResize);
  ...
});
```

Browsers fire `resize` at ~60Hz during a window drag (and even faster on some setups), so this function re-runs the `windowWidth.value = ...` assignment 60+ times per second, triggering Vue reactivity and re-evaluating the `isCompact` computed and every `AppointmentCard`'s class binding. The cost is small per tick but compounds on a long agenda day with many `AppointmentCard` instances.

This is a pre-existing issue that was already present before the appointment-scheduling-enhancements feature, but the refactor that extracted `NewAppointmentModal.vue` did not touch it. The simplest fix is a 100-150ms debounce:

```ts
let resizeTimer: number | undefined;
function handleResize() {
  if (resizeTimer) window.clearTimeout(resizeTimer);
  resizeTimer = window.setTimeout(() => {
    windowWidth.value = window.innerWidth;
  }, 120);
}
onUnmounted(() => {
  window.removeEventListener('resize', handleResize);
  if (resizeTimer) window.clearTimeout(resizeTimer);
});
```

The 120ms debounce is well under the threshold at which users notice the breakpoint flip (typically 200-300ms for a layout change), and it caps the work at ~8Hz during a drag.

## Suggested fix

See the snippet above. Equivalent options: `requestAnimationFrame`-based coalescing, or `@vueuse/core`'s `useWindowSize({ throttle: 100 })` composable (the package is already a dependency in `package.json`).

## Triage

- Decision: `valid`
- Notes: Confirmed the unthrottled resize handler at
  `resources/js/Pages/Appointments.vue:41-43` by reading the file. The
  handler assigns `windowWidth.value = window.innerWidth` directly on
  every `resize` event, and Vue's reactivity then re-evaluates the
  `isCompact` computed and every `AppointmentCard` class binding that
  reads it. During a continuous window drag the browser fires resize
  at ~60Hz, so the work compounds across all rendered cards. The issue
  is admittedly pre-existing (it predates the
  appointment-scheduling-enhancements refactor that extracted
  `NewAppointmentModal.vue`), but the review is correct that the
  refactor pass was the natural place to fix it and the fix is small
  and contained.
- Root cause: the resize handler is not coalesced; each browser event
  mutates a reactive ref synchronously.
- Intended fix: 120ms debounce using a module-scoped `resizeTimer`
  variable, clearing the previous timer on each event and the unmount
  handler. The 120ms threshold is well below the ~200-300ms threshold
  at which users notice a layout flip, and it caps the reactive work
  at ~8Hz during a drag. The clear in `onUnmounted` is important to
  avoid setting state on an unmounted component if the user navigates
  away while a debounce timer is pending. The handler continues to
  return immediately (no await on user input), so the existing
  `handleResize()` call inside `onMounted` (which seeds
  `windowWidth.value` for SSR-safe initial render) still works.
- Tests: the resize handler is a side-effect of the browser
  `resize` event; the repository has no JS test runner (see issue 003
  Triage), so a unit test is not added. The change is verified by
  `npm run build` (Vite production build, which type-checks the
  `<script setup lang="ts">` block — including the
  `ReturnType<typeof setTimeout>` annotation on the timer) and by
  `php artisan test` for the backend suites unaffected by the
  frontend change.
