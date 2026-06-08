---
status: completed
title: Refactor Appointments.vue (Wave 2)
type: refactor
complexity: medium
dependencies:
  - task_07
---

# Task 08: Refactor Appointments.vue (Wave 2)

## Overview
Drop the residual `useForm` dependency from `Appointments.vue` and use plain `reactive()` for form state, `ref({})` for errors, and `ref(false)` for loading. The HTTP layer is already correct, but this page has special post-save behavior (the `package_suggestion` modal that pops up if the API response includes a suggestion) that must be preserved verbatim.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST remove the `useForm` import from `@inertiajs/vue3`
- MUST convert `useForm({...})` to `reactive({...initialState})` with a separate `initialState` const (fields: customer_id, professional_id, service_id, appointment_date, starts_at)
- MUST declare `const errors = ref<Record<string, string[]>>({})` and `const loading = ref(false)`
- MUST keep all existing `api.*` calls (GET, POST, PUT, PATCH, DELETE) — the HTTP path is already correct
- MUST replace `form.data()` calls (lines 175, 177) with `{ ...form }`
- MUST replace `form.setError(e.response.data.errors)` (line 190) with `errors.value = e.response?.data?.errors || {}`
- MUST replace `form.reset()` calls (lines 158, 168) with `Object.assign(form, initialState); errors.value = {}` AND restore `appointment_date: selectedDate.value, starts_at: '09:00'` (currently set manually at lines 159–160)
- MUST preserve the post-save `package_suggestion` handling (lines 181–187) — read `response.package_suggestion` from the API response, set `pendingAppointmentId.value` and `packageSuggestion.value`, defer the list refresh
- MUST preserve the "use-package" `api.post('/customers/${id}/use-package', ...)` call (line 253) and the `declinePackageUse` flow (lines 266–271)
- MUST update the template error block (lines 482–484) to use `errors` instead of `form.errors`
- MUST bind `:disabled="loading"` on the submit button
- MUST NOT change the visible UI/UX (calendar, day view, modals)
</requirements>

## Subtasks
- [x] 08.1 Remove `useForm` import from `@inertiajs/vue3`
- [x] 08.2 Convert `useForm({...})` to `reactive({...initialState})` with separate `initialState` const
- [x] 08.3 Add `errors = ref({})` and `loading = ref(false)` declarations
- [x] 08.4 Update `saveAppointment()` to use `{ ...form }` and `errors.value` mapping
- [x] 08.5 Verify the `package_suggestion` post-save handling is preserved (lines 181–187) — no functional change, just confirm it still reads `response.package_suggestion`
- [x] 08.6 Update `openModal(null)` and `closeModal()` to use `Object.assign(form, initialState); errors.value = {}` and restore the date/time defaults
- [x] 08.7 Update the template error block (lines 482–484) from `form.errors` to `errors`
- [x] 08.8 Add `:disabled="loading"` to the submit button
- [x] 08.9 Run `npm run build` and `npm run check:imports`

## Implementation Details
See TechSpec "Development Sequencing" → "Build Order" → "Wave 2.2". The `package_suggestion` flow is documented in TechSpec "Impact Analysis" → Risks. Reference pattern: [ADR-002](../adrs/adr-002.md) § "Implementation Notes".

### Relevant Files
- `resources/js/Pages/Appointments.vue` — single target file (529 lines)
- `resources/js/composables/useApi.ts` — HTTP layer (read-only; also exports `localDateStr`)

### Dependent Files
- `routes/api.php` — defines `/api/appointments`, `/api/customers`, `/api/professionals`, `/api/services`, `/api/customers/{id}/use-package` routes (read-only)
- `app/Http/Controllers/Api/AppointmentController.php` and related controllers (read-only)

### Related ADRs
- [ADR-001: Form Submission Pattern Standardization](../adrs/adr-001.md) — Mandates the `reactive()` + `useApi` pattern
- [ADR-002: Form State Pattern — Inline `reactive()` Without Abstraction](../adrs/adr-002.md) — Per-page checklist for the refactor
- [ADR-003: Error Feedback — Inline `errors` Ref Without Notification System](../adrs/adr-003.md) — Error mapping pattern in catch block

## Deliverables
- `resources/js/Pages/Appointments.vue` refactored to use `reactive()` + `useApi`
- `useForm` import removed
- All four CRUD operations continue to work
- Status update flow (`api.patch`) continues to work
- `package_suggestion` post-save modal still triggers when the API returns a suggestion
- "Use 1 session" / "Não, obrigado" package-suggestion actions still work
- Calendar and day view unchanged
- Manual smoke test of CRUD + package-suggestion flow
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A: no frontend test infrastructure
- Integration tests for [feature] **(REQUIRED)** — covered by `tests/Feature/Api/AppointmentApiTest.php`

## Tests
- Unit tests:
  - [x] N/A — no frontend test framework
- Integration tests:
  - [x] `php artisan test --filter=AppointmentApiTest` → 100% passing
  - [x] `composer run test` → 353/353 passing (4 skipped expected)
  - [x] `npm run build` → exits 0
  - [x] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] Open Appointments page → calendar shows current month, day view shows today's appointments
  - [ ] Click "Novo Agendamento", fill all fields, submit → modal closes, appointment appears in day list
  - [ ] Edit an appointment, change time, submit → list updates
  - [ ] Click "Confirmar" on a scheduled appointment → status changes
  - [ ] Click "Iniciar" on a confirmed appointment → status changes
  - [ ] Click "Finalizar" on an in-progress appointment → status changes
  - [ ] Delete an appointment, confirm dialog → appointment removed
  - [ ] Create an appointment for a customer who has an active package → `package_suggestion` modal appears, click "Usar 1 sessão" → package session is consumed
  - [ ] Click "Não, obrigado" on the package suggestion → modal closes, appointment still created
  - [ ] Verify `appointment_date` resets to `selectedDate.value` and `starts_at` resets to `'09:00'` after each create/edit
- Test coverage target: >=80% (PHPUnit API coverage)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (PHPUnit)
- `grep "useForm" resources/js/Pages/Appointments.vue` returns no matches
- `npm run build` exits 0
- No new files added
- `package_suggestion` flow still works end-to-end
