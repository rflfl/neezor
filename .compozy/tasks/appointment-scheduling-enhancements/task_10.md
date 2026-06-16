---
status: pending
title: Run full test suite, Vue import check, and verify no regressions
type: chore
complexity: low
dependencies:
  - task_01
  - task_02
  - task_03
  - task_04
  - task_05
  - task_06
  - task_07
  - task_08
  - task_09
---

# Task 10: Run full test suite, Vue import check, and verify no regressions

## Overview
Final verification task: runs the full backend test suite, the Vue import check, and a manual end-to-end smoke test of the agenda page at multiple viewport sizes. Confirms no regressions to the existing 97 tests and that the new feature works end-to-end.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST run `composer run test` (or `php artisan test`) and confirm all tests pass with 0 failures.
- MUST run `npm run check:imports` and confirm 0 errors.
- MUST run `npm run build` and confirm 0 errors and 0 warnings.
- MUST manually smoke-test the new-appointment form for a single service (no package) at 375px, 768px, 1024px, 1280px viewports.
- MUST manually smoke-test the new-appointment form for a 4-session package at 375px, 768px, 1024px, 1280px viewports.
- MUST manually verify the session badge updates correctly after a reschedule.
- MUST manually verify the conflict badge appears for an auto-scheduled session that lands on a conflict.
- MUST verify that the legacy `packageSuggestion` post-create modal still works for single appointments.
- MUST update `docs/technical/CHANGELOG.md` with a one-line entry for the v0.4.0 feature.

## Subtasks
- [ ] 10.1 Run `composer run test` and capture the output
- [ ] 10.2 Run `npm run check:imports` and capture the output
- [ ] 10.3 Run `npm run build` and capture the output
- [ ] 10.4 Manual smoke test: single service at 375 / 768 / 1024 / 1280 px
- [ ] 10.5 Manual smoke test: 4-session package at 375 / 768 / 1024 / 1280 px
- [ ] 10.6 Manual smoke test: reschedule updates the session badge
- [ ] 10.7 Manual smoke test: conflict badge appears and disappears correctly
- [ ] 10.8 Update `docs/technical/CHANGELOG.md` with a v0.4.0 entry

## Implementation Details
No code changes beyond the CHANGELOG update. The test command is `composer run test` per the AGENTS.md "Setup" section. The import check and build are part of the standard frontend workflow. The CHANGELOG follows the existing format (read the file first to copy the style).

### Relevant Files
- `docs/technical/CHANGELOG.md` — Add a v0.4.0 entry.
- `phpunit.xml` — Unchanged.
- `package.json` — Unchanged.

### Dependent Files
- All 9 previous task files — Their success criteria must be met before this task can complete.

## Deliverables
- Test suite output: `Tests: X, Assertions: Y` with all green.
- `npm run check:imports` output: 0 errors.
- `npm run build` output: 0 warnings, 0 errors.
- Manual smoke-test checklist signed off.
- `docs/technical/CHANGELOG.md` updated with a v0.4.0 entry.
- Unit tests with 80%+ coverage **(REQUIRED)** — applies to the test suite as a whole; this task ensures it.

## Tests
- Unit tests:
  - [ ] `composer run test` exits 0 (full suite, including the 6 new test files from tasks 01, 03, 04)
  - [ ] `php artisan test --filter=AppointmentSeriesTest` exits 0
  - [ ] `php artisan test --filter=AppointmentSessionNumberTest` exits 0
  - [ ] `php artisan test --filter=AppointmentApiTest` exits 0
  - [ ] `php artisan test --filter=ServicePackagePurchaseControllerTest` exits 0
- Integration tests:
  - [ ] `npm run check:imports` exits 0
  - [ ] `npm run build` exits 0
  - [ ] End-to-end manual test: `/agenda` page loads at 1280px with no console errors
  - [ ] End-to-end manual test: creating a 4-session package via the new toggle creates 4 cards with correct session badges
  - [ ] End-to-end manual test: rescheduling session 2 to a later date updates the badge ordering on next page load
- Test coverage target: >=80% for the new code paths (verified by the suite's coverage report)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% for the new code paths
- 0 lint warnings, 0 build warnings
- 0 regressions to the existing 97 tests
- CHANGELOG updated
- Manual smoke test signed off
