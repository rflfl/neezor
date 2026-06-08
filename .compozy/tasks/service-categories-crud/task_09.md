---
status: completed
title: Update ServiceFactory + MonthlyExpenseFactory + DatabaseSeeder
type: backend
complexity: medium
dependencies:
  - task_06
---

# Task 09: Update ServiceFactory + MonthlyExpenseFactory + DatabaseSeeder

## Overview
Update the two parent factories to optionally attach a random category on creation, and update `DatabaseSeeder` to seed `ServiceCategory` and `ExpenseCategory` records and attach them to the seeded services/expenses. The goal is to keep tests and dev data realistic without forcing every seeded/created record to have a category.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST modify `database/factories/ServiceFactory.php` to add an `afterCreating` callback that creates a `ServiceCategory` and attaches it via `$service->categories()->attach($category->id)` UNLESS the factory was called with a `without_category` flag (state method)
- MUST mirror the same pattern in `database/factories/MonthlyExpenseFactory.php`
- MUST add a `withoutCategory()` state method to both factories that skips the attach
- MUST update `database/seeders/DatabaseSeeder.php` to call `ServiceCategory::factory()->count(5)->create()` and `ExpenseCategory::factory()->count(12)->create()` BEFORE creating the existing seeded services/expenses
- MUST update the existing `$servicesData` array in `DatabaseSeeder` (lines 62-75) to include `category_ids` (after the categories exist), OR change the seeder to attach categories post-hoc in a loop
- MUST NOT remove any existing seed data; only enrich it
- MUST NOT change the existing `organization_id` auto-fill behavior in the factories
- SHOULD leave the `UserFactory` unchanged

</requirements>

## Subtasks
- [ ] 09.1 Modify `ServiceFactory` to add an `afterCreating` callback that creates and attaches a random category by default
- [ ] 09.2 Add a `withoutCategory()` state method to `ServiceFactory`
- [ ] 09.3 Mirror both changes in `MonthlyExpenseFactory`
- [ ] 09.4 Add `ServiceCategory::factory()->count(5)->create()` and `ExpenseCategory::factory()->count(12)->create()` to `DatabaseSeeder` BEFORE the existing service/expense creation loops
- [ ] 09.5 Update the seeder's service creation loop to attach a random category to each seeded service
- [ ] 09.6 Update the seeder's expense creation loop to attach a random category to each seeded expense
- [ ] 09.7 Run `composer run test` to confirm all existing tests still pass (the factories now attach categories by default, which doesn't break anything but adds pivot rows)
- [ ] 09.8 Run `php artisan db:seed --class=DatabaseSeeder` in a fresh test environment to confirm seed runs cleanly

## Implementation Details
See TechSpec "Impact Analysis" + "Development Sequencing" → step 18 sections. The `afterCreating` callback pattern is established in `UserFactory::configure()` (line 45-54).

### Relevant Files
- `database/factories/ServiceFactory.php` — target; currently has no `configure()` / `afterCreating`
- `database/factories/MonthlyExpenseFactory.php` — target; currently has no `configure()` / `afterCreating`
- `database/factories/UserFactory.php:45-54` — reference for the `configure()` / `afterCreating` pattern
- `database/seeders/DatabaseSeeder.php` — target; lines 62-75 contain the `$servicesData` array and lines 80+ create services
- `database/seeders/ProductionSeeder.php` — NOT a target; production seeder is intentionally minimal

### Dependent Files
- `app/Models/Service.php` (task_06) — provides the `categories()` relation the factory's `afterCreating` uses
- `app/Models/MonthlyExpense.php` (task_06) — same
- `app/Models/ServiceCategory.php` (task_02) — created by the factory's `afterCreating`
- `app/Models/ExpenseCategory.php` (task_02) — same

### Related ADRs
- None directly; this is a test-data and dev-data task

## Deliverables
- `ServiceFactory.php` and `MonthlyExpenseFactory.php` updated per the spec
- `DatabaseSeeder.php` updated to seed categories and attach them
- `composer run test` still passes
- `db:seed` runs cleanly

## Tests
- Unit tests:
  - [ ] N/A — factories are tested via integration
- Integration tests:
  - [ ] `Service::factory()->create()` creates a service with at least one category attached
  - [ ] `Service::factory()->withoutCategory()->create()` creates a service with no categories
  - [ ] `MonthlyExpense::factory()->create()` creates an expense with at least one category attached
  - [ ] `MonthlyExpense::factory()->withoutCategory()->create()` creates an expense with no categories
  - [ ] `DatabaseSeeder` produces the expected count of service/expense categories (5/12)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- Both factories attach a random category by default and have a `withoutCategory()` opt-out
- `DatabaseSeeder` seeds categories and attaches them
- All existing tests still pass
- `db:seed` runs cleanly
