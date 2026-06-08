# Task Memory: task_03.md

Keep only task-local execution context here. Do not duplicate facts that are obvious from the repository, task file, PRD documents, or git history.

## Objective Snapshot

Created policies (ServiceCategoryPolicy + ExpenseCategoryPolicy), factories (ServiceCategoryFactory + ExpenseCategoryFactory), registered policies in AppServiceProvider, and added policy/factory tests to both API test files.

## Important Decisions

- Tested policies directly (unit-test style) instead of through HTTP endpoints, because routes/controllers don't exist yet (task_05). HTTP-level integration tests will be added in task_16.
- Used `clearCurrentTenant()` instead of `setCurrentTenant(null)` because `TenantManager::setCurrentTenant` has an `Organization` type hint.

## Learnings

- `TenantManager::setCurrentTenant()` accepts only `Organization`, not null. Use `clearCurrentTenant()` to unset.
- `UserFactory::configure()` has an `afterCreating` callback that auto-attaches user to current tenant as admin when `current_organization_id` is null. This means `User::factory()->create()` creates an admin for the current org by default. Tests that need attendant role must use a separate org for the `currentOrganization` relation and then explicitly attach to the target org with `attendant` role.

## Files / Surfaces

- Created: `app/Policies/ServiceCategoryPolicy.php`
- Created: `app/Policies/ExpenseCategoryPolicy.php`
- Created: `database/factories/ServiceCategoryFactory.php`
- Created: `database/factories/ExpenseCategoryFactory.php`
- Modified: `app/Providers/AppServiceProvider.php` (imports + Gate::policy registrations)
- Modified: `tests/Feature/Api/ServiceCategoryApiTest.php` (added setUp + 12 policy/factory tests)
- Modified: `tests/Feature/Api/ExpenseCategoryApiTest.php` (added setUp + 12 policy/factory tests)

## Errors / Corrections

- Initial tests used HTTP endpoints that return 404 (no routes yet). Fixed by testing policies directly.

## Ready for Next Run

Yes - all 34 category tests pass, full suite has no regressions from this task.
