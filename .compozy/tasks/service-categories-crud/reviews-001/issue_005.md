---
provider: manual
pr:
round: 1
round_created_at: 2026-06-08T02:59:32Z
status: resolved
file: resources/js/Components/MultiSelect.vue
line: 137
severity: high
author: claude-code
provider_ref:
---

# Issue 005: MultiSelect trigger nests interactive button (invalid HTML + a11y)

## Review Comment

`resources/js/Components/MultiSelect.vue` renders the trigger as a `<button type="button">` (line 112-129). Inside it, selected items are rendered as `<span>` chips, and **each chip contains another `<button type="button">` for the X close icon** (lines 137-147). The result is `button > span > button` — interactive content nested inside interactive content.

Concrete problems:

1. **Invalid HTML per the spec**: the HTML Living Standard forbids "interactive content" descendants inside `<button>`. Browsers handle this inconsistently; some hoist the inner button out of the DOM, others fire the outer button's click when the inner one is pressed.
2. **A11y regression**: screen readers will not announce the X button as a separate control. Voice Control / Switch Control users will struggle to focus the inner button.
3. **Click-target conflict**: clicking the chip *body* (not the X) currently fires the outer button's `@click="handleTriggerClick"`, which toggles the popover. The user expects to be able to click a chip to remove it. The X has `@click.stop` to avoid this, but the chip body itself is dead-clickable.

**Suggested fix:** restructure the trigger so the X buttons are not inside the outer button. One option is to render the trigger as a `<div role="combobox">` with keyboard handling moved onto the div, and let chips live as siblings. Another is to render chips as a separate flex row above the popover trigger, and let the trigger button only open/close the popover:

```vue
<div class="relative">
  <div class="flex flex-wrap items-center gap-1.5 px-4 py-2 bg-secondary/30 ...">
    <span v-for="opt in selectedOptions" :key="opt.id" class="chip">
      {{ opt.name }}
      <button type="button" @click.stop="toggleOption(opt.id)" :aria-label="`Remover ${opt.name}`">×</button>
    </span>
    <button type="button" @click="handleTriggerClick" class="...">Selecionar...</button>
  </div>
  <p v-if="error" class="mt-1 text-sm text-red-500">{{ error }}</p>
  <div v-if="popoverOpen" role="listbox" ...>...</div>
</div>
```

## Triage

- Decision: `VALID`
- Root cause: The trigger is a `<button>` (line 112-129) that contains chip spans, each of which has its own remove `<button>` (lines 137-147). Nesting interactive content inside a `<button>` violates the HTML Living Standard and degrades screen-reader and switch-control behavior.
- Fix approach:
  - Restructure the trigger as a `<div role="combobox">` that holds two siblings:
    1. Chips rendered as `<span>` containers with their own `<button>` for removal.
    2. A separate "open popover" affordance — either an inline `<button>` placeholder text when no chips are selected, or a click target on the div itself with explicit keyboard handling.
  - Move the existing keyboard handling (`@keydown` for Esc/Enter/Arrow keys) onto the `<div role="combobox">` and ensure `tabindex="0"` so it remains focusable.
  - Preserve all current ARIA attributes (`aria-haspopup`, `aria-expanded`, `aria-invalid`, `aria-activedescendant`).
  - Make sure clicking a chip body does not trigger the popover toggle (event was a side-effect of nesting); keep `@click.stop` on chip remove button.
- Notes: This rewrite preserves the public API of the component (`modelValue`, `options`, `placeholder`, `error`, `disabled`) and the visual layout, so no consumer changes are required.
