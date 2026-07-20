# Remove Cash Register Session — Tasks

**Design**: `.specs/features/remove-cash-register-session/design.md`
**Status**: Done — all 20 tasks (T01–T20) implemented and verified on branch `refactor/remove-cash-register-session`, 2026-07-20.

> No `.specs/codebase/TESTING.md` exists for this project (brownfield mapping not done). Test
> conventions below come directly from `CLAUDE.md`/`AGENTS.md` and the existing test suite:
> **Feature tests** (`tests/Feature/`) for Http Controllers/API, **Unit tests** (`tests/Unit/`) for
> Services/Policies, **no JS test runner** exists in this repo (documented known gap) — frontend
> tasks are verified via `npm run check:imports` + `npm run build` only, no automated JS tests.
> `npx tsc --noEmit` is **not usable** in this repo (no `typescript` devDependency installed —
> confirmed by running it during the AD-003 fix this session) — do not use it as a gate.

**Gate check commands** (repo-wide, from `CLAUDE.md`):
- `quick` = `php artisan test --filter=<TestClass>`
- `full` = `composer run test`
- `build` = `npm run check:imports && npm run build`

---

## Execution Plan

### Phase 1: Foundation (Sequential)

```
T01 (migration) → T02 (models) → T03 (factories + seeder)
```

### Phase 2: Backend removal/changes (Parallel OK after Phase 1)

```
T03 ──┬→ T04 (CashTransactionController)      [P]
      ├→ T05 (DailyServiceEntryController)    [P]
      ├→ T06 (ReportsController)              [P]
      ├→ T07 (DashboardController)            [P]
      ├→ T08 (delete CashRegister infra + api.php routes) [P]
      └→ T09 (delete events/listeners/mailables + provider wiring) [P]
```

### Phase 3: Frontend removal/changes (mostly parallel, two sequencing constraints)

```
T06 ──────────────────────────────────────────→ T18 (Reports.vue transactions tab)
T09 ──┬→ T10 (AppLayout.vue)         [P]
      ├→ T11 (FinalizeAndChargeModal.vue) [P]
      ├→ T12 (DailyEntries.vue)      [P]
      ├→ T14 (Dashboard.vue)         [P]
      └→ T15 (useNavigation.ts)      [P]
T11 ──→ T13 (Appointments.vue)

T10, T11, T12, T13, T14, T15 ──→ T16 (delete composable + type)
T18 ──→ T17 (delete Vue pages/components)
T16, T17 ──→ T19 (routes/web.php cleanup)
```

### Phase 4: Final verification (Sequential)

```
T19 → T20 (full verification)
```

---

## Task Breakdown

### T01 — Migration: drop `cash_register_id`, drop `cash_registers`

**What**: Single destructive migration dropping the `cash_register_id` FK column from
`cash_transactions` and `daily_service_entries`, and dropping the `cash_registers` table entirely.
`down()` recreates everything for rollback safety (read the exact column list from
`database/migrations/2026_04_24_023818_create_cash_registers_table.php` — do not invent fields).

**Where**: `database/migrations/2026_07_20_HHMMSS_remove_cash_register_session.php`
**Depends on**: — (first task)
**Reuses**: Migration shape/style from `database/migrations/2026_06_22_162445_refactor_multi_session_appointments.php` (the Packages refactor precedent)
**Requirement**: FIN-01, FIN-04

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] `php artisan migrate:fresh` applies with no error
- [ ] `cash_transactions` and `daily_service_entries` no longer have a `cash_register_id` column
- [ ] `cash_registers` table no longer exists
- [ ] `php artisan migrate:rollback` (on a fresh DB with just this migration) recreates
      `cash_registers` and re-adds the nullable FK columns without error

**Tests**: none (schema-only; verified by gate command)
**Gate**: `php artisan migrate:fresh` (build-equivalent gate for a migration task)

**Files**:
- CREATE: `database/migrations/2026_07_20_HHMMSS_remove_cash_register_session.php`

**Commit**: `db(migration): drop cash_registers table and cash_register_id columns`

---

### T02 — Models: `CashTransaction`, `DailyServiceEntry`, delete `CashRegister`

**What**: Remove `cash_register_id` from `CashTransaction::$fillable` and delete its
`cashRegister()` relation. Remove `cash_register_id` from `DailyServiceEntry::$fillable` and delete
its `cashRegister()` relation. Delete the `CashRegister` model entirely.

