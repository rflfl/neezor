---
provider: manual
pr:
round: 4
round_created_at: 2026-06-05T18:05:09Z
status: resolved
file: resources/js/Components/CashRegisterStatusBanner.vue
line: 146
severity: low
author: claude-code
provider_ref:
---

# Issue 004: Single-close modal has no :closeable binding during submission

## Review Comment

`resources/js/Components/CashRegisterStatusBanner.vue:146` opens the single
force-close modal without binding `:closeable`:

```html
<DialogModal :show="showModal" max-width="md" @close="closeModal">
```

Compare with `CashRegisterStaleCleanupBanner.vue:166`, which uses
`:closeable="!isSubmitting"` (the round-3 fix):

```html
<DialogModal :show="showModal" max-width="md" :closeable="!isSubmitting" @close="closeModal">
```

The inconsistency matters during the `confirmClose` flow (lines 74-103):
`isSubmitting` is `true` while `api.put(...)` is in flight, but the
StatusBanner modal's close button (X) is still clickable. If the user
clicks it mid-submission:

1. The modal closes (via `closeModal()` at line 58-63).
2. The in-flight PUT continues server-side.
3. When the response arrives, `applyOpenChange({ state: 'closed' })` runs
   and the composable state updates — but the user is on a page that no
   longer has the modal mounted, so the only visible effect is the
   status indicator flipping to "closed" elsewhere.
4. The user has no way to know the action succeeded or failed.

The StaleCleanupBanner avoids this by passing `:closeable="!isSubmitting"`,
which disables both the backdrop click and the X button during
submission. The StatusBanner should follow the same pattern for
consistency and UX safety:

```html
<DialogModal
  :show="showModal"
  max-width="md"
  :closeable="!isSubmitting"
  @close="closeModal"
>
```

This is a low-severity UX issue that compounds with the round-3 timeout
fix: the timeout was added to handle the case where the user has no
escape from a stuck submission. The single-close modal currently
provides that escape (click X), but the user doesn't know they're
abandoning a server-side mutation that may still complete.

A complementary improvement: have `closeModal()` also abort an
`AbortController` if the request is still in flight, mirroring the
bulk-close banner's pattern. The current single close is a single
request, so a single shared controller is sufficient.

## Triage

- Decision: `VALID`
- Root cause: DialogModal was missing `:closeable="!isSubmitting"` binding, allowing the user to dismiss the modal (via X button or backdrop click) while a PUT request was in flight. This created a silent disconnection: the user sees the modal disappear but has no feedback on whether the server-side mutation succeeded or failed.
- Fix applied:
  1. Added `:closeable="!isSubmitting"` to the `<DialogModal>` — matches the pattern already used in `CashRegisterStaleCleanupBanner.vue:166`.
  2. Added `AbortController` support: `confirmClose()` creates a controller and passes `{ signal }` to `api.put()`. `closeModal()` aborts the in-flight request when called during submission. The controller ref is cleaned up in `finally`. This mirrors the StaleCleanupBanner's pattern for consistency.
