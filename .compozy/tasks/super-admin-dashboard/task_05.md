---
status: completed
title: "Refactor CreateNewUser to call BillingProvider::startTrial instead of writing organizations.plan directly"
type: refactor
complexity: low
dependencies:
    - task_04
---

# Task 05: Refactor CreateNewUser to call BillingProvider::startTrial instead of writing organizations.plan directly

## Overview

A small but important refactor: the registration flow in `app/Actions/Fortify/CreateNewUser.php` currently writes `organizations.plan = 'trial'` and `organizations.status = 'active'` directly. After the `BillingProvider` interface exists (task_04), the registration must go through the provider so that the source of truth is consistent and so that future Asaas/Stripe adapters can hook into the trial-start lifecycle. This is a 1-file change that preserves existing behavior.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST inject `BillingProvider` into `CreateNewUser` via constructor (or via `app()` if no constructor exists)
- MUST replace the direct `Organization::create([..., 'plan' => 'trial', 'status' => 'active'])` with: create the org with default `'status' = 'active'`, then call `$this->billing->startTrial($organization, $trialPlan, $trialEndsAt)` which mirrors the org status
- MUST resolve the trial `Plan` by `slug = 'basic'` (the cheapest plan; the founder can change this in a future task)
- MUST compute `$trialEndsAt` as `now()->addDays(14)` (a sensible default; matches industry norms and the PRD's "trial" status)
- MUST wrap the new flow in the existing `DB::transaction` so the org row, the user-org attachment, the subscription row, and the reconsent logic are atomic
- MUST NOT change the user-visible registration behavior (same data, same redirect, same email, same session)
- MUST NOT change the `Organization::create` signature; the org is still created first, then the subscription is started via the provider
</requirements>

## Subtasks

- [ ] 5.1 Inject `BillingProvider` into `CreateNewUser`
- [ ] 5.2 Replace the direct `plan`/`status` writes with a `startTrial` call after the org is created
- [ ] 5.3 Resolve the trial `Plan` by `slug = 'basic'` (assume it exists; the seeder from task_03 inserts it)
- [ ] 5.4 Compute `$trialEndsAt` as `now()->addDays(14)`
- [ ] 5.5 Wrap the new flow in the existing `DB::transaction`

## Implementation Details

See TechSpec "Impact Analysis" (`CreateNewUser` is the only file that needs a meaningful modification for billing).

The existing `TenantManager::setCurrentTenant($organization)` call after the org is created must remain — it is required for the rest of the registration flow (e.g., `ExpenseCategory::seedDefaultsForCurrentTenant()`). The `startTrial` call happens between the org create and the tenant set, or inside the transaction, with the org's id already set.

The `Plan` lookup must use `Plan::where('slug', 'basic')->firstOrFail()` (or equivalent). If the plan is not found, a clear error should propagate (the test suite seeds plans, so this is safe).

### Relevant Files
- `app/Actions/Fortify/CreateNewUser.php` — the only file modified in this task

### Dependent Files
- `app/Services/Billing/ManualBillingProvider.php` (from task_04) — the provider implementation
- `database/seeders/PlanSeeder.php` (from task_03) — ensures a `basic` plan exists for the trial
- `tests/Feature/Auth/RegistrationTest.php` (or equivalent) — should be updated to assert the new flow

### Related ADRs
- [ADR-004: Pluggable Billing via BillingProvider Interface](../adrs/adr-004.md) — establishes the "registration must go through the provider" decision; the source-of-truth consistency rationale is documented there

## Deliverables

- Updated `CreateNewUser` that uses `BillingProvider::startTrial`
- A registration integration test that asserts the new `Subscription` row is created with `status='trialing'` and `trial_ends_at=now()+14d` **(REQUIRED)**

## Tests

- Unit tests:
  - [ ] (No new unit tests — this is a refactor of an integration path)
- Integration tests:
  - [ ] Registering a new user via the registration endpoint creates an `Organization` with `status='trial'` (mirrored from the new subscription)
  - [ ] Registering a new user creates a `Subscription` row with `status='trialing'`, `plan_id` pointing to the `basic` plan, and `trial_ends_at` approximately 14 days from now
  - [ ] Registering a new user does NOT change the existing user-org attachment behavior (the user is still attached as `'admin'` to the new org)
  - [ ] When the `basic` plan is missing (seeded out), registration fails with a clear error
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- New registrations produce a `Subscription` row with `provider='manual'`, `status='trialing'`, `trial_ends_at ≈ now()+14d`
- The org row is correctly mirrored (`status='trial'`, `plan='basic'`)
- The 97-test baseline still passes; registration is functionally unchanged from the user's perspective
- No direct `'plan' => 'trial'` or `'status' => 'active'` writes remain in `CreateNewUser`
