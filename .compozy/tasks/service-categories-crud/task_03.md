---
status: completed
title: Policies + Factories for the two category models
type: backend
complexity: low
dependencies:
    - task_02
---

# Task 03: Policies + Factories for the two category models

## Overview
Add the two Policies that gate category CRUD (admin-only for mutations) and the two Factories that enable tests and seeders to create category records. The policies follow the `ServicePackageTemplatePolicy` precedent (admin-gated mutations), and the factories follow the project pattern of leaving `organization_id` out of the array so the trait auto-fills it.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `app/Policies/ServiceCategoryPolicy.php` and `app/Policies/ExpenseCategoryPolicy.php`
- MUST use the `HandlesAuthorization` trait
- MUST implement `viewAny(User $user): bool` returning `TenantManager::getTenantId() !== null` and user belongs to that org
- MUST implement `view(User $user, ServiceCategory|ExpenseCategory $category): bool` returning `$user->belongsToOrganization($category->organization_id)`
- MUST implement `create(User $user): bool` returning `$user->isAdmin(TenantManager::getTenantId())` (admin-only per ADR)
- MUST implement `update(User $user, $category): bool` returning `$user->isAdmin($category->organization_id)`
- MUST implement `delete(User $user, $category): bool` returning `$user->isAdmin($category->organization_id)`
- MUST register both policies in `AuthServiceProvider` (or wherever the project registers policies — verify location)
- MUST create `database/factories/ServiceCategoryFactory.php` with `name => $this->faker->unique()->word()` in the `definition()` array
- MUST create `database/factories/ExpenseCategoryFactory.php` mirroring the service category factory
- MUST NOT include `organization_id` in either factory's `definition()` array
</requirements>

## Subtasks
- [ ] 03.1 Create `app/Policies/ServiceCategoryPolicy.php` with the five methods above
- [ ] 03.2 Create `app/Policies/ExpenseCategoryPolicy.php` mirroring ServiceCategoryPolicy
- [ ] 03.3 Register the two policies in the policy registry (verify whether `AuthServiceProvider`, `AppServiceProvider`, or auto-discovery is used)
- [ ] 03.4 Create `database/factories/ServiceCategoryFactory.php` with the unique-word `name` definition
- [ ] 03.5 Create `database/factories/ExpenseCategoryFactory.php` with the same shape
- [ ] 03.6 Add policy tests asserting admin can create/update/delete and attendant cannot (initial version in `ServiceCategoryApiTest.php`)
- [ ] 03.7 Add factory tests asserting `ServiceCategory::factory()->create()` works inside a tenant and that the global scope is auto-applied

## Implementation Details
See TechSpec "Policies" + "Testing Approach" sections. The admin-only pattern is documented in [ADR-001](../adrs/adr-001.md) § "Implementation Notes".

### Relevant Files
- `app/Policies/ServicePackageTemplatePolicy.php` — admin-gated precedent; reference for the `isAdmin` check pattern
- `app/Policies/ServicePolicy.php` — basic tenant-only precedent; reference for `belongsToOrganization` checks
- `database/factories/ServiceFactory.php` — reference for factory structure (note: percent-sum business invariant does NOT apply to categories)
- `database/factories/MonthlyExpenseFactory.php` — simpler reference (no business invariant)
- `database/factories/UserFactory.php` — reference for `configure()` and `afterCreating` patterns (not needed for category factories)
- `app/Providers/AppServiceProvider.php` or `app/Providers/AuthServiceProvider.php` — wherever policies are registered; verify before adding

### Dependent Files
- `app/Http/Controllers/Api/ServiceCategoryController.php` (task_05) — calls `$this->authorize(...)` on these policies
- `app/Http/Controllers/Api/ExpenseCategoryController.php` (task_05) — same
- `database/seeders/DatabaseSeeder.php` (task_09) — may use the new factories for seed data
- `tests/Feature/Api/ServiceCategoryApiTest.php` (task_16) — uses factories and asserts policy

### Related ADRs
- [ADR-001: Dedicated Category CRUDs](../adrs/adr-001.md) — Mandates admin-only category mutations

## Deliverables
- Two new policy files
- Two new factory files
- Policy registry updated (if registry is used)
- Initial policy/factory assertions in the API test files

## Tests
- Unit tests:
  - [ ] N/A — Laravel policies are tested via HTTP integration tests
- Integration tests:
  - [ ] Admin user can call `POST /api/service-categories` → 201
  - [ ] Attendant user (non-admin) calls `POST /api/service-categories` → 403
  - [ ] Cross-tenant user cannot `view` another tenant's category
  - [ ] `ServiceCategory::factory()->create()` succeeds and `assertDatabaseHas` matches the expected name and `organization_id`
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- Both policies exist and are registered
- Both factories work in tests without manually setting `organization_id`
- Admin-only mutations are enforced at the HTTP layer
- No existing tests break
