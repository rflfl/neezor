---
provider: manual
pr:
round: 1
round_created_at: 2026-06-08T02:59:32Z
status: resolved
file: resources/js/Components/MultiSelect.vue
line: 1
severity: medium
author: claude-code
provider_ref:
---

# Issue 006: Raw JSDoc block-comment at top of MultiSelect.vue SFC

## Review Comment

`resources/js/Components/MultiSelect.vue` opens with a raw JSDoc block comment (lines 1-11) **outside** any `<template>`, `<script>`, or `<style>` block:

```js
/**
 * MultiSelect.vue — Custom multi-select component with chips and popover.
 * ...
 */
<script setup lang="ts">
```

Vue 3 SFC syntax only recognizes `<template>`, `<script>`, and `<style>` as top-level blocks. Content outside these blocks is non-standard. The Vite `vite-plugin-vue` compiler silently drops the comment (the production build does not include the documentation), but the source file is non-conformant and linters that understand SFC structure (e.g. `eslint-plugin-vue`) will flag it. Future Vue tooling that strictly enforces SFC shape may refuse to parse the file.

**Suggested fix:** move the documentation inside the `<script setup>` block as a JSDoc comment on the component default export, or simply delete it (the file is short and the props/options are self-describing):

```vue
<script setup lang="ts">
/**
 * MultiSelect.vue — Custom multi-select component with chips and popover.
 *
 * Keyboard shortcuts:
 *   Enter       — Open the popover
 *   Esc         — Close the popover
 *   ...
 */
import { ref, computed } from 'vue';
// ...
</script>
```

## Triage

- Decision: `VALID`
- Root cause: The file opens with a JSDoc block (lines 1-11) outside any `<template>`, `<script>`, or `<style>` block. Vue SFC spec only recognizes those three top-level blocks; out-of-block content is non-conformant and will trip strict tools like `eslint-plugin-vue`.
- Fix approach: Move the JSDoc comment inside the `<script setup lang="ts">` block so it documents the component without violating the SFC layout.
- Notes: Combined with issue 005's restructuring, the script block will house the docblock and the component logic together.
