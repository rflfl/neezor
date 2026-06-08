---
provider: manual
pr:
round: 3
round_created_at: 2026-06-08T13:36:19Z
status: resolved
file: resources/js/Components/MultiSelect.vue
line: 46
severity: low
author: claude-code
provider_ref:
---

# Issue 006: MultiSelect `triggerRef` is dead code

## Review Comment

`resources/js/Components/MultiSelect.vue` declares a template ref for the combobox trigger and binds it, but never reads it from the script:

```ts
// Line 46
const triggerRef = ref<HTMLElement | null>(null);
```

```vue
<!-- Line 125 (inside the script setup template) -->
<div
  ref="triggerRef"
  role="combobox"
  :tabindex="disabled ? -1 : 0"
  …
>
```

`grep -n triggerRef resources/js/Components/MultiSelect.vue` shows exactly two matches: the declaration and the binding. The value is never read by any handler, computed property, or composable call. The only click-outside listener attaches to `wrapperRef` (line 50), not `triggerRef`.

This is a leftover from the round 1/2 restructuring (issues 005 and 006 of round 1 moved the trigger from a `<button>` to a `<div>` and consolidated the JSX). The dead ref survived both rounds because nothing actually depends on it.

**Why it matters:** the ref appears to imply that the trigger element is needed for something (focus restoration on Escape, click-outside detection, etc.) but actually isn't. Future maintainers who read the script will either (a) wonder why it's there, or (b) assume it works and add code that calls `triggerRef.value.focus()` only to find the ref sometimes-null in some Vue render-order edge cases (template ref assignment happens after the DOM is mounted but before `nextTick` in `<script setup>`).

**Suggested fix:** delete the declaration (line 46) and the `ref="triggerRef"` binding (line 125). No other file imports `triggerRef`; no test or consumer depends on the DOM ref being available.

```diff
- const triggerRef = ref<HTMLElement | null>(null);
  const focusedIndex = ref(-1);
  const listboxId = useId();
```

```diff
  <div
-   ref="triggerRef"
    role="combobox"
    :tabindex="disabled ? -1 : 0"
```

(Or, if the intent was to use it for focus restoration on Escape — line 91 currently only sets `popoverOpen.value = false` without restoring focus — that would be a small enhancement: capture `triggerRef` and call `triggerRef.value?.focus()` on Escape. But that requires adding a third behavior, not just keeping the dead ref.)

## Triage

- Decision: `VALID`
- Notes: `triggerRef` is dead code — declared as `const triggerRef = ref<HTMLElement | null>(null)` on line 46, bound as `ref="triggerRef"` on template line 125, but never read by any handler, computed property, or composable. Click-outside detection uses `wrapperRef` (line 50), not `triggerRef`. Escape handler (line 91) does not restore focus. Removing both declaration and binding is the correct fix. No behavioral change.
