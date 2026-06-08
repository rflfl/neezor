# Task Memory: task_01.md

## Objective Snapshot
Refactor Customers.vue from Inertia `useForm` to inline `reactive()` + `useApi`. Complete. All subtasks done.

## Important Decisions
- `reactive()` form works fine with v-model bindings (same as `useForm`)
- `Object.assign(form, initialState)` resets correctly; `errors.value = {}` must be called alongside
- `loading.value = true/false` for both save and delete operations
- `disabled:opacity-50` added to submit button for visual feedback when loading
- API calls use no `/api` prefix (per `useApi` composable contract)
- `errors` ref is declared and populated on 422 but no template block needed (original had none)

## Learnings
- `useApi.delete` is accessed via `api.delete` (not `api.del`)
- The `react` name is `reactive` from `vue` package
- Full test suite (353 PHPUnit) passes with build after refactor
- No frontend test infrastructure exists; existing PHPUnit tests cover API contract

## Files / Surfaces
- Modified: `resources/js/Pages/Customers.vue` (262 lines → unchanged length, only pattern changed)
- Read-only: `resources/js/composables/useApi.ts`, `resources/js/composables/useMask.js`
- Read-only: PRD docs under `.compozy/tasks/standardize-crud-form-submissions/`

## Errors / Corrections
None.

## Ready for Next Run
Yes. Diff is clean, ready for manual review and commit.
