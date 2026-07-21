# Loyalty Points Program Tasks

**Design**: `.specs/features/loyalty-points/design.md`
**Status**: Done. T1-T11 shipped. Full suite green (1452 passed, 8 skipped), `npm run
check:imports`/`npm run build` clean. Shipped as v0.7.0 in ROADMAP.md. See AD-009 in STATE.md.

**Test Coverage Matrix** (no `.specs/codebase/TESTING.md` exists — derived from `CLAUDE.md` +
existing suite conventions, all PHPUnit, no JS test runner in this repo):

| Code layer | Required test type | Quick gate | Full gate |
| --- | --- | --- | --- |
| Migration / Model (PHP) | feature (via a test that exercises the new columns/table) | `php artisan test --filter=<Class>` | `composer run test` |
| Service (PHP business logic) | unit | `php artisan test --filter=<Class>` | `composer run test` |
| Controller / Http Request (PHP) | feature | `php artisan test --filter=<Class>` | `composer run test` |
| Vue component (no JS test runner) | build-only | `npm run check:imports` | `npm run check:imports && npm run build` |

**Parallelism assessment:** PHPUnit feature/unit tests run against SQLite in-memory per test — tasks
touching disjoint files are parallel-safe. `routes/api.php` is shared mutable state: any two tasks
that both add routes to it are NOT parallel-safe even if otherwise independent.

---

## Execution Plan

### Phase 1: Schema + models (Parallel OK)

```
T1 [P] ─┐
T2 [P] ─┼──→ (Phase 2)
T3 [P] ─┘
```

### Phase 2: Core service (Sequential)

```
T1,T2,T3 → T4
```

### Phase 3: Controller wiring, part A (Parallel OK)

```
T4 → T5 [P]
T4 → T8 [P]
```

### Phase 4: Controller wiring, part B — shared routes/api.php (Sequential)

```
T4 → T6 → T7
```

### Phase 5: Frontend (Parallel OK)

```
T7 → T9 [P]
T6, T8 → T10 [P]
T5 → T11 [P]
```

### Phase 6: Wrap-up (Sequential)

```
T9, T10, T11 → T12
```

---

## Task Breakdown

### T1: Add loyalty columns to `organizations` [P]

**What**: New migration adding `loyalty_enabled` (boolean, default false) and
`loyalty_points_per_currency_unit` (decimal(6,2), default 1.00) to `organizations`. Add both to
`Organization::$fillable` and `$casts` (`loyalty_enabled` → `boolean`,
`loyalty_points_per_currency_unit` → `decimal:2`).

**Where**: new migration in `database/migrations/`, `app/Models/Organization.php`
**Depends on**: None
**Reuses**: n/a — additive migration, same pattern as `add_billing_document_to_organizations_table`
**Requirement**: LOYALTY-01

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] Migration runs cleanly via `php artisan migrate:fresh`
- [ ] `Organization::create([...])` without these keys still works (defaults apply)
- [ ] Gate check passes: `php artisan test --filter=OrganizationTest` (or the closest existing
      model test — create one focused test if none exists, asserting the two new columns default
      correctly)
- [ ] Test count: at least 1 new/updated test covers the new columns' defaults

**Tests**: feature
**Gate**: quick

**Commit**: `feat(loyalty): add loyalty_enabled and points ratio columns to organizations`

---

### T2: Add loyalty columns to `daily_service_entries` [P]

**What**: New migration adding four nullable columns to `daily_service_entries`:
`original_amount` (decimal(10,2)), `loyalty_points_earned` (integer),
`loyalty_points_redeemed` (integer), `loyalty_discount_amount` (decimal(10,2)). Add all four to
`DailyServiceEntry::$fillable` and appropriate `$casts` (decimals → `decimal:2`, points →
`integer`).

**Where**: new migration in `database/migrations/`, `app/Models/DailyServiceEntry.php`
**Depends on**: None
**Reuses**: n/a — additive migration, mirrors the existing `original_appointment_price` column
**Requirement**: LOYALTY-02, LOYALTY-05

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] Migration runs cleanly via `php artisan migrate:fresh`
- [ ] Existing `DailyServiceEntry` creation (without these new fields) is unaffected — all four
      remain null by default
