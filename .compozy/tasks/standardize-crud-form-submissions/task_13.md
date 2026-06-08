---
status: pending
title: Verify Wave 2 — Standardization wave
type: chore
complexity: low
dependencies:
  - task_07
  - task_08
  - task_09
  - task_10
  - task_11
  - task_12
---

# Task 13: Verify Wave 2 — Standardization wave

## Overview
Run the full test suite, build the frontend, and confirm that the 6 Wave 2 pages (Professionals, Appointments, CashTransactions, CashRegister, DailyEntries, Reports) have been successfully standardized on `reactive()` + `useApi` with no residual `useForm` dependency. This is the gate before the final verification task.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST run `composer run test` and confirm 97/97 tests pass
- MUST run `npm run build` and confirm it exits 0
- MUST run `npm run check:imports` and confirm it exits 0
- MUST verify that `grep "useForm" resources/js/Pages/{Professionals,Appointments,CashTransactions,CashRegister,DailyEntries,Reports}.vue` returns no matches in any of the 6 files
- MUST verify that `grep "form\.setError\|form\.data()" resources/js/Pages/{Professionals,Appointments,CashTransactions,CashRegister,DailyEntries,Reports}.vue` returns no matches (no residual Inertia form API calls)
- MUST perform a manual smoke test of the create flow in each of the 6 refactored pages
- MUST verify that the `package_suggestion` flow still works in both Appointments and DailyEntries
- MUST NOT make any code changes in this task — only verification
- SHOULD document any failures found and link them to the specific task that needs a fix
</requirements>

## Subtasks
- [ ] 13.1 Run `composer run test` and capture the output
- [ ] 13.2 Run `php artisan test --filter='AppointmentApiTest|DailyEntryApiTest|CashTransactionApiTest|CashRegisterApiTest|MonthlyExpenseApiTest'` for targeted API coverage
- [ ] 13.3 Run `npm run build` and capture the output
- [ ] 13.4 Run `npm run check:imports` and capture the output
- [ ] 13.5 Run `grep "useForm" resources/js/Pages/Professionals.vue resources/js/Pages/Appointments.vue resources/js/Pages/CashTransactions.vue resources/js/Pages/CashRegister.vue resources/js/Pages/DailyEntries.vue resources/js/Pages/Reports.vue` and confirm no matches
- [ ] 13.6 Run `grep -E "form\.(setError|data|isDirty|wasSuccessful|processing)" resources/js/Pages/Professionals.vue resources/js/Pages/Appointments.vue resources/js/Pages/CashTransactions.vue resources/js/Pages/CashRegister.vue resources/js/Pages/DailyEntries.vue resources/js/Pages/Reports.vue` and confirm no matches
- [ ] 13.7 Manually smoke test CRUD in Professionals page
- [ ] 13.8 Manually smoke test CRUD + status updates + package suggestion in Appointments page
- [ ] 13.9 Manually smoke test CRUD for all 4 transaction types in CashTransactions page
- [ ] 13.10 Manually smoke test open and close flows in CashRegister page
- [ ] 13.11 Manually smoke test CRUD + package suggestion in DailyEntries page
- [ ] 13.12 Manually smoke test expense CRUD in Reports page
- [ ] 13.13 Document verification results in a brief summary (or block the wave if failures are found)

## Implementation Details
This task has no implementation work — it is a verification gate. See TechSpec "Development Sequencing" → "Build Order" → "Wave 2 verification" (step 2.7) and "Testing Approach" → "Manual smoke tests" for the 7 scenarios per page.

### Relevant Files
- All 6 refactored files:
  - `resources/js/Pages/Professionals.vue`
  - `resources/js/Pages/Appointments.vue`
  - `resources/js/Pages/CashTransactions.vue`
  - `resources/js/Pages/CashRegister.vue`
  - `resources/js/Pages/DailyEntries.vue`
  - `resources/js/Pages/Reports.vue`
- `tests/Feature/Api/` — 26 PHP test files (regression net)
- `phpunit.xml` — test config

### Dependent Files
- None (this task reads but does not modify files)

### Related ADRs
- [ADR-001: Form Submission Pattern Standardization](../adrs/adr-001.md) — Verification confirms the decision is correctly implemented
- [ADR-002: Form State Pattern — Inline `reactive()` Without Abstraction](../adrs/adr-002.md) — Verification confirms the pattern is consistent
- [ADR-003: Error Feedback — Inline `errors` Ref Without Notification System](../adrs/adr-003.md) — Verification confirms error mapping is working

## Deliverables
- A verification report (in the PR description or a markdown comment) listing:
  - `composer run test` output (97/97)
  - `npm run build` output (exit 0)
  - `npm run check:imports` output (exit 0)
  - `grep` outputs (no `useForm`, no `form.setError/data/isDirty/wasSuccessful/processing`)
  - Manual smoke test results for all 6 pages (with explicit confirmation that `package_suggestion` works in both Appointments and DailyEntries)
- If any check fails, a follow-up issue is opened and the wave is NOT closed
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A (verification task)
- Integration tests for [feature] **(REQUIRED)** — covered by running the existing PHPUnit suite

## Tests
- Unit tests:
  - [ ] N/A — verification task
- Integration tests:
  - [ ] `composer run test` → 97/97 passing
  - [ ] `php artisan test --filter='AppointmentApiTest|DailyEntryApiTest|CashTransactionApiTest|CashRegisterApiTest|MonthlyExpenseApiTest'` → 100% passing
  - [ ] `npm run build` → exits 0
  - [ ] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] Professionals: create, update, delete (3 actions)
  - [ ] Appointments: create, update, status change (confirm/iniciar/finalizar), delete, package suggestion (5+ actions)
  - [ ] CashTransactions: create, update, delete for all 4 types (entrada/saida/sangria/suprimento) (12+ actions)
  - [ ] CashRegister: open, close (2 actions)
  - [ ] DailyEntries: create, update, delete, package suggestion (4+ actions)
  - [ ] Reports: expense create, update, delete (3 actions)
- Test coverage target: >=80% (PHPUnit API coverage, unchanged)
- All tests must pass

## Success Criteria
- All tests passing (97/97 PHPUnit)
- All 6 pages verified free of `useForm` residue
- `npm run build` and `npm run check:imports` exit 0
- All manual smoke tests pass (including the `package_suggestion` flows in Appointments and DailyEntries)
- Wave 2 closed and ready for final verification (Task 14)
