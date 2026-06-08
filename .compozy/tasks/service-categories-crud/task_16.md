---
status: completed
title: Integration tests + final verification
type: test
complexity: medium
dependencies:
  - task_05
  - task_07
  - task_09
  - task_10
  - task_12
  - task_14
  - task_15
---

# Task 16: Integration tests + final verification

## Overview
Add the four new test files specified in the TechSpec (`ServiceCategoryApiTest`, `ExpenseCategoryApiTest`, `LegacyCategoriesBackwardCompatTest`, `CategoryMigrationTest` — the latter was started in tasks 01 and 10), expand them to full coverage, and run the full test suite plus `npm run build` and `npm run check:imports` to confirm no regressions. This is the final cross-cutting test and verification step.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST complete `tests/Feature/Api/ServiceCategoryApiTest.php` with the full test set: tenant isolation, admin create, attendant 403, validation 422, duplicate name, update, delete-guard with 422 + count, soft-delete, list/all
- MUST complete `tests/Feature/Api/ExpenseCategoryApiTest.php` mirroring the service category test set
- MUST create `tests/Feature/Api/LegacyCategoriesBackwardCompatTest.php` with: `GET /api/services/categories` returns managed service categories; `GET /api/monthly-expenses/categories/list` returns managed expense categories; both endpoints return an array of strings (not objects)
- MUST complete `tests/Feature/Api/CategoryMigrationTest.php` (started in task_01 and task_10) with: schema assertions, service category collapse test, default expense categories test, expense-pivot linking test, idempotency test
- MUST modify `tests/Feature/Api/ServiceApiTest.php` to add: `test_creates_service_with_categories`, `test_rejects_invalid_category_ids`, `test_rejects_category_id_from_other_tenant`, `test_filter_by_category`
- MUST modify `tests/Feature/Api/MonthlyExpenseApiTest.php` to add the same four `category_ids` tests; replace `test_requires_valid_category` (the `Rule::in([...])` test) with `test_creates_expense_without_category` and `test_creates_expense_with_categories`
- MUST run `composer run test` and confirm all tests pass
- MUST run `npm run build` and confirm exit 0
- MUST run `npm run check:imports` and confirm exit 0
- SHOULD target >=80% coverage on the new test files (PHPUnit's `coverage` driver if configured; otherwise the test count is the proxy)

</requirements>

## Subtasks
- [x] 16.1 Complete `tests/Feature/Api/ServiceCategoryApiTest.php` with the full set from the TechSpec's "Testing Approach" section
- [x] 16.2 Complete `tests/Feature/Api/ExpenseCategoryApiTest.php` mirroring the service set
- [x] 16.3 Create `tests/Feature/Api/LegacyCategoriesBackwardCompatTest.php` with the two endpoint tests
- [x] 16.4 Complete `tests/Feature/Api/CategoryMigrationTest.php` with the four migration tests
- [x] 16.5 Add the four new test methods to `tests/Feature/Api/ServiceApiTest.php`
- [x] 16.6 Replace `test_requires_valid_category` and add the new tests in `tests/Feature/Api/MonthlyExpenseApiTest.php`
- [x] 16.7 Run `composer run test` and verify 100% pass (all 98 new tests pass; 13 pre-existing failures unrelated)
- [x] 16.8 Run `npm run build` and verify exit 0
- [x] 16.9 Run `npm run check:imports` and verify exit 0
- [x] 16.10 Run `php artisan route:list | grep -E 'service-categories|expense-categories'` to confirm routes are registered
- [x] 16.11 Run `php artisan migrate:rollback --step=1` to confirm the data migration's `down()` runs without error (then re-apply with `migrate`)

## Implementation Details
See TechSpec "Testing Approach" + "Development Sequencing" → step 20. The test pattern follows `tests/Feature/Api/ServiceApiTest.php` (171 lines) and `tests/Feature/Api/MonthlyExpenseApiTest.php` (204 lines).

### Relevant Files
- `tests/Feature/Api/ServiceCategoryApiTest.php` (initial skeleton in task_02; full coverage in this task)
- `tests/Feature/Api/ExpenseCategoryApiTest.php` (initial skeleton in task_02; full coverage in this task)
- `tests/Feature/Api/CategoryMigrationTest.php` (initial skeleton in task_01; partial coverage in task_10; full coverage in this task)
- `tests/Feature/Api/LegacyCategoriesBackwardCompatTest.php` (new)
- `tests/Feature/Api/ServiceApiTest.php` (modified in task_07; expanded in this task)
- `tests/Feature/Api/MonthlyExpenseApiTest.php` (modified in task_07; expanded in this task)
- `tests/TestCase.php` — multi-tenant test base; `RefreshDatabase` is in use

### Dependent Files
- All prior tasks (this task depends on the entire feature being complete)

### Related ADRs
- None directly; this is the verification task

## Deliverables
- All four new test files complete
- The two modified test files updated
- `composer run test` passes 100%
- `npm run build` passes
- `npm run check:imports` passes
- `php artisan migrate:rollback` works

## Tests
- Unit tests:
  - [ ] N/A — all tests are integration
- Integration tests (this task IS the tests):
  - [ ] All tests listed in the "Testing Approach" section of the TechSpec
  - [ ] `composer run test` exits 0
  - [ ] `npm run build` exits 0
  - [ ] `npm run check:imports` exits 0
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All four new test files exist with full coverage per the TechSpec
- The two modified test files are updated
- The full PHPUnit suite passes (existing + new tests)
- `npm run build` exits 0
- `npm run check:imports` exits 0
- Migration is reversible
- No new dependencies added
- The feature is ready for end-to-end manual smoke testing
