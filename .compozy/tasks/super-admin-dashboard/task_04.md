---
status: completed
title: BillingProvider interface + ManualBillingProvider + AsaasBillingProvider + StripeBillingProvider stubs + BillingServiceProvider + config/billing.php
type: backend
complexity: high
dependencies:
  - task_03
---

# Task 04: BillingProvider interface + ManualBillingProvider + AsaasBillingProvider + StripeBillingProvider stubs + BillingServiceProvider + config/billing.php

## Overview

Implements the pluggable billing contract: defines the `BillingProvider` interface, ships the working `ManualBillingProvider` (the MVP default — all interface methods implemented, writes to `subscriptions` and mirrors to `Organization.plan`/`.status`), provides stub `AsaasBillingProvider` and `StripeBillingProvider` classes that throw on use, and wires them through a new `BillingServiceProvider` reading `config/billing.php` (with the `BILLING_DRIVER` env var). After this task, `app(BillingProvider::class)->driver()` returns `'manual'`, all interface methods are functional, and Phase 2's Asaas integration is a one-adapter change.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `app/Services/Billing/BillingProvider.php` interface with the methods listed in TechSpec "Core Interfaces" (referenced, not duplicated)
- MUST create `app/Services/Billing/ManualBillingProvider.php` implementing every method of the interface
  - `listPlans()` returns `Plan::active()->orderBy('price_cents')->get()->all()`
  - `getCurrentSubscription()` returns the latest `Subscription` for the org (or `null`)
  - `startTrial()` creates a new `Subscription` with `status='trialing'`, `trial_ends_at=$trialEndsAt`, mirrors `organizations.status='trial'`, returns the row
  - `changePlan()` updates `subscriptions.plan_id`, mirrors `organizations.plan` to the new plan's slug, returns the row
  - `cancel()` sets `subscriptions.status='canceled'`, mirrors `organizations.status='suspended'`, returns the row
  - `resume()` sets `subscriptions.status='active'`, mirrors `organizations.status='active'`, returns the row
  - `extendTrial()` updates `subscriptions.trial_ends_at`, returns the row; rejects with a domain exception if current status is not `trialing`
  - `recordManualEvent()` is a no-op for now (the audit log is the consumer in task_06; this method exists for interface parity)
  - `driver()` returns `'manual'`
- MUST create `app/Services/Billing/AsaasBillingProvider.php` and `StripeBillingProvider.php` stubs that throw `BadMethodCallException` on every method
- MUST create `app/Providers/BillingServiceProvider.php` with a `register()` method that binds `BillingProvider::class` as a singleton, resolving the FQCN from `config('billing.drivers')[config('billing.default')]`
- MUST register `BillingServiceProvider::class` in `bootstrap/providers.php`
- MUST create `config/billing.php` with `default` (env `BILLING_DRIVER`, default `'manual'`), `drivers` map, and stub `asaas`/`stripe` config keys (api_key, secret, webhook_secret) reading from env
- MUST ensure all mutating `ManualBillingProvider` methods wrap their work in `DB::transaction` so the subscription row and the org row are committed atomically
- MUST enforce the business invariant "cannot assign an archived plan" in `changePlan` (throw a domain exception)
- MUST NOT introduce new Composer dependencies (no `laravel/cashier`, no Asaas SDK)
</requirements>

## Subtasks

- [ ] 4.1 Create `BillingProvider` interface in `app/Services/Billing/`
- [ ] 4.2 Create `ManualBillingProvider` implementing every method with the write-through and transaction behaviors
- [ ] 4.3 Create the two stub classes (`AsaasBillingProvider`, `StripeBillingProvider`) that throw on use
- [ ] 4.4 Create `BillingServiceProvider` with the singleton binding
- [ ] 4.5 Create `config/billing.php` with the `default`, `drivers`, and stub config keys
- [ ] 4.6 Register the provider in `bootstrap/providers.php`
- [ ] 4.7 Add domain exceptions (`PlanArchivedException`, `OrganizationSuspendedException`, `NoActiveSubscriptionException`) under `app/Exceptions/Billing/` (or `app/Domain/Billing/`) for the invariants

## Implementation Details

See TechSpec "Core Interfaces" (`BillingProvider`) and "Impact Analysis" (`BillingServiceProvider`, `config/billing.php`).

The `ManualBillingProvider` constructor should accept no arguments; it resolves dependencies via Laravel's container. Methods take `Organization` and other model objects directly (no DTOs in MVP — YAGNI). Errors throw domain exceptions that controllers map to HTTP 422.