**Where**: `app/Models/CashTransaction.php`, `app/Models/DailyServiceEntry.php`, `app/Models/CashRegister.php` (delete)
**Depends on**: T01
**Reuses**: N/A
**Requirement**: FIN-01, FIN-04

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] `CashTransaction::$fillable` has no `cash_register_id`; `cashRegister()` method removed
- [ ] `DailyServiceEntry::$fillable` has no `cash_register_id`; `cashRegister()` method removed
- [ ] `app/Models/CashRegister.php` no longer exists
- [ ] `php artisan tinker --execute="echo \App\Models\CashTransaction::count();"` runs without error

**Tests**: none (no dedicated model unit tests for these classes today — verify with `grep -rl "CashRegister::class\|new CashRegister" tests/` before deleting to confirm no orphaned references)
**Gate**: quick (`php artisan test --filter=CashTransaction` — sanity only, full suite runs later)

**Files**:
- MODIFY: `app/Models/CashTransaction.php`
- MODIFY: `app/Models/DailyServiceEntry.php`
- DELETE: `app/Models/CashRegister.php`

**Commit**: `refactor(models): drop CashRegister relation from CashTransaction/DailyServiceEntry`

---

### T03 — Factories + Seeder cleanup

**What**: Delete `CashRegisterFactory`. Remove `cash_register_id` from `CashTransactionFactory`'s
definition. Remove `CashRegister` creation and `daily_service_entries.cash_register_id` linking
logic from `DatabaseSeeder`.

**Where**: `database/factories/CashRegisterFactory.php` (delete), `database/factories/CashTransactionFactory.php`, `database/seeders/DatabaseSeeder.php`
**Depends on**: T02
**Reuses**: N/A
**Requirement**: FIN-04

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] `CashRegisterFactory.php` no longer exists
- [ ] `CashTransactionFactory::definition()` has no `cash_register_id` key
- [ ] `DatabaseSeeder` no longer creates `CashRegister` rows or sets `cash_register_id`
- [ ] `php artisan db:seed` runs without error

**Tests**: none
**Gate**: `php artisan migrate:fresh --seed`

**Files**:
- DELETE: `database/factories/CashRegisterFactory.php`
- MODIFY: `database/factories/CashTransactionFactory.php`
- MODIFY: `database/seeders/DatabaseSeeder.php`

**Commit**: `refactor(factories): drop CashRegisterFactory, remove cash_register_id from seeding`

---

### T04 — `CashTransactionController`: remove session gate [P]

**What**: Remove the `CashRegisterStatus::current()` gate from `store()`; remove
`$this->authorize('update', $cashRegister)` and `cash_register_id` assignment; remove
`updateCashRegisterExpectedAmount()` entirely and its call sites in `update()`/`destroy()`; remove
the `cash_register_id` filter branch from `index()`; simplify `show()`'s eager-load to
`->load('creator')`.

**Where**: `app/Http/Controllers/Api/CashTransactionController.php`, `tests/Feature/Api/CashTransactionTest.php`
**Depends on**: T03
**Reuses**: `StoreCashTransactionRequest`/`UpdateCashTransactionRequest` (unchanged), existing `CashTransactionPolicy`
**Requirement**: FIN-01

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] `store()` creates a `CashTransaction` with no `CashRegisterStatus` check, for any of the 4 types
- [ ] `update()`/`destroy()` no longer reference `CashRegister`/`CashRegisterStatus`
- [ ] `tests/Feature/Api/CashTransactionTest.php` updated: removes "blocked when closed" assertions, adds a case creating a transaction with **zero** `CashRegister` rows in the DB
- [ ] Gate check passes: `php artisan test --filter=CashTransactionTest`
- [ ] Test count in this file does not silently shrink (net same or more assertions)

**Tests**: feature
**Gate**: quick

**Files**:
- MODIFY: `app/Http/Controllers/Api/CashTransactionController.php`
- MODIFY: `tests/Feature/Api/CashTransactionTest.php`

**Commit**: `refactor(cash-transactions): remove cash-register-open gate`

---

### T05 — `DailyServiceEntryController`: remove session gate [P]

