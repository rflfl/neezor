# Task Memory: task_05.md

Keep only task-local execution context here. Do not duplicate facts that are obvious from the repository, task file, PRD documents, or git history.

## Objective Snapshot

Refactored `CreateNewUser` to call `BillingProvider::startTrial` instead of writing `organizations.plan = 'trial'` directly. All registration tests updated and passing.

## Important Decisions

- `BillingProvider` injected via constructor (alongside existing `LegalService`)
- Org created with `status = 'active'` (no `plan` field); `startTrial` mirrors org to `status = 'trial'`, `plan = 'basic'`
- Plan resolved by `Plan::where('slug', 'basic')->firstOrFail()`
- `$trialEndsAt` computed as `now()->addDays(14)`
- `startTrial` call placed after org create but before user-org attachment (same transaction)

## Learnings

- RegistrationTest needs `PlanSeeder` seeded in `setUp()` because `RefreshDatabase` doesn't run seeders
- `test_registration_fails_when_basic_plan_is_missing` needs `$this->withoutExceptionHandling()` because Laravel test response handling catches exceptions thrown inside controllers

## Files / Surfaces

- `app/Actions/Fortify/CreateNewUser.php` — injected `BillingProvider`, replaced direct `plan`/`status` writes with `startTrial` call
- `tests/Feature/RegistrationTest.php` — seeded `PlanSeeder` in setUp, updated org assertions, added 3 new tests (subscription creation, user-admin attachment, plan-missing failure)

## Errors / Corrections

- `test_registration_fails_when_basic_plan_is_missing` initially failed: `ModelNotFoundException` was caught by Laravel's exception handler and converted to 500 response, so `expectException` never triggered. Fixed by adding `$this->withoutExceptionHandling()` to let the exception propagate.

## Ready for Next Run
