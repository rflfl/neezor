---
status: completed
title: plans + subscriptions migrations + Plan + Subscription models + factories + PlanSeeder (3 launch plans)
type: backend
complexity: medium
dependencies: []
---

# Task 03: plans + subscriptions migrations + Plan + Subscription models + factories + PlanSeeder (3 launch plans)

## Overview

Creates the billing data layer: the `plans` table (global catalog of available plans), the `subscriptions` table (one per organization), their Eloquent models, factories for tests, and a seeder that loads three launch plans (`basic`, `pro`, `enterprise`) with TBD prices (set to `0` cents with a TODO so the founder can edit them via the admin UI later). This task is independent of the auth/UI work and can be built in parallel with task_01.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create a `plans` table migration with columns: `id`, `slug` (unique, 50), `name`, `price_cents` (unsignedBigInteger), `currency` (default `'BRL'`), `description` (nullable text), `is_active` (default `true`), `archived_at` (nullable), `timestamps`
- MUST create a `subscriptions` table migration with columns: `id`, `organization_id` (unique FK, cascadeOnDelete), `plan_id` (FK to `plans`), `status` (string 20), `trial_ends_at` (nullable timestamp), `current_period_start` (nullable), `current_period_end` (nullable), `provider` (default `'manual'`, 20), `provider_subscription_id` (nullable), `timestamps`, plus an index on `(organization_id, status)`
- MUST create `app/Models/Plan.php` with `$fillable` and `$casts` (e.g., `is_active` to `bool`, `archived_at` to `datetime`, `price_cents` to `integer`); MUST NOT use the `BelongsToOrganization` trait
- MUST create `app/Models/Subscription.php` with `$fillable`, `$casts`, and relations `organization()` and `plan()`; MUST use the `BelongsToOrganization` trait
- MUST add a query scope `active()` on `Plan` (where `is_active = true AND archived_at IS NULL`)
- MUST create `database/factories/PlanFactory.php` and `database/factories/SubscriptionFactory.php`
- MUST add a `PlanSeeder` that inserts three rows (`basic`, `pro`, `enterprise`) with `price_cents = 0` and a TODO comment that prices will be edited via the admin UI
- MUST register the `PlanSeeder` in `database/seeders/DatabaseSeeder.php` (do NOT add to `ProductionSeeder.php` per the ADR — super-admin/seed security note)
- MUST ensure the new migrations are additive and do not modify any existing column
</requirements>

## Subtasks

- [ ] 3.1 Create the `plans` table migration with the exact column list
- [ ] 3.2 Create the `subscriptions` table migration with the exact column list
- [ ] 3.3 Create the `Plan` model (no `BelongsToOrganization` trait, `$fillable`, `$casts`, `active()` scope)
- [ ] 3.4 Create the `Subscription` model (with `BelongsToOrganization` trait, `$fillable`, `$casts`, `organization()` + `plan()` relations)
- [ ] 3.5 Create `PlanFactory` and `SubscriptionFactory` (minimum required states for tests)
- [ ] 3.6 Create `PlanSeeder` with the three launch plans
- [ ] 3.7 Register `PlanSeeder::class` in `DatabaseSeeder::$this->call([...])`

## Implementation Details

See TechSpec "Data Models" (the `plans` and `subscriptions` table definitions) and "Component Overview" (the new Eloquent models).

Important: the existing `Organization::plan` and `Organization::status` columns are NOT removed; they remain as a denormalized write-through cache (per the TechSpec decision in this session). The new `subscriptions` table is the single source of truth; the org row is updated by the `BillingProvider` adapter (task_04).

`Plan` is a global model (no tenant scope) — it does NOT use `BelongsToOrganization`. This is the explicit, code-review-visible signal that plans are a global catalog.

`Subscription` uses `BelongsToOrganization` so that when a tenant context is set (e.g., during impersonation in task_10), the global scope filters to the current org automatically.

### Relevant Files
- `database/migrations/` — two new migrations with timestamps `2026_06_08_130100_*` and `2026_06_08_130200_*`
- `app/Models/Plan.php` — new file
- `app/Models/Subscription.php` — new file
- `database/factories/PlanFactory.php` — new file
- `database/factories/SubscriptionFactory.php` — new file
- `database/seeders/PlanSeeder.php` — new file
- `database/seeders/DatabaseSeeder.php` — register the seeder

### Dependent Files
- `app/Models/Organization.php` — no change; the existing `plan` and `status` columns remain
- `app/Actions/Fortify/CreateNewUser.php` — no change in this task; refactored in task_05 to call `BillingProvider::startTrial`
- `composer.json` — confirm `nesbot/carbon` is installed (used by `Carbon` casts); no new dependency

### Related ADRs
- [ADR-001: Pluggable Platform Console for Super-Admin](../adrs/adr-001.md) — establishes the `plans` table and seed data
- [ADR-004: Pluggable Billing via BillingProvider Interface](../adrs/adr-004.md) — defines the `Subscription` model contract and write-through to `Organization.plan`/`.status`

## Deliverables

- Two new migration files (plans, subscriptions)
- `Plan` model with the `active()` scope
- `Subscription` model with the two relations
- `PlanFactory` and `SubscriptionFactory`
- `PlanSeeder` with three rows (basic, pro, enterprise at 0 cents)
- `DatabaseSeeder` updated to call `PlanSeeder`
- Unit tests for the models **(REQUIRED)**
- Integration test for the seeder **(REQUIRED)**

## Tests

- Unit tests:
  - [ ] `Plan::active()` returns only rows where `is_active = true AND archived_at IS NULL` (assert with 3 rows: 2 active + 1 archived)
  - [ ] `Plan::$casts` returns `price_cents` as `int` and `archived_at` as a `Carbon` instance
  - [ ] `Subscription::plan()` resolves to the related `Plan` model
  - [ ] `Subscription::organization()` resolves to the related `Organization` model
- Integration tests:
  - [ ] `php artisan migrate` runs both new migrations successfully
  - [ ] `php artisan db:seed --class=PlanSeeder` inserts exactly three rows (`basic`, `pro`, `enterprise`)
  - [ ] `php artisan migrate:fresh --seed` succeeds with the new seeder registered
  - [ ] `Subscription::factory()->create(['organization_id' => $org->id])` persists and the FK constraint holds
  - [ ] Deleting an `Organization` cascades to its `Subscription` (the unique FK with `cascadeOnDelete`)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- `php artisan migrate:fresh --seed` succeeds; three plans exist with `slug IN ('basic', 'pro', 'enterprise')`
- `Plan` is queryable globally (no `BelongsToOrganization` scope)
- `Subscription` is queryable in the current tenant context when one is set (asserted by a test that sets `TenantManager::setCurrentTenant` and queries)
- Existing 97-test baseline still passes unchanged
