---
provider: manual
pr:
round: 2
round_created_at: 2026-06-08T03:37:44Z
status: resolved
file: resources/js/Components/MultiSelect.vue
line: 121
severity: medium
author: claude-code
provider_ref:
---

# Issue 007: Combobox is missing `aria-controls`, listbox lacks `id` and accessible name

## Review Comment

After round 1 / issue 005 restructured the trigger to a `<div role="combobox">`, the WAI-ARIA combobox pattern still has three gaps that screen-reader users hit:

`resources/js/Components/MultiSelect.vue` lines 121-140 (combobox trigger):

```vue
<div
  ref="triggerRef"
  role="combobox"
  :tabindex="disabled ? -1 : 0"
  :aria-haspopup="'listbox'"
  :aria-expanded="popoverOpen"
  :aria-invalid="!!error"
  :aria-disabled="disabled"
  :aria-activedescendant="activeDescendantId"
  ...
>
```

1. **Missing `aria-controls`** that points to the listbox `id`. The WAI-ARIA combobox spec requires the trigger to declare which listbox it controls so AT can announce the relationship.
2. **The listbox has no `id`** (lines 165-170). Even if we add `aria-controls`, there's no element to point to.
3. **The combobox has no accessible name.** The trigger is a `<div>` with no `aria-label`, no `aria-labelledby`, and no visible `<label for=…>` association. Screen readers announce "combobox, expanded" with no context. Consumers (`Services.vue:213`, `Reports.vue:388`) DO render a visible `<label>` immediately above the component (`Categorias`), but that label is not programmatically associated.

**Suggested fix:** add a stable id to the listbox, wire `aria-controls` on the trigger, and expose an `aria-label` prop (default falls back to `placeholder`):

```vue
<script setup lang="ts">
import { useId } from 'vue';
// …
interface Props {
  modelValue: number[];
  options: Option[];
  placeholder?: string;
  error?: string;
  disabled?: boolean;
  ariaLabel?: string;
  ariaLabelledby?: string;
}
const listboxId = useId();
</script>

<template>
  <div
    role="combobox"
    :aria-controls="listboxId"
    :aria-label="ariaLabel ?? placeholder"
    :aria-labelledby="ariaLabelledby"
    …
  >
  …
  <div :id="listboxId" v-if="popoverOpen" role="listbox" …>
```

In `Services.vue` and `Reports.vue` consumers, give each label an `id` and pass it:

```vue
<label id="svc-cat-label" class="...">Categorias</label>
<MultiSelect aria-labelledby="svc-cat-label" v-model="form.category_ids" :options="..." />
```

This is part of the ADR-002 a11y commitment ("`role=listbox`, `aria-multiselectable`, focus management, Escape-to-close, keyboard arrow nav") that documents the bespoke component must reach combobox-pattern parity.

## Triage

- Decision: `VALID`
- Root cause: `MultiSelect.vue` rendered a `<div role="combobox">` with `aria-haspopup="listbox"`, `aria-expanded`, `aria-activedescendant`, and `aria-invalid` — but no `aria-controls` to identify the listbox, no `id` on the listbox itself, and no accessible name on the combobox (no `aria-label`, no `aria-labelledby`, and no `for=` link to the visible label).
- Fix approach:
  1. Added `listboxId = useId()` in `MultiSelect.vue` and bound it to `:id` on the listbox `<div>`, and to `:aria-controls` on the combobox trigger.
  2. Added optional props `ariaLabel?: string` and `ariaLabelledby?: string` to `MultiSelect.vue` and bound them to the combobox trigger. Both default to `undefined` so existing callers keep working.
  3. Updated the two consumers:
     - `resources/js/Pages/Services.vue` line 217: gave the label `id="service-category-label"` and passed `:aria-labelledby="service-category-label"`.
     - `resources/js/Pages/Reports.vue` line 394: gave the label `id="expense-category-label"` and passed `:aria-labelledby="expense-category-label"`.
- Verification: `npm run build` ✓, `npm run check:imports` ✓ (78 files, all casing match). No existing test files for MultiSelect component, so a unit test is out of scope (no test scaffold exists for the component).
- Notes: Chose `aria-labelledby` over `aria-label` because the page already renders a visible "Categorias" `<label>` — the WAI-ARIA combobox pattern prefers reusing the visible label as the accessible name.
