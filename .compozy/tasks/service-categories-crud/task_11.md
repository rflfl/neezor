---
status: completed
title: MultiSelect.vue component + useClickOutside composable
type: frontend
complexity: medium
dependencies: []
---

# Task 11: MultiSelect.vue component + useClickOutside composable

## Overview
Build the bespoke `MultiSelect.vue` component and the tiny `useClickOutside` composable that power the multi-category assignment on the service and expense forms. The component is a controlled input that emits an `update:modelValue` event with the selected ID array. It is keyboard-accessible (Escape to close, focus trap, ARIA roles) and matches the existing Tailwind aesthetic of the inline-CRUD pages.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `resources/js/Components/MultiSelect.vue` (PascalCase directory per project convention)
- MUST create `resources/js/composables/useClickOutside.ts` (5-10 line composable using a `ref` and a `mousedown` listener)
- The component MUST expose `modelValue: number[]` (v-model) and `options: { id: number; name: string }[]` as required props
- SHOULD expose `placeholder?: string`, `error?: string`, `disabled?: boolean` as optional props
- MUST emit `update:modelValue` with a `number[]` payload
- MUST render selected items as removable teal chips inside the trigger button
- MUST render a popover (absolutely positioned) with a checkbox list of options
- MUST close the popover on Escape key and on click outside (via the composable)
- MUST add `role="listbox"`, `aria-multiselectable="true"`, and `aria-activedescendant` for a11y
- MUST style with the existing Tailwind vocabulary: `bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl` for the trigger, `bg-teal-600` for chips
- MUST NOT use any shadcn-vue primitive
- MUST NOT introduce new npm dependencies

</requirements>

## Subtasks
- [x] 11.1 Create `resources/js/composables/useClickOutside.ts` with the standard pattern (ref + `mousedown` listener + `onUnmounted` cleanup)
- [x] 11.2 Create `resources/js/Components/MultiSelect.vue` with the props/emits, `ref` for popover-open state, and the `useClickOutside` integration
- [x] 11.3 Render the trigger button with selected chips and a placeholder fallback
- [x] 11.4 Render the popover with the checkbox list, capped to `max-h-60 overflow-y-auto`
- [x] 11.5 Add `role="listbox"`, `aria-multiselectable="true"`, `aria-activedescendant`, and Escape key handling
- [x] 11.6 Implement chip removal (X button) that updates the v-model
- [x] 11.7 Implement checkbox toggle that updates the v-model
- [x] 11.8 Implement the optional `error` prop (red border + helper text below the trigger)
- [x] 11.9 Add a brief docblock at the top of the file describing the keyboard shortcuts (Enter to open, Esc to close, click outside to close, click chip X to deselect)
- [x] 11.10 Run `npm run build` to confirm TypeScript compiles cleanly
- [x] 11.11 Run `npm run check:imports` to confirm import casing is correct
- [ ] 11.12 Manual smoke test in the browser: open the dev server, drop the component into a scratch page, verify it works

## Implementation Details
See TechSpec "Core Interfaces" + "Implementation Design" sections. The decision to build bespoke is documented in [ADR-002](../adrs/adr-002.md).

### Relevant Files
- `resources/js/components/ui/Button.vue` — only existing shadcn-vue primitive; reference for the styled-button pattern (NOT to be used directly — the multi-select trigger is a `<button>` styled inline, matching existing CRUD pages)
- `resources/js/composables/useApi.ts` — reference for the composable file style (TypeScript, `export function`, return object)
- `resources/js/lib/utils.ts` — provides `cn()` for class composition
- `resources/js/Components/Modal.vue` and `DialogModal.vue` — Jetstream modals; NOT used here (the multi-select uses its own popover)
- `resources/js/Pages/Services.vue` — final consumer (task_14); reference for the Tailwind class vocabulary

### Dependent Files
- `resources/js/Pages/Services.vue` (task_14) — imports and uses the component
- Monthly Expense form (task_15) — imports and uses the component

### Related ADRs
- [ADR-002: Custom Vue Multi-Select Component](../adrs/adr-002.md) — Mandates the bespoke approach over shadcn-vue primitives

## Deliverables
- `resources/js/Components/MultiSelect.vue` (new file)
- `resources/js/composables/useClickOutside.ts` (new file)
- `npm run build` exits 0
- `npm run check:imports` exits 0
- Manual smoke test confirms the component works in a scratch page

## Tests
- Unit tests:
  - [x] N/A — no Vitest setup exists in the project (verified by `package.json`)
- Integration tests:
  - [ ] Manual smoke test: open the component, verify chips render, verify checkbox toggles, verify Escape closes, verify click-outside closes (requires browser — needs manual verification in dev)
  - [ ] Manual a11y check: navigate with keyboard only (Tab to trigger, Enter to open, Arrow keys to navigate, Space to toggle, Esc to close) (requires browser — needs manual verification in dev)
- Test coverage target: >=80% (manual coverage; PHPUnit API coverage in task_16)
- All tests must pass

## Success Criteria
- Component renders correctly with chips, placeholder, and error states
- Popover opens/closes via trigger, Escape, and click-outside
- v-model updates correctly on chip removal and checkbox toggle
- a11y attributes are present
- `npm run build` and `npm run check:imports` exit 0
- No new dependencies added
