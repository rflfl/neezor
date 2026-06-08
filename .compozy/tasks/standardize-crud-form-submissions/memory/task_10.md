# Task Memory: task_10.md

## Objective Snapshot
Refactor CashRegister.vue from `useForm` to `reactive()` + `useApi` pattern. Unique among the 11 pages: single shared `form` used by TWO modals (open/close) + per-field error rendering.

## Important Decisions
- Per-field errors use `errors.field?.[0]` (array access) matching MyData.vue pattern (ADR-003)
- Close modal errors check `errors.closing_amount?.length || errors.status?.length` for `v-if` to handle empty array
- Kept individual field reads (`form.opening_amount`, `form.closing_amount`, etc.) in API calls (preserved existing pattern)

## Files / Surfaces
- `resources/js/Pages/CashRegister.vue` — refactored

## Ready for Next Run
Task complete. All verifications pass.
