---
provider: manual
pr:
round: 1
round_created_at: 2026-06-12T17:21:11Z
status: resolved
file: resources/js/Pages/DailyEntries.vue
line: 60
severity: low
author: claude-code
provider_ref:
---

# Issue 006: `usePage()` called inside `onMounted` (unconventional)

## Review Comment

`DailyEntries.vue` reads the URL query params on mount:

```ts
import { usePage } from '@inertiajs/vue3';
...
onMounted(() => {
  const page = usePage();
  const url = new URL(page.url, window.location.origin);
  urlFilterPaymentMethod.value = url.searchParams.get('payment_method');
  urlFilterStartDate.value = url.searchParams.get('start_date');
  urlFilterEndDate.value = url.searchParams.get('end_date');
  ...
});
```

`usePage()` is a composable that returns a `ComputedRef<Page>`. In Inertia 2.x it can technically be called from any setup-time location, but the convention is to call it at the top of `<script setup>` so the reactive subscription is set up during component setup, not deferred to `onMounted`. The current pattern works in practice for the one-shot mount-time read, but it has subtle issues:

- If the user navigates within the SPA (e.g., another drill-down), the new page instance will re-mount, but any reactive dependency on `page.url` would be lost. The current code happens to read once and copy into local refs, so this is fine here — but the pattern is fragile.
- The composable is also no longer reactive for the rest of the component lifecycle. Future code that needs `page.url` later (e.g., a "back" button) would have to call `usePage()` again.

**Suggested fix:** hoist the call to the top of `<script setup>`:

```ts
import { usePage } from '@inertiajs/vue3';
...
const page = usePage();
...
onMounted(() => {
  const url = new URL(page.value.url, window.location.origin);
  urlFilterPaymentMethod.value = url.searchParams.get('payment_method');
  ...
});
```

Same pattern is used in `Resources/js/Components/Checkout/FinalizeAndChargeModal.vue` (L84, declared at top — correct). This is a low-severity code-style fix; no user-visible bug today.

## Triage

- Decision: `valid`
- Notes: Conventional code-style fix. `usePage()` returns `ComputedRef<Page>` and should be called at the top of `<script setup>`, then dereferenced with `.value.url` inside `onMounted`. No user-visible bug.

## Resolution

Hoisted `const page = usePage()` to top-level scope (line 11) and changed `page.url` → `page.value.url` inside `onMounted`. Verified:
- `npm run check:imports` — 79 files checked, all OK
- `npm run build` — compiled successfully
- `php artisan test` — 685 passed, 6 skipped, 5 pre-existing failures in `PaymentMethodBackfillTest` (unrelated migration/index issue in same PRD)
