---
provider: manual
pr:
round: 1
round_created_at: 2026-06-15T16:00:04Z
status: resolved
file: .compozy/tasks/cash-register-review/_techspec.md
line: 0
severity: high
author: claude-code
provider_ref:
---

# Issue 002: PRD F4 (stale-resolution card) has no automated regression test

## Review Comment

The PRD's "Success Metrics" section states: "Test coverage: a regression test exists for each of the five Core Features and passes on every release." Core Feature F4 (the stale-resolution card on `/caixa`) is shipped as `task_06.md` (the card) and `task_10.md` (the page mounting the card). Both tasks ship manual smoke tests only — `task_06.md` Tests section has 3 manual smoke tests, `task_10.md` Tests section has 5 manual smoke tests. There is no PHPUnit, Vitest, or any other automated test runner configured for the Vue layer (`package.json:6-11` has no `test` script per the cash-register-payment-method-report TechSpec precedent).

The TechSpec "Testing Approach" section acknowledges the gap in passing ("No front-end tests are added — the project does not have a Vue test runner set up"). But the PRD's own Phase 1 success criterion requires regression tests for all 5 features, and the TechSpec does not propose any mitigation (e.g., a Cypress/Vitest spike, or an explicit relaxation of the PRD criterion). The current plan cannot satisfy the PRD's stated criterion.

Fix: either (a) add a Task 12 (or extend Task 10) that proposes adding a Vue test runner and writes the F4 regression test in that runner, or (b) explicitly amend the PRD's success criterion to allow manual smoke tests for front-end features where no Vue test runner exists, and document the amendment in the TechSpec "Technical Considerations" section as a known MVP constraint.

## Triage

- Decision: `valid`
- Root Cause: The TechSpec acknowledges the absence of a front-end test runner (line 362) but does not reconcile this with the PRD's Phase 1 success criterion requiring "a regression test exists for each of the five Core Features." Core Feature F4 (stale-resolution card) ships with only manual smoke tests. The TechSpec does not propose any mitigation — neither a runner spike nor an explicit relaxation of the criterion.
- Fix: Amend the TechSpec's "Testing Approach" section to explicitly document that manual smoke tests serve as F4's regression coverage for Phase 1, with a note that this is a known MVP constraint. Add an entry in "Technical Considerations" documenting the gap and the intent to address it when a Vue test runner is introduced.