- [ ] Gate check passes: `composer run test` (full suite — this table is touched by many existing
      tests, confirm zero regressions from the additive columns)
- [ ] Test count: full suite passes at the same count as before this task (purely additive,
      no existing test should need changes)

**Tests**: feature
**Gate**: full

**Commit**: `feat(loyalty): add discount/points columns to daily_service_entries`

---

### T3: Create `loyalty_point_transactions` table + model + factory [P]

**What**: New migration creating `loyalty_point_transactions`
(`id, organization_id, customer_id, daily_service_entry_id nullable, actor_id nullable, type,
points, reason nullable, timestamps`) with FKs to `organizations`, `customers`,
`daily_service_entries` (nullable), `users` (nullable). New model
`app/Models/LoyaltyPointTransaction.php` using `BelongsToOrganization`, with `customer()`,
`dailyServiceEntry()`, `actor()` relations. New `database/factories/LoyaltyPointTransactionFactory.php`.

**Where**: new migration in `database/migrations/`, `app/Models/LoyaltyPointTransaction.php`,
`database/factories/LoyaltyPointTransactionFactory.php`
**Depends on**: None
**Reuses**: `CashTransaction`'s ledger shape as a template (`type` enum + amount/points +
actor tracking); `BelongsToOrganization` trait
**Requirement**: LOYALTY-06

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] Migration runs cleanly via `php artisan migrate:fresh`
- [ ] `LoyaltyPointTransaction::factory()->create()` works with sensible defaults
- [ ] Model relations (`customer`, `dailyServiceEntry`, `actor`) return the right related models
- [ ] Gate check passes: `php artisan test --filter=LoyaltyPointTransactionTest` (new unit test
      file covering relations + factory)
- [ ] Test count: at least 3 new tests (model creation, each relation)

**Tests**: unit
**Gate**: quick

**Commit**: `feat(loyalty): add LoyaltyPointTransaction ledger model and migration`

---

### T4: `LoyaltyPointService` — core accrual/redemption/adjustment logic

**What**: New service implementing exactly the interface from design.md: `earn()`,
`reverseForEntry()`, `adjustEarnedDelta()`, `redeem()`, `adjust()`, `balanceFor()`. Each method
writes to `LoyaltyPointTransaction` and updates the relevant `DailyServiceEntry` columns per
spec.md's acceptance criteria (LOYALTY-02 through LOYALTY-10). Validation failures (redeem more
than balance, adjustment going negative, discount exceeding entry price) throw
`ValidationException` with clear messages — no HTTP concerns in this class, that's the calling
controllers' job.

**Where**: `app/Services/LoyaltyPointService.php`, `tests/Unit/Services/LoyaltyPointServiceTest.php`
**Depends on**: T1, T2, T3
**Reuses**: `Organization::loyalty_enabled`/`loyalty_points_per_currency_unit` (T1),
`DailyServiceEntry`'s new columns (T2), `LoyaltyPointTransaction` (T3)
**Requirement**: LOYALTY-02, LOYALTY-03, LOYALTY-04, LOYALTY-05, LOYALTY-06, LOYALTY-07,
LOYALTY-09, LOYALTY-10

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] `earn()` credits `floor(gross_amount * ratio)` points and persists
      `loyalty_points_earned` on the entry
- [ ] `reverseForEntry()` reverses both earned and redeemed points for an entry in one call,
      no-ops safely when either is null/0
- [ ] `adjustEarnedDelta()` writes only the delta when a paid entry's amount changes
- [ ] `redeem()` validates against current balance and against over-discounting, sets
      `original_amount`/`loyalty_discount_amount`/`loyalty_points_redeemed`, reduces `gross_amount`
- [ ] `adjust()` rejects negative-resulting balances, requires a non-empty reason
- [ ] `balanceFor()` returns `SUM(points)` for a customer, `0` when no ledger rows exist
- [ ] Gate check passes: `php artisan test --filter=LoyaltyPointServiceTest`
- [ ] Test count: at least 12 new tests (one per bullet above, plus edge cases: floor-to-zero
      points, redeem exceeding balance rejected, adjustment exceeding balance rejected, redeem
      exceeding entry price rejected)