**What**: Delete the `payment_status === 'paid'` gate block in `store()` (the
`CashRegisterStatus::current()` check + `cash_register.write_blocked` log + `cash_register_id`
assignment). Delete the `adjustCashRegisterExpectedAmount()` calls in `store()`/`destroy()` and the
equivalent gate block in `update()`. Delete the `adjustCashRegisterExpectedAmount()` private method
entirely. Drop `cashRegister` from any eager-load list.

**Where**: `app/Http/Controllers/Api/DailyServiceEntryController.php`, `tests/Feature/Api/DailyEntryApiTest.php`, `tests/Feature/Api/DailyServiceEntryAppointmentCheckoutTest.php`, `tests/Feature/Api/MultiSessionDailyEntryTest.php`
**Depends on**: T03
**Reuses**: All non-cash-register logic (appointment linking, unique-violation handling) untouched
**Requirement**: FIN-01

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] Creating a `DailyServiceEntry` with `payment_status: paid` succeeds with zero `CashRegister` rows in the DB
- [ ] `security` channel log `cash_register.write_blocked` no longer exists anywhere in the file
- [ ] All 3 listed test files updated: remove "open a cash register first" setup steps and "blocked when closed" assertions
- [ ] Gate check passes: `php artisan test --filter=DailyEntryApiTest,DailyServiceEntryAppointmentCheckoutTest,MultiSessionDailyEntryTest`
- [ ] Test count across these 3 files does not silently shrink

**Tests**: feature
**Gate**: quick

**Files**:
- MODIFY: `app/Http/Controllers/Api/DailyServiceEntryController.php`
- MODIFY: `tests/Feature/Api/DailyEntryApiTest.php`
- MODIFY: `tests/Feature/Api/DailyServiceEntryAppointmentCheckoutTest.php`
- MODIFY: `tests/Feature/Api/MultiSessionDailyEntryTest.php`

**Commit**: `refactor(daily-entries): remove cash-register-open gate and expected_amount sync`

---

### T06 — `ReportsController`: add `cash_transactions` block [P]

**What**: Add a `CashTransaction` aggregation query (grouped by `type`, summed `amount`, within
`[$startDate, $endDate]`) and include a new `cash_transactions` key
(`income`/`expense`/`withdrawal`/`supply`) in the JSON response. Per the resolved Open Question in
`design.md`: **do not** fold this into `period.profit` — it stays informational-only. Remove the
now-unused `CashRegisterStatus` import if nothing else in the file needs it (check `open_cash_register` key too — this is a separate change, see edge note below).

**Where**: `app/Http/Controllers/Api/ReportsController.php`, `tests/Feature/Api/ReportsTest.php`
**Depends on**: T03
**Reuses**: `DateRange::parseOrFail`, existing `whereBetween` query pattern in the same file
**Requirement**: FIN-02

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] Response includes `cash_transactions: { income, expense, withdrawal, supply }` with correct sums for the period
- [ ] `period.profit`/`period.salon` unchanged in formula (still `revenue - commission - expenses`, service-entry-driven)
- [ ] Zero transactions in period → all 4 values are `0`, not null/omitted
- [ ] `tests/Feature/Api/ReportsTest.php` has a new test asserting the `cash_transactions` block
- [ ] Gate check passes: `php artisan test --filter=ReportsTest`
- [ ] Test count increases by at least 1

**Tests**: feature
**Gate**: quick

**Files**:
- MODIFY: `app/Http/Controllers/Api/ReportsController.php`
- MODIFY: `tests/Feature/Api/ReportsTest.php`

**Commit**: `feat(reports): include cash transaction totals in period report`

---

### T07 — `DashboardController`: remove `open_cash_register` key [P]

**What**: Remove `'open_cash_register' => CashRegisterStatus::current()` from the dashboard JSON
payload and remove the now-unused `CashRegisterStatus` import.

**Where**: `app/Http/Controllers/Api/DashboardController.php`, `tests/Feature/Api/DashboardApiTest.php`
**Depends on**: T03
**Reuses**: N/A
**Requirement**: FIN-04

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] `GET /api/dashboard` response has no `open_cash_register` key
- [ ] `tests/Feature/Api/DashboardApiTest.php` updated: remove any assertion on `open_cash_register`
- [ ] Gate check passes: `php artisan test --filter=DashboardApiTest`

**Tests**: feature
**Gate**: quick

**Files**:
- MODIFY: `app/Http/Controllers/Api/DashboardController.php`
- MODIFY: `tests/Feature/Api/DashboardApiTest.php`

**Commit**: `refactor(dashboard): remove open_cash_register from payload`

