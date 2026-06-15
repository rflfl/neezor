---
provider: manual
pr:
round: 1
round_created_at: 2026-06-15T16:00:04Z
status: resolved
file: .compozy/tasks/cash-register-review/task_02.md
line: 83
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: `task_02.md` overstates existing test count (18 vs 25)

## Review Comment

`task_02.md` Subtask 2.7 says "all existing 18 tests + 4 new tests pass". The Tests section (line 83) says "Existing tests in `CashRegisterApiTest.php` (18 tests at L26–L513) continue to pass". Both numbers are wrong.

The actual `tests/Feature/Api/CashRegisterApiTest.php` has 25 test methods (514 lines): 14 non-close-stale, 8 close-stale, and 3 stale-endpoint tests. After Task 02 (and before Task 03 removes the close-stale tests), the file would have 25 + 4 new = 29 tests passing, not 18 + 4 = 22.

The "(18 tests at L26–L513)" range spans the whole file (488 lines), but the count of 18 is the sum of 14 (non-close-stale) + 4 (new), which is a coincidence and a misleading description of the existing baseline.

Fix: change Subtask 2.7 to "all 25 existing tests + 4 new tests pass" and the Tests section line to "Existing tests in `CashRegisterApiTest.php` (14 non-close-stale, 8 close-stale, and 3 stale tests) continue to pass". Alternatively, the simpler phrasing "all existing tests continue to pass" is fine and avoids the count.

## Triage

- Decision: `valid`
- Root cause: `task_02.md` hardcodes test counts (18, 25) that are brittle and already stale — the actual file has 26 test methods.
- Fix approach: Replace hardcoded counts with generic phrasing ("all existing tests") in Subtask 2.7, the Tests section, and the Success Criteria. This matches the reviewer's preferred simpler alternative.
