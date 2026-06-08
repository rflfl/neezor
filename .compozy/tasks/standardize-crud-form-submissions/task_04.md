---
status: completed
title: Refactor MyData.vue (Wave 1)
type: refactor
complexity: medium
dependencies: []
---

# Task 04: Refactor MyData.vue (Wave 1)

## Overview
Replace Inertia `useForm` with inline `reactive()` form state and `useApi` for HTTP calls in `MyData.vue`. This page is the only one of the 11 that uses `form.processing` to disable the submit button (line 199), and it also uses raw `fetch` for the initial data load and PDF export (lines 37–42, 87–92). Only the `useForm`-based update path is in scope; the `fetch` calls remain unchanged.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST remove the `useForm` import from `@inertiajs/vue3` (the `router` import is currently unused and may also be removed)
- MUST declare `const form = reactive({...})` with all current fields: name, email, phone, document
- MUST declare `const initialState = {...}` matching the same fields
- MUST declare `const errors = ref<Record<string, string[]>>({})` and `const loading = ref(false)`
- MUST replace `form.put('/api/my-data', { preserveScroll: true }, { onSuccess: ... })` with `loading.value = true; try { await api.put('/my-data', { ...form }); } finally { loading.value = false; }`
- MUST populate `errors.value = e.response?.data?.errors || {}` on 422 responses
- MUST keep the `cancelEditing()` function (lines 62–66) which manually restores fields — refactor to use `Object.assign(form, initialState); errors.value = {}` for consistency
- MUST replace `form.processing` (line 199) with `loading` in the submit button `:disabled` binding
- MUST keep the per-field error rendering (lines 160, 171, 182, 193) but point to the new `errors` ref
- MUST NOT change the raw `fetch` calls (lines 37–42, 87–92) — they are out of scope
- MUST NOT change the visible UI/UX
- SHOULD verify that `preserveScroll: true` behavior is no longer needed (since `useApi.put` does not use Inertia navigation; scroll position is naturally preserved)
</requirements>

## Subtasks
- [x] 04.1 Replace `useForm` import in the script block (remove `router` if not used elsewhere)
- [x] 04.2 Convert `useForm({...})` to `reactive({...initialState})` with separate `initialState` const
- [x] 04.3 Add `errors = ref({})` and `loading = ref(false)` declarations
- [x] 04.4 Rewrite the update function to use `api.put('/my-data', { ...form })` with try/catch/finally and `errors.value` mapping
- [x] 04.5 Refactor `cancelEditing()` to use `Object.assign(form, initialState); errors.value = {}` instead of manual field restoration
- [x] 04.6 Replace `form.processing` with `loading` in the template submit button binding
- [x] 04.7 Update the per-field error template blocks (lines 160, 171, 182, 193) to use `errors` instead of `form.errors`
- [x] 04.8 Verify the raw `fetch` calls for initial load and PDF export are unchanged
- [x] 04.9 Run `npm run build` and `npm run check:imports`

## Implementation Details
See TechSpec "Development Sequencing" → "Build Order" → "Wave 1.4" and the `form.processing` → `loading` discussion in [ADR-002](../adrs/adr-002.md) § "Implementation Notes" step 10.

### Relevant Files
- `resources/js/Pages/MyData.vue` — single target file (286 lines)
- `resources/js/composables/useApi.ts` — HTTP layer (read-only)

### Dependent Files
- `routes/api.php` — defines `/api/my-data` route (read-only)
- `app/Http/Controllers/Api/MyDataController.php` — backend controller (read-only)

### Related ADRs
- [ADR-001: Form Submission Pattern Standardization](../adrs/adr-001.md) — Mandates the `reactive()` + `useApi` pattern
- [ADR-002: Form State Pattern — Inline `reactive()` Without Abstraction](../adrs/adr-002.md) — Per-page checklist; pay special attention to step 10 (`form.processing` replacement)
- [ADR-003: Error Feedback — Inline `errors` Ref Without Notification System](../adrs/adr-003.md) — Error mapping pattern

## Deliverables
- `resources/js/Pages/MyData.vue` refactored to use `reactive()` + `useApi`
- `useForm` import removed; `router` import removed (if confirmed unused)
- Update flow working without Inertia errors
- Submit button disabled state working via `loading` ref
- Per-field validation errors rendering correctly
- Raw `fetch` calls for initial load and PDF export preserved
- Manual smoke test of the update flow
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A: no frontend test infrastructure
- Integration tests for [feature] **(REQUIRED)** — verify the existing MyData API test (if any) still passes; if no specific test exists, the broader API regression test suite covers it

## Tests
- Unit tests:
  - [x] N/A — no frontend test framework
- Integration tests:
  - [x] `composer run test` → 353/353 passing (1006 assertions)
  - [x] `npm run build` → exits 0
  - [x] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] Open MyData page → initial data loads via raw `fetch` (unchanged)
  - [ ] Click "Editar" → form fields become editable
  - [ ] Modify a field, click "Salvar" → form becomes read-only, data persisted (verify via reload)
  - [ ] Verify submit button is disabled while the request is in flight
  - [ ] Click "Cancelar" → form fields revert to their loaded values
  - [ ] Submit with invalid email → per-field error appears under the email input
  - [ ] Click "Exportar" → PDF download triggers via raw `fetch` (unchanged)
- Test coverage target: >=80% (PHPUnit API coverage)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (PHPUnit)
- `grep "useForm" resources/js/Pages/MyData.vue` returns no matches
- `npm run build` exits 0
- No new files added
- `form.processing` is no longer referenced anywhere in the file
