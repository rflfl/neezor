---
provider: manual
pr:
round: 1
round_created_at: 2026-06-15T16:00:04Z
status: resolved
file: .compozy/tasks/cash-register-review/task_05.md
line: 36
severity: low
author: claude-code
provider_ref:
---

# Issue 011: Subtask vs Tests count mismatches in `task_05.md` and `task_11.md`

## Review Comment

`task_05.md` has 4 Subtasks (lines 36–40) but 6 manual smoke tests in the Tests section (lines 64–69). The smoke tests cover cases the Subtasks do not enumerate (e.g., smoke test 1 "mount the modal from a scratch page with a `state.open` register" is not in any Subtask).

`task_11.md` has 6 Subtasks (lines 36–43) but 6 manual smoke tests in the Tests section (lines 66–71). These counts match, but smoke test 2 ("with a stale register; navigate to `/dashboard`; confirm the day stats still render correctly") and smoke test 4 ("with no open register; ... 'Novo Lançamento' buttons are disabled") are not in the Subtasks.

A developer following only the Subtasks will not exercise the 6 smoke-test scenarios, defeating their purpose.

Fix: in `task_05.md`, expand Subtask 5.7 to enumerate the 6 manual smoke test cases (or rephrase as "execute the 6 manual smoke tests listed in the Tests section"). In `task_11.md`, expand Subtask 11.6 to enumerate the 6 manual smoke test cases.

## Triage

- Decision: `VALID`
- Notes: Subtask 5.7 says "Manually verify the modal in the dev environment" without enumerating the 6 specific smoke test scenarios. A developer following only the subtasks would likely skip edge cases (open register submit, stale register without note, stale register with short note, stale register with valid note, 422 response, 403 response). Fix: rephrase 5.7 to explicitly reference the 6 manual smoke tests from the Tests section. Note: `task_11.md` is outside batch scope and will not be touched.
