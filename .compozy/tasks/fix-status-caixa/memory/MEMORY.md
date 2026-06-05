# Workflow Memory

Keep only durable, cross-task context here. Do not duplicate facts that are obvious from the repository, PRD documents, or git history.

## Current State
- task_01: completed (CashRegister STATE_* constants added)
- task_02: completed (CashRegisterStatus service + unit test, 363 tests passing)
- task_03: completed (controller, policy, routes, tests — 374 tests passing)
- task_05: completed (DatabaseSeeder deterministic states)
- task_06: completed (Inertia auth.user extended with role + organization_id)
- task_07: completed (types/cash-register.ts + useCashRegisterStatus composable)
- task_08: completed (CashRegisterStatusBanner.vue — 3 states + admin close-stale modal)

## Shared Decisions
- `App\Services\CashRegisterStatus::current()` is the single source of truth for cash register state
- Stale query uses `whereDate('open_date', '<', $today)` — strictly before current business day
- Business day boundary: 03:00 (hardcoded, configurable in Phase 3)
- Service uses `CashRegister::STATE_OPEN` and `CashRegister::STATE_CLOSED` constants
- Front-end types use `@/types/cash-register` path alias; composable uses module-level ref with readonly wrapper
- No Pinia, no localStorage for cross-page state; in-memory composable per-tab scope only

## Shared Learnings
- Test pattern: use `Carbon::setTestNow()` for boundary tests, reset in `tearDown()`
- `tearDown()` must also call `TenantManager::clearCurrentTenant()` to prevent state leakage
- Vite build and `npm run check:imports` both pass for the front-end changes

## Open Risks
- `Event::fake()` disables Eloquent model event dispatcher → breaks `BelongsToOrganization::creating()` auto-fill of `organization_id`. Tests that use `Event::fake()` must set `organization_id` explicitly in factory calls.

## Handoffs
- task_04: pending (3 write controllers delegate + emit cash_register_state on 422)
- task_09: completed (wire banner + disabled create actions into 3 pages)
- task_10: completed (stale-data cleanup banner + AppLayout mount)
