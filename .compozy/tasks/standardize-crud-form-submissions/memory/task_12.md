# Task Memory: task_12.md

## Objective Snapshot
Refactor Reports.vue — drop `useForm` for `expenseForm`, use `reactive()` + `useApi` pattern. Only `expenseForm` needed refactoring; read-only sections (KPIs, top services, top professionals) unchanged.

## Important Decisions
- Reused existing `loading` ref (line 12) instead of adding a new one — it's used for both report loading spinner and expense form submit button binding. Since the modal is open during save, the spinner behind it is not visible, so sharing is safe.
- Named the errors ref `errors` (not `expenseErrors`) per task spec, matching ADR-003 pattern.

## Learnings
- Used `Object.assign(expenseForm, expenseInitialState)` for reset, with `errors.value = {}` after.
- `{ ...expenseForm }` spreads the reactive proxy into a plain object for Axios.
- Template error block uses `Object.keys(errors).length` for v-if.

## Files / Surfaces
- `resources/js/Pages/Reports.vue` — single target file, 406 lines

## Errors / Corrections
None.

## Ready for Next Run