---

### T08 — Delete `CashRegisterController` + Policy + Request, clean `routes/api.php` [P]

**What**: Delete `CashRegisterController`, `CashRegisterPolicy`, `CloseCashRegisterRequest`. Remove
`Route::apiResource('cash-registers', ...)`, `GET /cash-registers/open`, and
`GET /cash-registers/stale` from `routes/api.php`. Delete their dedicated test files.

**Where**: `app/Http/Controllers/Api/CashRegisterController.php` (delete), `app/Policies/CashRegisterPolicy.php` (delete), `app/Http/Requests/CloseCashRegisterRequest.php` (delete), `routes/api.php`, `tests/Feature/Api/CashRegisterApiTest.php` (delete), `tests/Feature/Api/CloseCashRegisterRequestTest.php` (delete)
**Depends on**: T03
**Reuses**: N/A
**Requirement**: FIN-04

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] All 3 files deleted
- [ ] `GET /api/cash-registers`, `GET /api/cash-registers/open`, `GET /api/cash-registers/stale` all return 404
- [ ] `cash-transactions` routes untouched (still present)
- [ ] Both test files deleted

**Tests**: none (deletion — verified by 404 + absence of files)
**Gate**: `php artisan route:list | grep -i cash-register` → expect empty

**Files**:
- DELETE: `app/Http/Controllers/Api/CashRegisterController.php`
- DELETE: `app/Policies/CashRegisterPolicy.php`
- DELETE: `app/Http/Requests/CloseCashRegisterRequest.php`
- DELETE: `tests/Feature/Api/CashRegisterApiTest.php`
- DELETE: `tests/Feature/Api/CloseCashRegisterRequestTest.php`
- MODIFY: `routes/api.php`

**Commit**: `refactor: remove CashRegisterController, policy, request, and routes`

---

### T09 — Delete events/listeners/mailables + provider wiring [P]

**What**: Delete `CashRegisterOpened`/`CashRegisterClosed` events, their listeners
(`SendCashRegisterOpenedNotification`, `SendCashRegisterClosedSummary`), their mailables
(`app/Mail/CashRegisterOpened.php`, `app/Mail/CashRegisterClosed.php`), and their blade views
(`resources/views/emails/cash-register/`). Remove the event→listener bindings from
`EventServiceProvider`. Remove `Gate::policy(CashRegister::class, CashRegisterPolicy::class)` from
`AppServiceProvider`. Delete `app/Services/CashRegisterStatus.php` (last remaining piece of cash-
register infra — confirm T06/T07 no longer import it before deleting).

**Where**: `app/Events/`, `app/Listeners/`, `app/Mail/`, `resources/views/emails/cash-register/`, `app/Providers/EventServiceProvider.php`, `app/Providers/AppServiceProvider.php`, `app/Services/CashRegisterStatus.php`, `tests/Unit/Services/CashRegisterStatusTest.php` (delete)
**Depends on**: T03 (and logically after T06/T07 land so no controller still imports `CashRegisterStatus` — coordinate via the parallel-phase completion checkpoint, not a hard task dependency)
**Reuses**: N/A
**Requirement**: FIN-04

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] All listed files deleted
- [ ] `EventServiceProvider::$listen` has no `CashRegisterOpened`/`CashRegisterClosed` entries
- [ ] `AppServiceProvider::boot()` has no `Gate::policy(CashRegister::class, ...)` line
- [ ] `grep -rl "CashRegisterStatus" app/` returns empty
- [ ] `php artisan config:clear && php artisan route:list` runs with no boot error (validates providers still boot cleanly)

**Tests**: none (event/listener wiring — no dedicated tests found for these beyond the deleted `CashRegisterStatusTest`)
**Gate**: `php artisan route:list` (boot sanity)

**Files**:
- DELETE: `app/Events/CashRegisterOpened.php`, `app/Events/CashRegisterClosed.php`
- DELETE: `app/Listeners/SendCashRegisterOpenedNotification.php`, `app/Listeners/SendCashRegisterClosedSummary.php`
- DELETE: `app/Mail/CashRegisterOpened.php`, `app/Mail/CashRegisterClosed.php`
- DELETE: `resources/views/emails/cash-register/opened.blade.php`, `resources/views/emails/cash-register/closed.blade.php`
- DELETE: `app/Services/CashRegisterStatus.php`
- DELETE: `tests/Unit/Services/CashRegisterStatusTest.php`
- MODIFY: `app/Providers/EventServiceProvider.php`
- MODIFY: `app/Providers/AppServiceProvider.php`

