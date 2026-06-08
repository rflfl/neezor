# Cash Register Status Consistency Fix — Task List

## Tasks

| # | Title | Status | Complexity | Dependencies |
|---|-------|--------|------------|--------------|
| 01 | Add `STATE_*` constants to `CashRegister` model | completed | low | — |
| 02 | Add `CashRegisterStatus` service class + unit test | completed | medium | 01 |
| 03 | Update `CashRegisterController` + add `closeStale` + stale list endpoint + policy + routes + tests | completed | high | 02 |
| 04 | Update 3 write controllers (DailyServiceEntry, CashTransaction, ServicePackagePurchase) to delegate + emit `cash_register_state` on 422 | pending | high | 02 |
| 05 | Update `DatabaseSeeder` for deterministic cash register states | completed | low | 01 |
| 06 | Extend Inertia `auth.user` shared props with `role` + `organization_id` | completed | low | — |
| 07 | Add `resources/js/types/cash-register.ts` + `useCashRegisterStatus` composable | completed | medium | 06 |
| 08 | Build `CashRegisterStatusBanner.vue` (3 states + admin action) | completed | medium | 07 |
| 09 | Wire banner + disabled `create` actions into `CashRegister.vue`, `DailyEntries.vue`, `CashTransactions.vue` | completed | high | 08 |
| 10 | Stale-data cleanup banner (one-time admin banner driven by `GET /api/cash-registers/stale`) | completed | medium | 03, 08 |

## Wave Summary

- **Wave 1 (tasks 01, 06 — no deps):** Foundation pieces. Task 01 adds the `STATE_OPEN` / `STATE_CLOSED` constants to the `CashRegister` model. Task 06 extends the Inertia shared `auth.user` payload with `role` and `organization_id`. Both are small, low-risk, and can be merged independently.
- **Wave 2 (tasks 02, 05, 07):** Service + composable + seeder cleanup. Task 02 introduces the `App\Services\CashRegisterStatus` service (the single source of truth) and its unit test. Task 05 is a chore that makes the demo seed deterministic. Task 07 builds the front-end composable that the banner will use.
- **Wave 3 (tasks 03, 04, 08):** The two backend integration tasks (CashRegisterController domain + the three write controllers) and the front-end banner component. All three can be developed in parallel by different engineers.
- **Wave 4 (task 09):** The three Vue pages are wired to the banner. This is the user-visible change.
- **Wave 5 (task 10):** The one-time data-cleanup banner for admins, driven by a new `GET /api/cash-registers/stale` endpoint added in task 03.

## Verification Commands

```bash
# Run the full PHPUnit suite (baseline: 353 passing, 1006 assertions)
composer run test

# Targeted tests for the new code
php artisan test --filter='CashRegisterApiTest|CashTransactionTest|DailyServiceEntryPackageSuggestionTest'
php artisan test tests/Unit/Services/CashRegisterStatusTest.php

# Frontend build
npm run build

# Import casing (AGENTS.md convention)
npm run check:imports
```

## Out of Scope

The following are intentionally **not** tasks in this list and are deferred per the PRD / TechSpec:

- A real-time (Laravel Reverb) push channel for the status indicator
- Email or push notifications when a stale open is detected
- A configurable "business day boundary" per organization (Phase 3)
- A new `force_close_reason` column or separate audit table (reusing `closing_note` per the user's technical-clarification answer)
- A new `cash register session` / `shift` abstraction on top of the existing model
- A `DashboardController` widget update (low priority follow-up; not on the bug-fix critical path)
- Backwards-incompatible API changes (the `open` endpoint's shape evolves additively)
