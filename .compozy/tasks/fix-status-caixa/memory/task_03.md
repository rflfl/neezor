# Task Memory: task_03.md

Keep only task-local execution context here. Do not duplicate facts that are obvious from the repository, task file, PRD documents, or git history.

## Objective Snapshot

Update CashRegisterController::open() to delegate to CashRegisterStatus::current(), update update() to use STATE_* constants, add closeStale() + stale() methods, add closeStale + viewStale policy methods, add routes, update+expand tests.

## Important Decisions

- closeStale writes the audit reason to existing `closing_note` column (per TechSpec/ADR-002). No new column.
- closeStale sets `counted_amount = expected_amount` and `difference_amount = 0` for force-close.
- closeStale returns 422 with `cash_register_state` envelope (per ADR-003) when the register is not actually stale.
- stale endpoint returns non-paginated array (small data expected, 0-3 records).
- Routes placed BEFORE apiResource (same pattern as `/cash-registers/open`).

## Learnings

- `Event::fake()` breaks Eloquent `creating` callback in `BelongsToOrganization` trait, causing `organization_id` to be NULL. Workaround: set `organization_id` explicitly in factory calls for event-faking tests.
- User factory's `configure()` auto-attaches user to current org as `admin` via `afterCreating`. To create attendant users, use `updateExistingPivot` instead of `attach` to avoid unique constraint violation.
- `assertJsonMissing('key')` expects an array argument in Laravel; use `assertExactJson(['state' => ...])` when asserting a simple flat response.

## Files / Surfaces

- `app/Http/Controllers/Api/CashRegisterController.php` — modified: open() delegation, update() constants, closeStale(), stale()
- `app/Policies/CashRegisterPolicy.php` — modified: closeStale(), viewStale()
- `routes/api.php` — modified: added stale + close-stale routes before apiResource
- `tests/Feature/Api/CashRegisterApiTest.php` — modified: 20 tests (9 existing updated + 11 new)

## Errors / Corrections

- Fix 1: assertJsonMissing needs array arg → use assertExactJson
- Fix 2: attendant user attachment fails due to factory auto-attach → use updateExistingPivot
- Fix 3: Event::fake() breaks BelongsToOrganization creating → set organization_id explicitly

## Ready for Next Run

Task 03 complete. All 20 tests pass (48 assertions). Full suite 374 passed (1051 assertions), 0 regressions.
