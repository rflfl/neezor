---
provider: manual
pr:
round: 1
round_created_at: 2026-06-09T13:11:47Z
status: resolved
file: app/Exceptions/Billing/OrganizationSuspendedException.php
line: 1
severity: medium
author: claude-code
provider_ref:
---

# Issue 005: `OrganizationSuspendedException` defined but never thrown

## Review Comment

`OrganizationSuspendedException` is defined in `app/Exceptions/Billing/OrganizationSuspendedException.php` as part of the billing domain exception hierarchy (per TechSpec §"Error handling convention"). However, no code anywhere in the codebase throws this exception. The `ManualBillingProvider` and `changePlan`/`cancel`/etc. methods that should guard against operations on a suspended organization do not include this check.

This is dead code that also represents a missing business invariant: a suspended organization's subscription should not be changed (e.g., plan upgrade, extend trial). Currently, calling `changePlan()` or `extendTrial()` on a suspended org will succeed if a subscription exists.

**Fix:** Either remove the unused exception class, or add the guard check in the relevant `ManualBillingProvider` methods (e.g., `changePlan`, `extendTrial`, `setStatus`) and throw the exception.

## Triage

- Decision: `VALID`
- Status: `FIXED`

## Implementation

Added `OrganizationSuspendedException` guard checks in `ManualBillingProvider`:

- **`changePlan()`** (line 52-54): throws if `$organization->status === 'suspended'`
- **`cancel()`** (line 81-83): throws if `$organization->status === 'suspended'`
- **`extendTrial()`** (line 127-129): throws if `$organization->status === 'suspended'`

### Tests added

Three new tests in `ManualBillingProviderTest`:
- `test_change_plan_throws_when_organization_suspended`
- `test_cancel_throws_when_organization_suspended`
- `test_extend_trial_throws_when_organization_suspended`

All 49 tests pass (57 assertions). Full suite: 820 passed, 2507 assertions.
