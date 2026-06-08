---
status: completed
title: "Eloquent models: ServiceCategory + ExpenseCategory"
type: backend
complexity: low
dependencies:
  - task_01
---

# Task 02: Eloquent models: ServiceCategory + ExpenseCategory

## Overview
Create the two Eloquent models `ServiceCategory` and `ExpenseCategory` and bind them to the tables from task_01. Each model follows the project's standard multi-tenant pattern (`HasFactory`, `SoftDeletes`, `BelongsToOrganization`) and declares the `belongsToMany` relation back to its parent entity. The models are the public surface other components depend on.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `app/Models/ServiceCategory.php` and `app/Models/ExpenseCategory.php`
- MUST apply the trait order `use HasFactory, SoftDeletes, BelongsToOrganization;` on both
- MUST declare `protected $fillable = ['name'];` on both
- MUST declare `protected $casts = [];` (empty unless a cast is needed)
- MUST declare a `belongsToMany` relation to `Service::class` via the `service_category_service` pivot, with `->withTimestamps()`, named `services()`
- MUST declare a `belongsToMany` relation to `MonthlyExpense::class` via the `expense_category_monthly_expense` pivot, with `->withTimestamps()`, named `monthlyExpenses()`
- MUST NOT put `organization_id` in `$fillable` (the trait auto-fills it)
- MUST NOT add a `booted()` event handler unless a true business invariant is required (none for MVP)
- MUST NOT add `withTrashed()` or extra `withPivot()` calls to the relations
</requirements>

## Subtasks
- [x] 02.1 Create `app/Models/ServiceCategory.php` with traits, `$fillable`, and `services()` relation
- [x] 02.2 Create `app/Models/ExpenseCategory.php` with traits, `$fillable`, and `monthlyExpenses()` relation
- [x] 02.3 Verify the global scope from `BelongsToOrganization` is applied (no manual `where('organization_id', ...)` needed in queries)
- [x] 02.4 Add model-level test in `tests/Feature/Api/ServiceCategoryApiTest.php` (initial skeleton) that asserts fillable, cast, and relation shape
- [ ] 02.5 ~~Run `php artisan tinker` mentally (or via test) to confirm `ServiceCategory::factory()->create()` works without a `BelongsToOrganization` error~~ — skipped: no factory exists yet (task_03)
- [x] 02.6 Run `php artisan test` to ensure no existing tests break

## Implementation Details
See TechSpec "Core Interfaces" section for the exact model bodies. The `BelongsToOrganization` trait is the project standard for all business entities.

### Relevant Files
- `app/Models/Service.php` — reference for the standard `HasFactory, SoftDeletes, BelongsToOrganization` trait order and `saving` event pattern (categories do NOT need a saving event)
- `app/Models/Organization.php` — already uses `belongsToMany`; reference for the pivot declaration style with `->withPivot('role')->withTimestamps()`
- `app/Models/User.php` — the inverse side of the only existing `belongsToMany`; reference for the inverse declaration
- `app/Models/Concerns/BelongsToOrganization.php` — the trait providing the global scope and `creating` event auto-fill; no changes required

### Dependent Files
- `app/Http/Controllers/Api/ServiceCategoryController.php` (created in task_05) — depends on `ServiceCategory::class`
- `app/Http/Controllers/Api/ExpenseCategoryController.php` (created in task_05) — depends on `ExpenseCategory::class`
- `app/Policies/ServiceCategoryPolicy.php` (task_03) — depends on `ServiceCategory::class`
- `app/Policies/ExpenseCategoryPolicy.php` (task_03) — depends on `ExpenseCategory::class`
- `database/factories/ServiceCategoryFactory.php` (task_03) — depends on `ServiceCategory::class`
- `database/factories/ExpenseCategoryFactory.php` (task_03) — depends on `ExpenseCategory::class`
- `database/migrations/2026_06_07_000001_migrate_legacy_categories_to_pivots.php` (task_10) — depends on both models

### Related ADRs
- [ADR-001: Dedicated Category CRUDs](../adrs/adr-001.md) — Source for the model split (service vs. expense)
- [ADR-003: Pivot Tables Without SoftDeletes + Hard-Delete Cascade](../adrs/adr-003.md) — Justifies the minimal `belongsToMany` declaration (no `withTrashed` or `withPivot` extras)

## Deliverables
- `app/Models/ServiceCategory.php` — new file
- `app/Models/ExpenseCategory.php` — new file
- Initial skeleton of `tests/Feature/Api/ServiceCategoryApiTest.php` (more tests in task_16)
- Initial skeleton of `tests/Feature/Api/ExpenseCategoryApiTest.php` (more tests in task_16)
- All existing tests still pass

## Tests
- Unit tests:
  - [ ] N/A — no business logic on the models to unit-test in isolation
- Integration tests:
  - [ ] `ServiceCategory::factory()->create()` succeeds and is auto-scoped to the current tenant (assert via `assertDatabaseHas`)
  - [ ] `ExpenseCategory::factory()->create()` succeeds and is auto-scoped to the current tenant
  - [ ] Global scope filters cross-tenant records out of `ServiceCategory::all()` and `ExpenseCategory::all()`
  - [ ] `category->services()` and `category->monthlyExpenses()` return `BelongsToMany` instances (relation shape assertion)
- Test coverage target: >=80% (PHPUnit)
- All tests must pass

## Success Criteria
- Both model files exist with the correct traits, fillable, and relations
- No existing tests break
- Initial model-shape tests pass
- Cross-tenant global-scope isolation works (no extra `where('organization_id', ...)` needed in queries)