The two stub classes must throw `BadMethodCallException("Asaas integration is planned for Phase 2")` (and the Stripe equivalent) on every method. The stubs implement the interface fully (so the type system is happy) but throw immediately in every method.

### Relevant Files
- `app/Services/Billing/BillingProvider.php` — new file (interface)
- `app/Services/Billing/ManualBillingProvider.php` — new file
- `app/Services/Billing/AsaasBillingProvider.php` — new file (stub)
- `app/Services/Billing/StripeBillingProvider.php` — new file (stub)
- `app/Providers/BillingServiceProvider.php` — new file
- `config/billing.php` — new file
- `bootstrap/providers.php` — add the new provider
- `app/Exceptions/Billing/PlanArchivedException.php` (and 2 more) — new files

### Dependent Files
- `app/Models/Plan.php` and `app/Models/Subscription.php` (from task_03) — required for the provider to compile
- `app/Models/Organization.php` — target of the write-through mirror
- `phpunit.xml` — no change; the in-memory SQLite is already configured

### Related ADRs
- [ADR-001: Pluggable Platform Console for Super-Admin](../adrs/adr-001.md) — establishes the pluggable billing requirement
- [ADR-004: Pluggable Billing via BillingProvider Interface, ManualBillingProvider as MVP Default](../adrs/adr-004.md) — the central decision this task implements; the interface signature, the stub strategy, the write-through behavior, and the `BillingServiceProvider` binding are all from this ADR

## Deliverables

- `BillingProvider` interface file
- `ManualBillingProvider` class (full implementation, ~150 lines)
- Two stub provider classes
- `BillingServiceProvider` with the singleton binding
- `config/billing.php` with the `default`/`drivers`/stub config keys
- `bootstrap/providers.php` updated
- 3 domain exception classes
- Unit tests for `ManualBillingProvider` with 80%+ coverage **(REQUIRED)**
- Integration tests for the provider binding and write-through behavior **(REQUIRED)**

## Tests

- Unit tests (in `tests/Unit/Services/Billing/ManualBillingProviderTest.php`):
  - [ ] `listPlans()` returns 3 plans from the seeded catalog
  - [ ] `listPlans()` excludes archived plans
  - [ ] `getCurrentSubscription($org)` returns `null` for an org with no subscription
  - [ ] `getCurrentSubscription($org)` returns the row for an org with one
  - [ ] `startTrial($org, $plan, $trialEndsAt)` creates a `Subscription` with `status='trialing'` and `trial_ends_at=$trialEndsAt`
  - [ ] `startTrial()` mirrors `organizations.status='trial'` in the same transaction
  - [ ] `changePlan($org, $plan)` updates `subscriptions.plan_id` and mirrors `organizations.plan=$plan->slug`
  - [ ] `changePlan($org, $archivedPlan)` throws `PlanArchivedException`
  - [ ] `cancel($org)` sets `subscriptions.status='canceled'` and mirrors `organizations.status='suspended'`
  - [ ] `resume($org)` sets `subscriptions.status='active'` and mirrors `organizations.status='active'`
  - [ ] `extendTrial($org, $newEnd)` updates `subscriptions.trial_ends_at` when status is `trialing`
  - [ ] `extendTrial($org, $newEnd)` throws when status is not `trialing`
  - [ ] `driver()` returns `'manual'`
- Integration tests:
  - [ ] `app(BillingProvider::class)` resolves to `ManualBillingProvider` when `BILLING_DRIVER=manual`
  - [ ] `app(BillingProvider::class)` resolves to the Asaas stub (and its method throws) when `BILLING_DRIVER=asaas`
  - [ ] `app(BillingProvider::class)` is a singleton (same instance across two `app()` calls)
  - [ ] `AsaasBillingProvider::driver()` returns `'asaas'`
  - [ ] `StripeBillingProvider::driver()` returns `'stripe'`
  - [ ] `AsaasBillingProvider::listPlans()` throws `BadMethodCallException`
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- `app(BillingProvider::class)->driver()` returns `'manual'` in the default test env
- A `changePlan` call updates the `Subscription` row and the `Organization.plan` column in the same transaction (asserted by `assertDatabaseHas` on both tables)
- An attempt to call any method on the Asaas/Stripe stubs throws `BadMethodCallException`
- The `BillingServiceProvider` is registered in `bootstrap/providers.php` and runs without error on every request
- Existing 97-test baseline still passes unchanged