**Tests**: unit
**Gate**: full

**Commit**: `feat(loyalty): add LoyaltyPointService with earn/redeem/adjust/reverse logic`

---

### T5: Wire `LoyaltyPointService` into `DailyServiceEntryController` [P]

**What**: In `store()`: after creating the entry, if the org has `loyalty_enabled` and
`payment_status === 'paid'`, call `LoyaltyPointService::earn()`; if the request includes
`loyalty_points_redeemed`, call `redeem()` before computing `professional_amount` (so commission
uses `original_amount` when a redemption happened, `gross_amount` otherwise). In `update()`:
compare old/new `payment_status`/`gross_amount` to decide whether to call `earn()` (pending→paid),
`reverseForEntry()` (paid→pending), or `adjustEarnedDelta()` (paid→paid amount change). In
`destroy()`: call `reverseForEntry()` before soft-deleting. Add `loyalty_points_redeemed` to the
validated fields in both `store()` and `update()` (`sometimes|integer|min:1`).

**Where**: `app/Http/Controllers/Api/DailyServiceEntryController.php`,
`tests/Feature/Api/DailyServiceEntryApiTest.php` (or the closest existing feature test file for
this controller — extend it, don't create a parallel one)
**Depends on**: T4
**Reuses**: `LoyaltyPointService` (T4)
**Requirement**: LOYALTY-02, LOYALTY-03, LOYALTY-04, LOYALTY-05, LOYALTY-07, LOYALTY-08

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] Creating a paid entry in a loyalty-enabled org credits points (integration through the real
      HTTP endpoint, not just the service in isolation)
- [ ] Editing payment_status paid→pending reverses points; pending→paid credits them
- [ ] Editing `gross_amount` on a paid entry adjusts points by the delta
- [ ] Deleting an entry reverses/refunds whatever it holds
- [ ] Sending `loyalty_points_redeemed` on `store`/`update` applies the discount and preserves
      `original_amount` for commission math
- [ ] A `ReportsController` summary computed before/after this change for the same fixture data
      shows unchanged `revenue`/`profit` semantics when no redemption occurred (regression guard
      for LOYALTY-08 — zero query changes needed there)
- [ ] Gate check passes: `php artisan test --filter=DailyServiceEntryApiTest`
- [ ] Test count: at least 6 new tests added to the existing file (one per bullet above)

**Tests**: feature
**Gate**: full

**Commit**: `feat(loyalty): wire earn/redeem/reverse into DailyServiceEntryController`

---

### T6: `LoyaltyAdjustmentController` + route

**What**: New `POST /api/customers/{customer}/loyalty-adjustments` endpoint. New Form Request
`AdjustLoyaltyPointsRequest` validating `points: required|integer|not_in:0` and
`reason: required|string|max:500`. Controller authorizes via the existing admin-gate pattern
(mirror how `ProfessionalController`/`ReportsController::professionalsPerformance` check
`$user->isAdmin($organizationId)`), then delegates to `LoyaltyPointService::adjust()`.

**Where**: `app/Http/Controllers/Api/LoyaltyAdjustmentController.php`,
`app/Http/Requests/AdjustLoyaltyPointsRequest.php`, `routes/api.php`,
`tests/Feature/Api/LoyaltyAdjustmentApiTest.php`
**Depends on**: T4
**Reuses**: `LoyaltyPointService::adjust()` (T4), admin-gate pattern from `ProfessionalController`
**Requirement**: LOYALTY-09, LOYALTY-10

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] Non-admin attendant gets 403
- [ ] Missing/empty `reason` gets 422
- [ ] Adjustment that would go negative gets 422 (message matches `LoyaltyPointService::adjust()`)
- [ ] Valid adjustment returns 201 and the ledger row has the actor + reason recorded
- [ ] Gate check passes: `php artisan test --filter=LoyaltyAdjustmentApiTest`
- [ ] Test count: at least 4 new tests (one per bullet above)