**Commit**: `refactor: remove cash-register events, listeners, mailables, and status service`

---

### T10 — `AppLayout.vue`: remove caixa status chrome [P]

**What**: Remove the `CashRegisterStatusBanner`/`CashRegisterStaleCleanupBanner` mounts and the
`refresh()` call (from `useCashRegisterStatus`) from the layout.

**Where**: `resources/js/Layouts/AppLayout.vue`
**Depends on**: T09
**Reuses**: N/A
**Requirement**: FIN-04

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] No `CashRegisterStatusBanner`/`CashRegisterStaleCleanupBanner` reference remains
- [ ] No `useCashRegisterStatus` import remains
- [ ] Gate check passes: `npm run check:imports`

**Tests**: none (no JS runner — frontend gate is build-only)
**Gate**: build

**Files**: MODIFY: `resources/js/Layouts/AppLayout.vue`

**Commit**: `refactor(ui): remove cash-register status banners from AppLayout`

---

### T11 — `FinalizeAndChargeModal.vue`: remove paid-blocked-by-cash UI [P]

**What**: Remove the `cashRegisterState` prop, the `isPaidBlockedByCash` computed, the
blocked-state warning block (lines ~236-243 today), and the "Abrir Caixa" button
(`window.open('/caixa', ...)`, line ~158). "Pago" submission is no longer conditionally disabled by
cash-register state — only by the existing `loading`/`amount > 0` checks.

**Where**: `resources/js/Components/Checkout/FinalizeAndChargeModal.vue`
**Depends on**: T09
**Reuses**: N/A
**Requirement**: FIN-03

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] `cashRegisterState` prop removed from `defineProps`
- [ ] `isPaidBlockedByCash` computed removed; `canSubmit` (or equivalent) no longer references it
- [ ] Blocked-state UI block and "Abrir Caixa" button removed
- [ ] Gate check passes: `npm run check:imports`

**Tests**: none
**Gate**: build

**Files**: MODIFY: `resources/js/Components/Checkout/FinalizeAndChargeModal.vue`

**Commit**: `refactor(ui): remove cash-register block from FinalizeAndChargeModal`

---

### T12 — `DailyEntries.vue`: remove caixa gate UI [P]

**What**: Remove `useCashRegisterStatus` usage, the disabled-state logic, and the "Caixa fechado.
Abra o caixa para registrar lançamentos." tooltip. Remove any `recordFailure`/`cash_register_state`
handling tied to error responses (the backend no longer returns that shape after T05).

**Where**: `resources/js/Pages/DailyEntries.vue`
**Depends on**: T09
**Reuses**: N/A
**Requirement**: FIN-03

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] No `useCashRegisterStatus` import remains
- [ ] No "Caixa fechado" tooltip/disabled-state logic remains
- [ ] Gate check passes: `npm run check:imports`

**Tests**: none
**Gate**: build

**Files**: MODIFY: `resources/js/Pages/DailyEntries.vue`

**Commit**: `refactor(ui): remove cash-register gate from DailyEntries page`

---

### T13 — `Appointments.vue`: remove `cashRegisterState` plumbing

**What**: Remove the `useCashRegisterStatus`/`refresh`/`isInitialized` imports and the
`cashRegisterState` prop passed into the checkout modal (now that T11 removed the prop from
`FinalizeAndChargeModal.vue`).

**Where**: `resources/js/Pages/Appointments.vue`
**Depends on**: T11 (must land after the modal stops expecting the prop, to avoid a broken intermediate state)
**Reuses**: N/A
**Requirement**: FIN-03

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] No `useCashRegisterStatus` import remains
- [ ] No `cashRegisterState` prop passed to `FinalizeAndChargeModal`
- [ ] Gate check passes: `npm run check:imports`

**Tests**: none
**Gate**: build

**Files**: MODIFY: `resources/js/Pages/Appointments.vue`

**Commit**: `refactor(ui): remove cash-register status plumbing from Appointments page`

---

### T14 — `Dashboard.vue`: remove "Caixa" quick-link [P]

**What**: Remove the "Caixa" / "Abrir/fechar caixa" quick-link card and any read of
`open_cash_register` from the dashboard payload (removed backend-side in T07). Repoint any
remaining "ver situação financeira" affordance to `/relatorios`.

