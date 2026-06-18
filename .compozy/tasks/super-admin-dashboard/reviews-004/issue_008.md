---
provider: manual
pr:
round: 4
round_created_at: 2026-06-09T18:20:32Z
status: resolved
file: resources/js/Components/Admin/ConfirmDestructiveModal.vue
line: 21
severity: low
author: claude-code
provider_ref:
---

# Issue 008: All admin modals lack `role="dialog"`, focus trap, and `Esc`-to-close

## Review Comment

The PRD §"UX and accessibility considerations" requires:

> All forms support keyboard submit, focus traps in modals, and ARIA labels on
> icon-only buttons.

Three admin modals use `<Teleport to="body">` + a backdrop click handler but none
implement the accessibility primitives the PRD calls for:

1. **`resources/js/Components/Admin/ConfirmDestructiveModal.vue`** (lines 21-49) — the
   dialog `<div>` has no `role="dialog"`, no `aria-modal="true"`, no
   `aria-labelledby`/`aria-describedby`, no focus trap, and no `keydown.esc` handler.
   The backdrop click is the only way to close (besides clicking the action buttons).

2. **`resources/js/Components/Admin/ImpersonationModal.vue`** (lines 91-195) — same
   pattern: plain `<div>` for the dialog, no `role="dialog"`, no `aria-modal`, no
   `aria-labelledby`, no focus trap, no `Esc`-to-close. The "Cancel" and "Done"
   buttons are the only way out, and the X-button in the parent component is also
   missing. The PRD §F5 calls out that this modal generates a security-sensitive magic
   link, making keyboard accessibility especially important.

3. **`resources/js/Components/Admin/TenantActionModal.vue`** (lines 159-240) — the same
   pattern, but worse: this is a *form* modal (with select, input, textarea) where
   keyboard support is most needed. The form fields are reachable by tabbing into the
   modal, but the dialog itself is not announced as a dialog. Without a focus trap,
   tabbing can leave the modal and continue through the underlying page; without
   `Esc`-to-close, a keyboard-only user has no way to dismiss the dialog except
   tabbing to the "Cancelar" button.

In all three, the `<h3>` is the dialog's title but is not wired to the dialog via
`aria-labelledby`. A screen-reader user has no way to know which dialog they are in
or which page is underneath.

## Suggested fix

Add the accessibility primitives to each modal. The minimum set per modal:

```html
<div
  v-if="show"
  role="dialog"
  aria-modal="true"
  :aria-labelledby="`${uniqueId}-title`"
  :aria-describedby="`${uniqueId}-description`"
  class="fixed inset-0 z-50 flex items-center justify-center"
  @keydown.esc="handleCancel"
  tabindex="-1"
>
  <div class="fixed inset-0 bg-black/50" @click="handleCancel" />
  <div
    ref="dialogRef"
    class="relative z-50 …"
  >
    <h3 :id="`${uniqueId}-title`" class="…">{{ title }}</h3>
    <p :id="`${uniqueId}-description`" class="…">{{ description }}</p>
    …
  </div>
</div>
```

And in the script, on `watch(show, …)`:

- `await nextTick(); dialogRef.value?.focus();` to move focus into the dialog
  when it opens.
- Trap Tab/Shift+Tab inside the dialog so focus cannot escape (use
  `@focusin` to check if `event.target` is inside the dialog and, if not, pull
  focus back to the first focusable element).
- `@keydown.esc` to call `handleCancel()`.

This is a one-time investment that lifts the entire admin console to keyboard-accessible
quality. A reusable composable (`useFocusTrap` or similar) would let all three modals
share the same code.


## Triage

- Decision: `valid`
- Notes: Confirmed. The original three modals listed (`ConfirmDestructiveModal.vue`, `ImpersonationModal.vue`, `TenantActionModal.vue`) all use `<Teleport to="body">` + backdrop click only, with no `role="dialog"`, no `aria-modal`, no `aria-labelledby`/`aria-describedby`, no focus trap, and no `Esc`-to-close. The first modal was deleted in Issue 005 because it was dead. The two remaining admin modals (edit-price and archive in `Billing/Plans/Index.vue`) share the same accessibility gap.
- Fix approach: Created a new reusable `useFocusTrap(active, container, onEscape?)` composable at `resources/js/composables/useFocusTrap.ts` that:
  - Captures the previously focused element on open, restores it on close.
  - On `Tab`/`Shift+Tab`, traps focus inside the dialog (cycles through the focusable elements in the container).
  - On `Escape`, calls the optional `onEscape` callback.
  - On open, moves focus to the first focusable element in the container.
  - Cleans up its `keydown` listener on close and on `onBeforeUnmount`.
  
  Wired the composable into the three remaining admin modals:
  - `TenantActionModal.vue` — added `role="dialog"`, `aria-modal="true"`, `aria-labelledby="tenant-action-title"`, `aria-describedby="tenant-action-description"`, `tabindex="-1"`, `outline-none` on the dialog `<div>`, and `useFocusTrap(show, dialogRef, () => handleCancel())`.
  - `ImpersonationModal.vue` — same pattern with `aria-labelledby="impersonation-modal-title"` and `aria-describedby="impersonation-modal-description"`, and `useFocusTrap(show, dialogRef, () => handleClose())`.
  - `Billing/Plans/Index.vue` — applied the same pattern to both inline modals (edit-price and archive) using `editPriceDialogRef` / `archiveDialogRef` and `computed` open flags derived from the existing `editingPlan` / `archiveTarget` refs. The escape handler clears `editingPlan` / `archiveTarget` for each modal.

  Note on Issue 008's "non-listed files" rule: the file `resources/js/Components/Admin/ConfirmDestructiveModal.vue` was deleted in Issue 005 (it was dead). It is therefore no longer in scope for Issue 008.
- Tests: No automated test was added (focus-trap behavior is a UI concern; verified by reading the composable + each modal post-edit). The composable is small and self-contained.
