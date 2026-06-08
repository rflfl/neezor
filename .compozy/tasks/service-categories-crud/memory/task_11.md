# Task Memory: task_11.md

## Objective Snapshot
- Build bespoke MultiSelect.vue and useClickOutside.ts composable
- Component is a controlled input with chip display, popover checkbox list, keyboard nav, a11y
- No shadcn-vue primitives, no new deps

## Important Decisions
- `useClickOutside` uses `mousedown` (not `click`) to avoid race with bubbled @click handlers inside the popover
- Checkbox in each option row has `@keydown.stop` (not `@click.stop`) so the parent div's `@click` handler fires normally
- Chip X button has `@click.stop` to prevent the parent trigger button's toggle from firing
- Keyboard: Arrow keys navigate the listbox; Enter/Space toggles the focused option when popover is open; Escape closes

## Learnings
- `@click.stop` on the internal checkbox prevents the parent option div's toggle handler from firing — must NOT use it there. Only needed on chip X button to prevent trigger toggle.
- The `useClickOutside` composable wraps the entire component (`div.relative`) so clicking trigger, chips, or popover options stays within bounds and does not close.

## Files / Surfaces
- Created: `resources/js/composables/useClickOutside.ts`
- Created: `resources/js/Components/MultiSelect.vue`

## Errors / Corrections
- None

## Ready for Next Run
- Build and import checks pass
