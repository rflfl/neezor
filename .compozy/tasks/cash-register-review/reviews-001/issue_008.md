---
provider: manual
pr:
round: 1
round_created_at: 2026-06-15T16:00:04Z
status: resolved
file: .compozy/tasks/cash-register-review/task_04.md
line: 32
severity: medium
author: claude-code
provider_ref:
---

# Issue 008: `task_04.md` understates reports test count (1 vs 2)

## Review Comment

`task_04.md` Requirements section (line 32) says "MUST ship feature tests asserting: ... the reports endpoint returns 200 (no SQL error) and the `open_cash_register` field is present in the new shape" — phrased as a single test. The Tests section (lines 70–75) lists two distinct tests: `test_reports_open_cash_register_uses_business_day_filter` and `test_reports_endpoint_returns_200`.

The Requirements summary undercounts. A developer following the Requirements text will write one test and miss the regression for the `opened_at` bug.

Fix: change the Requirements line to "MUST ship feature tests asserting: ... the reports endpoint returns 200 (no SQL error from the `opened_at` bug) and the `open_cash_register` field is present in the new shape (2 test methods)".

## Triage

- Decision: `valid` — The Requirements section at line 32 describes the reports test coverage as a single item ("returns 200 (no SQL error) and the `open_cash_register` field is present"), but the Tests section lists two distinct test methods. A developer reading only the Requirements summary could undercount and miss the `test_reports_endpoint_returns_200` regression test.
- Root cause: The Requirements line was written before the Tests section was detailed, and the count was never reconciled.
- Fix: Append "(2 test methods)" to the reports clause in the Requirements line to match the Tests section.