**Tests**: feature
**Gate**: quick

**Commit**: `feat(loyalty): add manual point adjustment endpoint`

---

### T7: `OrganizationLoyaltySettingsController` + route

**What**: New `GET/PUT /api/organization/loyalty-settings` endpoints reading/writing
`loyalty_enabled`/`loyalty_points_per_currency_unit` on the current tenant. Admin-only (same gate
pattern as T6). Form Request validates `enabled: boolean`,
`points_per_currency_unit: numeric|min:0.01|max:100`.

**Where**: `app/Http/Controllers/Api/OrganizationLoyaltySettingsController.php`,
`app/Http/Requests/UpdateLoyaltySettingsRequest.php`, `routes/api.php`,
`tests/Feature/Api/OrganizationLoyaltySettingsApiTest.php`
**Depends on**: T6 (sequenced after T6 purely to avoid two tasks concurrently editing
`routes/api.php` — no logical dependency on T6's content, only needs T1)
**Reuses**: `Organization` columns from T1, admin-gate pattern
**Requirement**: LOYALTY-01

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] `GET` returns current settings for the tenant
- [ ] `PUT` updates both fields, non-admin gets 403
- [ ] Invalid ratio (e.g. 0 or negative) gets 422
- [ ] Gate check passes: `php artisan test --filter=OrganizationLoyaltySettingsApiTest`
- [ ] Test count: at least 4 new tests

**Tests**: feature
**Gate**: quick

**Commit**: `feat(loyalty): add organization loyalty settings endpoint`

---

### T8: Extend `CustomerController::show()` with balance + history [P]

**What**: Add `loyalty_balance` (via `LoyaltyPointService::balanceFor()`) to the existing `stats`
array, and a new paginated `loyalty_history` block (same `?page=` pagination convention as the
existing `appointments`/`daily_service_entries` blocks from v0.6.0) listing that customer's
`LoyaltyPointTransaction` rows, newest first.

**Where**: `app/Http/Controllers/Api/CustomerController.php`,
`tests/Feature/Api/CustomerApiTest.php` (extend existing file)
**Depends on**: T4
**Reuses**: `LoyaltyPointService::balanceFor()` (T4), existing pagination pattern from v0.6.0
**Requirement**: LOYALTY-11

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] `GET /api/customers/{id}` response includes `stats.loyalty_balance`
- [ ] Response includes paginated `loyalty_history` (50 per page, same as other history blocks)
- [ ] Customer with zero ledger rows shows balance `0` and empty history, not an error
- [ ] Gate check passes: `php artisan test --filter=CustomerApiTest`
- [ ] Test count: at least 3 new tests added to the existing file

**Tests**: feature
**Gate**: quick

**Commit**: `feat(loyalty): expose loyalty balance and history on customer endpoint`

---

### T9: Settings.vue — "Fidelização" tab [P]

**What**: New tab in `Settings.vue` (admin-only, following the existing tab pattern in that file)
with a toggle for `loyalty_enabled` and a numeric input for `loyalty_points_per_currency_unit`,
calling the T7 endpoints via the existing `useApi` composable pattern.

**Where**: `resources/js/Pages/Settings.vue`
**Depends on**: T7
**Reuses**: existing tab structure in `Settings.vue`, `useApi` composable
**Requirement**: LOYALTY-01

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] Non-admin users don't see the tab (or see it disabled — match whatever existing tabs in this
      file already do for admin-only sections, if any precedent exists; otherwise hide entirely)
- [ ] Toggling + saving the ratio calls `PUT /api/organization/loyalty-settings` and reflects the
      saved state on reload
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: build-only
**Gate**: build

**Commit**: `feat(loyalty): add loyalty settings tab to Settings page`

---

### T10: Customer.vue — balance, history, and manual adjustment UI [P]

**What**: In the existing "Histórico" section of `Customer.vue` (added in v0.6.0), add a loyalty
balance display and a paginated ledger list (reusing the same pagination UI pattern as the
appointments/entries tables already there), plus an admin-only "Ajustar pontos" action (points +
reason) calling the T6 endpoint.