**Where**: `resources/js/Pages/Dashboard.vue`
**Depends on**: T09
**Reuses**: N/A
**Requirement**: FIN-04

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] No "Caixa" quick-link card remains
- [ ] No `open_cash_register` read remains
- [ ] Gate check passes: `npm run check:imports`

**Tests**: none
**Gate**: build

**Files**: MODIFY: `resources/js/Pages/Dashboard.vue`

**Commit**: `refactor(ui): remove cash-register quick-link from Dashboard`

---

### T15 — `useNavigation.ts`: remove "Caixa" menu item [P]

**What**: Remove the "Caixa" nav item and its submenu (Visão Geral/Entradas/Saídas/Sangrias/
Suprimentos, all pointing at `/caixa*`). "Relatórios" nav item is untouched (it now also covers
transactions via T18's new tab).

**Where**: `resources/js/composables/useNavigation.ts`
**Depends on**: T09
**Reuses**: N/A
**Requirement**: FIN-03

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] No "Caixa" nav entry or submenu remains
- [ ] "Relatórios" nav entry still present, unchanged
- [ ] Gate check passes: `npm run check:imports`

**Tests**: none
**Gate**: build

**Files**: MODIFY: `resources/js/composables/useNavigation.ts`

**Commit**: `refactor(ui): remove Caixa menu item from navigation`

---

### T16 — Delete `useCashRegisterStatus.ts` + `types/cash-register.ts`

**What**: Delete the composable and its type file, now that nothing imports them.

**Where**: `resources/js/composables/useCashRegisterStatus.ts` (delete), `resources/js/types/cash-register.ts` (delete)
**Depends on**: T10, T11, T12, T13, T14, T15 (all consumers removed)
**Reuses**: N/A
**Requirement**: FIN-04

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] Both files deleted
- [ ] `grep -rl "useCashRegisterStatus\|types/cash-register" resources/js/` returns empty
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Files**:
- DELETE: `resources/js/composables/useCashRegisterStatus.ts`
- DELETE: `resources/js/types/cash-register.ts`

**Commit**: `refactor(ui): delete useCashRegisterStatus composable and type`

---

### T17 — Delete Vue pages/components for Caixa

**What**: Delete `CashRegister.vue`, `CashTransactions.vue` (its form fields were already ported
into `Reports.vue` in T18), `CashRegisterStatusBanner.vue`, `CashRegisterStaleCleanupBanner.vue`,
`CloseCashRegisterModal.vue`, `CashRegisterStaleResolutionCard.vue`.

**Where**: `resources/js/Pages/CashRegister.vue`, `resources/js/Pages/CashTransactions.vue`, `resources/js/Components/CashRegisterStatusBanner.vue`, `resources/js/Components/CashRegisterStaleCleanupBanner.vue`, `resources/js/Components/CashRegister/CloseCashRegisterModal.vue`, `resources/js/Components/CashRegister/CashRegisterStaleResolutionCard.vue`
**Depends on**: T18 (must have extracted the transaction form fields into `Reports.vue` first), T10 (banner mounts already removed from `AppLayout.vue`)
**Reuses**: N/A
**Requirement**: FIN-04

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] All 6 files deleted
- [ ] `grep -rl "CashRegister\." resources/js/ --include=*.vue` (component references) returns empty
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Files**: DELETE (6 files listed above)

**Commit**: `refactor(ui): delete Caixa pages and components`

---

### T18 — `Reports.vue`: add "Transações" tab

**What**: Add a 4th `activeTab` value `'transacoes'` to `Reports.vue`. Port the create-transaction
form (type/payment_method/amount/description) from `CashTransactions.vue`'s modal and the 4
type labels/colors/icons from `CashRegister.vue`'s `transactionTypeLabels` /
`CashTransactions.vue`'s `typeConfig`. New tab shows: totals by type (from `/api/reports`'s new
`cash_transactions` block, T06), a list of transactions in the selected period (`GET
/cash-transactions?start_date&end_date`), and 4 quick-launch buttons opening an inline modal
(mirrors the existing `showExpenseModal`/`expenseForm` pattern already in this file).

