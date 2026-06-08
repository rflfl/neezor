---
status: completed
title: Add `categories()` belongsToMany to Service + MonthlyExpense
type: backend
complexity: low
dependencies:
  - task_01
---

# Task 06: Add `categories()` belongsToMany to Service + MonthlyExpense

## Overview
Add the inverse `categories()` `belongsToMany` relation to the existing `Service` and `MonthlyExpense` models. The relations use `withTimestamps()` and the pivot table names from task_01. This is the schema-level wiring that lets controllers and serializers eager-load the categories for a given service or expense.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add `public function categories(): BelongsToMany` to `app/Models/Service.php` pointing at `ServiceCategory::class` with pivot `service_category_service` and `->withTimestamps()`
- MUST add `public function categories(): BelongsToMany` to `app/Models/MonthlyExpense.php` pointing at `ExpenseCategory::class` with pivot `expense_category_monthly_expense` and `->withTimestamps()`
- MUST add the `BelongsToMany` import (`use Illuminate\Database\Eloquent\Relations\BelongsToMany;`) to both models
- MUST NOT add `organization_id` to `$fillable` or alter `$fillable` in any way
- MUST NOT modify the `booted()` event in `Service` (the percent-sum invariant still applies)
- MUST NOT touch the legacy `category` string column on either model
- SHOULD add a `use ServiceCategory;` / `use ExpenseCategory;` import in the model files
</requirements>

## Subtasks
- [x] 06.1 Add `use Illuminate\Database\Eloquent\Relations\BelongsToMany;` to `app/Models/Service.php`
- [x] 06.2 Add `use App\Models\ServiceCategory;` to `app/Models/Service.php`
- [x] 06.3 Add the `categories()` `belongsToMany` method to `Service` per the spec
- [x] 06.4 Add `use Illuminate\Database\Eloquent\Relations\BelongsToMany;` to `app/Models/MonthlyExpense.php`
- [x] 06.5 Add `use App\Models\ExpenseCategory;` to `app/Models/MonthlyExpense.php`
- [x] 06.6 Add the `categories()` `belongsToMany` method to `MonthlyExpense` per the spec
- [x] 06.7 Add tests asserting `categories()` is BelongsToMany, empty, attach, sync, load work
- [x] 06.8 Run `php artisan test` — all relevant tests pass; percent-sum invariant untouched

## Implementation Details
See TechSpec "Modified: services and monthly_expenses models" subsection under "Data Models". The relation declaration mirrors the existing `User::organizations()` pattern in `app/Models/User.php:76-81`.

### Relevant Files
- `app/Models/Service.php` — target file; current relations are `appointments()` and `dailyServiceEntries()`
- `app/Models/MonthlyExpense.php` — target file; currently has no relations
- `app/Models/User.php:76-81` — reference for the `belongsToMany` style with `->withPivot('role')->withTimestamps()` (categories do NOT need `withPivot`)
- `app/Models/Organization.php:27-32` — inverse-side reference

### Dependent Files
- `app/Http/Controllers/Api/ServiceController.php` (modified in task_07) — uses `Service::categories()->sync()` in `store`/`update`
- `app/Http/Controllers/Api/MonthlyExpenseController.php` (modified in task_07) — same for expenses
- `database/factories/ServiceFactory.php` (modified in task_09) — optionally attaches random categories
- `database/factories/MonthlyExpenseFactory.php` (modified in task_09) — same
- `database/migrations/2026_06_07_000001_migrate_legacy_categories_to_pivots.php` (task_10) — calls `Service::categories()->attach()` during data migration

### Related ADRs
- [ADR-001: Dedicated Category CRUDs](../adrs/adr-001.md) — Mandates the relation
- [ADR-003: Pivot Tables Without SoftDeletes + Hard-Delete Cascade](../adrs/adr-003.md) — Justifies the minimal `withTimestamps()` declaration

## Deliverables
- `app/Models/Service.php` updated with the new `categories()` relation
- `app/Models/MonthlyExpense.php` updated with the new `categories()` relation
- All existing tests still pass (no regression on the percent-sum business invariant)

## Tests
- Unit tests:
  - [x] N/A — relation is tested via integration
- Integration tests:
  - [x] `Service::factory()->create()->categories()->count() === 0` initially
  - [x] `$service->categories()->attach($categoryId)` succeeds
  - [x] `$service->categories()->sync([$id1, $id2])` replaces prior links
  - [x] `$service->load('categories')` returns the relation with id + name
  - [x] Same set for `MonthlyExpense`
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- Both relations exist and are typed correctly
- `sync()`, `attach()`, and `detach()` work as expected
- The Service `booted` percent-sum invariant is untouched
- No existing tests break