**Where**: `resources/js/Pages/Customer.vue`
**Depends on**: T6, T8
**Reuses**: existing "Histórico" section pattern from v0.6.0 (stats cards + pagination)
**Requirement**: LOYALTY-11, LOYALTY-09

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] Balance and paginated history render from the T8 response shape
- [ ] Manual adjustment form validates a non-empty reason client-side before submit (server still
      enforces it regardless)
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: build-only
**Gate**: build

**Commit**: `feat(loyalty): show balance, history, and manual adjustment on Customer page`

---

### T11: DailyEntries.vue — redemption input on the entry form [P]

**What**: Add an optional "Pontos a resgatar" numeric input to the create/edit entry form in
`DailyEntries.vue`, shown only when the customer has a positive balance and the org has the
program enabled; displays the resulting discount preview (`points ÷ ratio`) before submit.

**Where**: `resources/js/Pages/DailyEntries.vue`
**Depends on**: T5
**Reuses**: existing form patterns in `DailyEntries.vue`
**Requirement**: LOYALTY-05

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] Input hidden when org has loyalty disabled or customer has 0 balance
- [ ] Submitting sends `loyalty_points_redeemed` to the T5-updated endpoint
- [ ] Discount preview matches what the backend will actually apply (same ratio math)
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: build-only
**Gate**: build

**Commit**: `feat(loyalty): add point redemption input to daily entry form`

---

### T12: Full-suite verification + roadmap/state update

**What**: Run the complete verification gate end-to-end. Update `.specs/project/ROADMAP.md` to add
this feature as shipped (next version after v0.6.1), and `.specs/project/STATE.md` with a new
`AD-00X` decision entry summarizing the feature and the key `gross_amount`-becomes-net design
decision.

**Where**: `.specs/project/ROADMAP.md`, `.specs/project/STATE.md`
**Depends on**: T9, T10, T11
**Reuses**: n/a
**Requirement**: all LOYALTY-* (final verification)

**Tools**: MCP: NONE / Skill: NONE

**Done when**:
- [ ] `composer run test` passes 100%, test count higher than baseline by the sum of all new tests
      added across T1-T8
- [ ] `npm run check:imports` passes
- [ ] `npm run build` passes
- [ ] Manually re-derive one `ReportsController` summary for a fixture period with a redeemed-points
      entry and confirm `revenue`/`profit` reflect the net (post-discount) amount, not the
      pre-discount `original_amount` (final LOYALTY-08 sanity check beyond automated tests)
- [ ] `.specs/project/ROADMAP.md` has a new shipped entry
- [ ] `.specs/project/STATE.md` has a new `AD-00X` entry

**Tests**: feature (full regression)
**Gate**: full

**Commit**: `docs(roadmap): mark loyalty-points as shipped`

---

## Parallel Execution Map

```
Phase 1 (Parallel):
  ├── T1 [P] — organizations columns
  ├── T2 [P] — daily_service_entries columns
  └── T3 [P] — loyalty_point_transactions table + model

Phase 2 (Sequential):
  T1,T2,T3 complete, then:
    T4 — LoyaltyPointService

Phase 3 (Parallel):
  T4 complete, then:
    ├── T5 [P] — wire into DailyServiceEntryController
    └── T8 [P] — extend CustomerController::show()

Phase 4 (Sequential — shared routes/api.php):
  T4 complete, then:
    T6 — LoyaltyAdjustmentController + route
    T6 done, then:
    T7 — OrganizationLoyaltySettingsController + route

Phase 5 (Parallel):
  T7 done, T6+T8 done, T5 done, then:
    ├── T9 [P] — Settings.vue tab (needs T7)
    ├── T10 [P] — Customer.vue UI (needs T6, T8)
    └── T11 [P] — DailyEntries.vue redemption input (needs T5)

Phase 6 (Sequential):
  T9, T10, T11 complete, then:
    T12 — final verification + roadmap/state update
```

---

## Task Granularity Check