**Where**: `resources/js/Pages/Reports.vue`
**Depends on**: T06 (backend `cash_transactions` block must exist first)
**Reuses**: `expenseForm`/`showExpenseModal` reactive pattern (same file), `useApi` composable (already imported)
**Requirement**: FIN-02, FIN-03

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] `activeTab` supports `'transacoes'` and renders a working tab
- [ ] Tab shows 4 type totals sourced from `/api/reports`'s `cash_transactions` block
- [ ] 4 quick-launch buttons (Entrada/Saída/Sangria/Suprimento) open a modal that successfully `POST`s to `/api/cash-transactions`
- [ ] No reference to "caixa aberto/fechado" anywhere in the new tab
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: none (no JS runner)
**Gate**: build

**Files**: MODIFY: `resources/js/Pages/Reports.vue`

**Commit**: `feat(reports): add Transações tab for sangria/suprimento/entrada/saída`

---

### T19 — `routes/web.php`: remove `/caixa` routes

**What**: Remove the `GET /caixa` (named `cash-register`) and
`GET /caixa/transacoes/{type}` (named `cash-transactions`) route definitions.

**Where**: `routes/web.php`
**Depends on**: T16, T17
**Reuses**: N/A
**Requirement**: FIN-03

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] `/caixa` and `/caixa/transacoes/sangria` (etc.) return 404
- [ ] `/relatorios` still resolves normally

**Tests**: none
**Gate**: `php artisan route:list | grep -i caixa` → expect empty

**Files**: MODIFY: `routes/web.php`

**Commit**: `refactor: remove /caixa routes`

---

### T20 — Final verification

**What**: Full-suite verification that nothing was left behind, mirroring the `T19` verification
task from the `multi-session-appointments` refactor (same precedent).

**Depends on**: All previous tasks
**Reuses**: N/A
**Requirement**: All (FIN-01 through FIN-04)

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] `php artisan migrate:fresh` + `composer run test` passes 100%
- [ ] `npm run check:imports` passes
- [ ] `npm run build` passes
- [ ] `grep -rE "CashRegister|cash_register_id|useCashRegisterStatus" app/ resources/js/ --include="*.php" --include="*.vue" --include="*.ts" | grep -v migrations` returns empty
- [ ] `php artisan route:list | grep -i cash-register` and `| grep -i caixa` both return empty
- [ ] Manual smoke test documented: create a sangria/suprimento/entrada/saída from the new
      "Transações" tab in `/relatorios` with **zero** `CashRegister` rows in the DB; finalize an
      appointment as "Pago" with no block; confirm `/api/reports` shows the new totals

**Tests**: none (verification task)
**Gate**: full

**Files**: N/A

**Commit**: N/A (report only)

---

## Parallel Execution Map

```
Phase 1 (Sequential):
  T01 → T02 → T03

Phase 2 (Parallel, all depend on T03):
    ├── T04 [P]
    ├── T05 [P]
    ├── T06 [P]
    ├── T07 [P]
    ├── T08 [P]
    └── T09 [P]

Phase 3 (mostly parallel, depends on T09 / T06):
    ├── T10 [P]
    ├── T11 [P] ──→ T13 (sequential dependency)
    ├── T12 [P]
    ├── T14 [P]
    ├── T15 [P]
    └── T18 (depends on T06, not T09) ──→ T17

  T10,T11,T12,T13,T14,T15 ──→ T16
  T16, T17 ──→ T19

Phase 4 (Sequential):
  T19 → T20
```

---

## Task Granularity Check

| Task | Scope | Status |
| --- | --- | --- |
| T01: Migration | 1 file | ✅ Granular |
| T02: 3 models (2 modify, 1 delete) | 3 files, one cohesive concept (drop cash-register link) | ⚠️ OK — cohesive, same requirement, same PR-sized change |
| T03: Factories + seeder | 3 files, one concept (fix fixtures post-schema-change) | ⚠️ OK — cohesive |
| T04–T07: One controller each | 1 file + its test file | ✅ Granular |
| T08: Controller + Policy + Request + routes + 2 test files | 6 files | ⚠️ OK — all are the single "CashRegisterController's surface" being deleted together; splitting further would leave dangling references mid-task |
| T09: Events + Listeners + Mailables + views + 2 providers + service + test | 10 files | ⚠️ Borderline — justified because these files only make sense as a unit (an event with no listener, or a listener with no event, is a broken intermediate state); kept as one task deliberately |
| T10–T15: One Vue file each | 1 file | ✅ Granular |
| T16: composable + type | 2 files, one concept | ✅ Granular |
| T17: 6 Vue files, one concept (delete Caixa UI) | 6 files | ⚠️ OK — same reasoning as T08/T09, all-or-nothing deletion |
| T18: One Vue file, one new tab | 1 file | ✅ Granular |
| T19: One route file | 1 file | ✅ Granular |
| T20: Verification | N/A | ✅ Granular (no code changes) |

