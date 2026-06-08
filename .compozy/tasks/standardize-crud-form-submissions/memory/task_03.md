# Task Memory: task_03.md

Keep only task-local execution context here. Do not duplicate facts that are obvious from the repository, task file, PRD documents, or git history.

## Objective Snapshot
Refactor Packages.vue (Wave 1): Replace `useForm` with `reactive()` + `useApi` for both templateForm and sellForm.

## Important Decisions
- Shared `loading` ref for both forms (only one modal open at a time — safe).
- Separate `templateErrors`/`sellErrors` refs to keep error state per-form.
- Error block condition changed from `v-if="form.errors"` (always truthy with `{}`) to `v-if="Object.keys(errors).length"` (ADR-003 pattern).

## Learnings
- `Object.assign(sellForm, sellInitialState)` already restores `payment_method: 'pix'` — no need for manual re-set.
- Two-form page fits the same pattern cleanly with separate initialState/errors.

## Files / Surfaces
- `resources/js/Pages/Packages.vue` — refactored

## Errors / Corrections
None.

## Ready for Next Run
Yes. Task 04 (MyData.vue) is next.