| Task | Scope | Status |
| --- | --- | --- |
| T1: organizations columns | 1 migration + 1 model | ✅ Granular |
| T2: daily_service_entries columns | 1 migration + 1 model | ✅ Granular |
| T3: loyalty_point_transactions | 1 migration + 1 model + 1 factory, same concern | ✅ Granular (cohesive new-table set) |
| T4: LoyaltyPointService | 1 service, 6 cohesive methods | ✅ Granular (single class, one responsibility) |
| T5: wire into DailyServiceEntryController | 1 controller | ✅ Granular |
| T6: LoyaltyAdjustmentController | 1 controller + 1 request + 1 route block | ✅ Granular (cohesive new-endpoint set) |
| T7: OrganizationLoyaltySettingsController | 1 controller + 1 request + 1 route block | ✅ Granular (cohesive new-endpoint set) |
| T8: extend CustomerController::show() | 1 controller method | ✅ Granular |
| T9: Settings.vue tab | 1 file | ✅ Granular |
| T10: Customer.vue UI | 1 file | ✅ Granular |
| T11: DailyEntries.vue input | 1 file | ✅ Granular |
| T12: final verification | docs only, no code | ✅ Granular |

---

## Diagram-Definition Cross-Check

| Task | Depends On (task body) | Diagram Shows | Status |
| --- | --- | --- | --- |
| T1 | None | Phase 1 parallel | ✅ Match |
| T2 | None | Phase 1 parallel | ✅ Match |
| T3 | None | Phase 1 parallel | ✅ Match |
| T4 | T1, T2, T3 | T1,T2,T3 → T4 | ✅ Match |
| T5 | T4 | T4 → T5 [P] | ✅ Match |
| T8 | T4 | T4 → T8 [P] | ✅ Match |
| T6 | T4 | T4 → T6 | ✅ Match |
| T7 | T6 | T6 → T7 | ✅ Match |
| T9 | T7 | T7 → T9 [P] | ✅ Match |
| T10 | T6, T8 | T6+T8 → T10 [P] | ✅ Match |
| T11 | T5 | T5 → T11 [P] | ✅ Match |
| T12 | T9, T10, T11 | T9,T10,T11 → T12 | ✅ Match |

---

## Test Co-location Validation

| Task | Code Layer Created/Modified | Matrix Requires | Task Says | Status |
| --- | --- | --- | --- | --- |
| T1: organizations columns | Migration/Model | feature | feature | ✅ OK |
| T2: daily_service_entries columns | Migration/Model | feature | feature | ✅ OK |
| T3: loyalty_point_transactions | Migration/Model | feature → using unit here since it's a brand-new model with no existing controller touching it yet, closest to isolated model-relation testing | unit | ✅ OK (model-only, no HTTP layer exists yet at this point) |
| T4: LoyaltyPointService | Service | unit | unit | ✅ OK |
| T5: DailyServiceEntryController wiring | Controller | feature | feature | ✅ OK |
| T6: LoyaltyAdjustmentController | Controller | feature | feature | ✅ OK |
| T7: OrganizationLoyaltySettingsController | Controller | feature | feature | ✅ OK |
| T8: CustomerController extension | Controller | feature | feature | ✅ OK |
| T9: Settings.vue | Vue component | build-only | build-only | ✅ OK |
| T10: Customer.vue | Vue component | build-only | build-only | ✅ OK |
| T11: DailyEntries.vue | Vue component | build-only | build-only | ✅ OK |
| T12: final verification | Docs + full regression | feature (full gate) | feature | ✅ OK |

All checks pass — no restructuring needed before presenting.

---

## Tools Question

- **Available MCPs**: `context7` (library docs — not expected to be needed here, this is pure
  Laravel/Vue business logic with no new library, but available if any Eloquent/Inertia edge case
  needs verification against current docs).
- **Available Skills**: `tlc-spec-driven` (this workflow) only.

Default plan: implement T1–T3 via parallel sub-agents, T4 alone, T5+T8 via parallel sub-agents, T6
then T7 sequentially, T9+T10+T11 via parallel sub-agents, T12 last. Confirm before I start Execute.
