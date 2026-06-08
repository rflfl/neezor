---
provider: manual
pr:
round: 1
round_created_at: 2026-06-08T02:59:32Z
status: resolved
file: resources/js/Components/MultiSelect.vue
line: 183
severity: low
author: claude-code
provider_ref:
---

# Issue 012: MultiSelect checkbox swallows keyboard events that the parent option handler expects

## Review Comment

Each option in the popover is rendered as a `<div role="option" @click="toggleOption" @keydown="...">` (lines 163-186) with an inner `<input type="checkbox" @keydown.stop>`. The `@keydown.stop` on the checkbox prevents the parent `<div>`'s keydown handler (line 76-103, which handles Enter/Space/ArrowUp/ArrowDown) from receiving the same event.

In practice this is fine for Space/Enter on a focused checkbox (the browser triggers a click on the checkbox and updates the v-model), but the @keydown.stop means **arrow keys pressed while the checkbox has focus never reach the parent's arrow-navigation logic**. A keyboard-only user can Tab to a checkbox, then is stuck — they can toggle that one checkbox with Space, but cannot move to the next option with ArrowDown because the event is stopped at the checkbox.

**Suggested fix:** drop the `@keydown.stop` and let the parent handler receive arrow keys. Toggle via Space is handled by the browser's native checkbox behavior (no JS needed). For the Enter key, the parent handler can still `preventDefault()` to avoid form submission, but it should not be needed inside the popover:

```vue
<input
  type="checkbox"
  :checked="modelValue.includes(opt.id)"
  class="w-4 h-4 rounded border-border text-teal-600 focus:ring-teal-600/20"
>
```

If the goal was to stop Space from triggering the parent's toggle (which is the same as the checkbox's), remove the stop — they do the same thing.

## Triage

- Decision: `VALID`
- Root cause: Each option in the popover wraps an `<input type="checkbox" @keydown.stop>`. The stop propagation prevents the parent option div's keyboard handler (arrow keys) from reaching the navigation logic when the checkbox is focused.
- Fix approach: Remove the `@keydown.stop` modifier from the checkbox. Space/Enter on the checkbox is still handled by the browser; arrow keys now bubble to the parent option's keydown handler so arrow navigation continues to work for keyboard-only users.
- Notes: The fix is implemented in the same edit as the MultiSelect restructuring required by issues 005 and 006.
