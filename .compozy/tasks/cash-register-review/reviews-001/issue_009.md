---
provider: manual
pr:
round: 1
round_created_at: 2026-06-15T16:00:04Z
status: resolved
file: .compozy/tasks/cash-register-review/task_02.md
line: 82
severity: low
author: claude-code
provider_ref:
---

# Issue 009: `task_02.md` misleading "extends" wording for test addition

## Review Comment

`task_02.md` Tests section (line 82) describes the new test `test_closes_a_cash_register_audit_log_present` as: "extends the existing `test_closes_a_cash_register` to assert the log line is present (regression for the log emission not being silently removed)".

PHPUnit does not support test inheritance / extension across test methods. The implementer will either (a) add the assertion to the existing `test_closes_a_cash_register` test (in which case the new test name is wrong — there is no new test), or (b) create a new test method with the new name (in which case the existing test is unchanged and the regression is unverified for the old test path).

Fix: rewrite the description to either "adds an assertion to the existing `test_closes_a_cash_register` test" (and drop the new test name) or "creates a new test method `test_closes_a_cash_register_audit_log_present` that closes a current-day register without a note and asserts the log line is emitted" (and drop the "extends" language).

## Triage

- Decision: `VALID`
- Notes: The wording "extends the existing test_closes_a_cash_register" is misleading — PHPUnit does not support test method inheritance/extension. This is a task description file, not production code. Fix: reword line 82 to say "creates a new test method ... that closes a current-day register without a note and asserts the log line is emitted", dropping the "extends" language entirely (option 2 from the review comment). This preserves the distinct test method name used as a regression guard while fixing the misleading description.
