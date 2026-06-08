# Task Memory: task_10.md

## Objective Snapshot
Build stale-data cleanup banner component, mount in AppLayout.vue, verify build/tests.

## Important Decisions
- Used `PhWarning` icon instead of `PhWarningCircle` to match existing codebase pattern
- Red color palette (red-50/red-200/red-800) to visually differentiate from the amber stale-state banner
- Modal `:closeable="!isSubmitting"` to prevent user interruption during the bulk-close loop
- Error display keeps modal open on failure; user dismisses with Cancel button

## Learnings
- `DialogModal` accepts `closeable` prop — set to `false` during the loop to disable X/click-outside
- `applyOpenChange` is imported as a standalone function, not a method on the composable return

## Files / Surfaces
- `resources/js/Components/CashRegisterStaleCleanupBanner.vue` — new component
- `resources/js/Layouts/AppLayout.vue` — added import + admin-gated mount

## Errors / Corrections
None.

## Ready for Next Run
Task complete: all subtasks done, build/check:imports/composer run test all pass.