**Note**: T02, T03, T08, T09, T17 bundle multiple files under a single task. This is intentional —
each bundle is either (a) a schema-driven set of coupled edits (T02/T03) or (b) an all-or-nothing
deletion where a partial state would leave broken references (T08/T09/T17). This mirrors the
`multi-session-appointments/tasks.md` precedent (its T08/T09/T18 did the same for the Packages
removal).

---

## Diagram-Definition Cross-Check

| Task | Depends On (task body) | Diagram Shows | Status |
| --- | --- | --- | --- |
| T01 | — | — | ✅ Match |
| T02 | T01 | T01 → T02 | ✅ Match |
| T03 | T02 | T02 → T03 | ✅ Match |
| T04 | T03 | T03 → T04 [P] | ✅ Match |
| T05 | T03 | T03 → T05 [P] | ✅ Match |
| T06 | T03 | T03 → T06 [P] | ✅ Match |
| T07 | T03 | T03 → T07 [P] | ✅ Match |
| T08 | T03 | T03 → T08 [P] | ✅ Match |
| T09 | T03 | T03 → T09 [P] | ✅ Match |
| T10 | T09 | T09 → T10 [P] | ✅ Match |
| T11 | T09 | T09 → T11 [P] | ✅ Match |
| T12 | T09 | T09 → T12 [P] | ✅ Match |
| T13 | T11 | T11 → T13 | ✅ Match |
| T14 | T09 | T09 → T14 [P] | ✅ Match |
| T15 | T09 | T09 → T15 [P] | ✅ Match |
| T16 | T10,T11,T12,T13,T14,T15 | same set → T16 | ✅ Match |
| T17 | T18, T10 | T18 → T17 (T10 dependency implicit via "banner mounts already removed" — see note) | ⚠️ T10 dependency not drawn explicitly in diagram — documented in prose instead |
| T18 | T06 | T06 → T18 | ✅ Match |
| T19 | T16, T17 | T16,T17 → T19 | ✅ Match |
| T20 | all | T19 → T20 | ✅ Match (T19 is the last gate before T20, all others transitively complete by then) |

**Fix applied**: T17's dependency on T10 is real but minor (T10 removes the *mounts* of banners
that T17 then deletes as *files*) — noted in prose rather than cluttering the diagram with a
low-value arrow. If executing strictly, run T10 before T17 regardless.

---

## Test Co-location Validation

| Task | Code Layer Created/Modified | Matrix Requires | Task Says | Status |
| --- | --- | --- | --- | --- |
| T01 | Migration | none (schema-only) | none | ✅ OK |
| T02 | Models | none (no dedicated model unit tests exist for these classes) | none | ✅ OK |
| T03 | Factories/Seeder | none | none | ✅ OK |
| T04 | Http Controller (Api) | feature | feature | ✅ OK |
| T05 | Http Controller (Api) | feature | feature | ✅ OK |
| T06 | Http Controller (Api) | feature | feature | ✅ OK |
| T07 | Http Controller (Api) | feature | feature | ✅ OK |
| T08 | Http Controller/Policy/Request (deletion) | none (deletion, not new logic) | none | ✅ OK |
| T09 | Events/Listeners/Mailables/Service (deletion) | none (deletion) | none | ✅ OK |
| T10–T17 | Vue components/pages | none (no JS test runner — documented known gap) | none | ✅ OK |
| T18 | Vue page (new tab) | none (no JS test runner) | none | ✅ OK |
| T19 | Routes | none | none | ✅ OK |
| T20 | Verification only | full | full | ✅ OK |

No violations. Every controller-layer task (T04–T07) carries its Feature test update in the same
task, per the co-location rule.

---

## Tools

No project-specific MCPs or skills apply to this feature — it's pure Laravel/Vue file edits in a
well-understood codebase (Bash/Read/Edit/Write cover everything). `mermaid-studio` wasn't used for
the diagrams above (not installed in this environment; plain mermaid/ASCII used instead, per the
skill's fallback instructions).
