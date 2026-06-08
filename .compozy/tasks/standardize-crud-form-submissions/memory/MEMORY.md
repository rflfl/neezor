# Workflow Memory

## Current State
Standardization initiative complete. Task 14 (final verification) PASS: 353/353 PHPUnit (4 skipped), npm build exit 0, npm check:imports exit 0, zero useForm in all 11 CRUD pages. 14 non-CRUD pages retain legitimate useForm (Auth/Profile/Settings/API). Initiative closed — ready for code review / merge.

## Shared Decisions
(Inline pattern per ADR-002 confirmed viable — no abstraction needed.)
Task 07 (Professionals.vue) is the Wave 2 reference page — confirmed pattern: `reactive()` + `useApi`, `Object.assign(form, initialState)` for reset, `Object.keys(errors).length` for template check, `loading.value = true/false` wrapping save.

## Shared Learnings
- Customers.vue had no `form.errors` template block → no errors block added post-refactor. Other Wave 1 pages may differ.
- `api.delete` works via `api.delete(url)` — no second argument for data.
- Packages.vue has two forms both with error blocks → both preserved using separate `templateErrors`/`sellErrors` refs and `Object.keys(errors).length` check.
- MyData.vue uses per-field errors with `errors.field?.[0]` for display (ADR-003 array format).
- ConsentRequired.vue was the lightest refactor: only `router.post` → `api.post` + unused `Link` import removed. Page had no `useForm`.
- CashRegister.vue uses per-field errors like MyData.vue: `errors.field?.[0]` pattern.
- CashRegister.vue has single `form` shared by two modals (open/close) — both use same `initialState` + `Object.assign(form, initialState)` reset.

## Shared Learnings
- Test suite has grown to 353 passed (1006 assertions), up from the 97 documented in the PRD. All Wave 2 verification should expect the current count, not the original 97.
- 4 Jetstream API token tests are skipped by design — not regressions.
- Test class names: Task spec names (e.g. `CashTransactionApiTest`) may differ from actual test class names (`CashTransactionTest`). Use `--filter='Transaction'` or glob the class name to find the right filter.

## Open Risks
None new.

## Handoffs
Wave 1 verification complete. All 5 pages confirmed clean: no `useForm`, no `form.post/put/delete`, all using `reactive()` + `useApi` pattern. Test suite 353/353 passed (4 skipped expected). `npm run build` and `npm run check:imports` exit 0. Wave 1 is ready — proceed to Wave 2 (task_07: Professionals.vue).
