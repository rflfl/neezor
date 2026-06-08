# Task Memory: task_04.md

## Objective Snapshot
Create 4 Form Request classes (Store/Update for ServiceCategory and ExpenseCategory) with validation rules, Portuguese messages, and authorization check. Add initial validation tests.

## Important Decisions
- Added `messages()` to Update requests as well (task spec says "SHOULD"), matching StoreServicePackageTemplateRequest pattern
- Tests use direct Form Request instantiation (rules/messages/authorize assertions) since controllers don't exist yet — HTTP integration tests deferred to task_16

## Learnings
- Project convention: array-form rules, `authorize(): bool { return auth()->check(); }`, optional `messages()` with Portuguese text
- UpdateMonthlyExpenseRequest does NOT have `messages()` but StoreServicePackageTemplateRequest does — decided to add for consistency

## Files / Surfaces
- `app/Http/Requests/StoreServiceCategoryRequest.php` — new
- `app/Http/Requests/UpdateServiceCategoryRequest.php` — new
- `app/Http/Requests/StoreExpenseCategoryRequest.php` — new
- `app/Http/Requests/UpdateExpenseCategoryRequest.php` — new
- `tests/Feature/Api/ServiceCategoryApiTest.php` — modified (added 6 tests)
- `tests/Feature/Api/ExpenseCategoryApiTest.php` — modified (added 6 tests)

## Errors / Corrections
- None

## Ready for Next Run
Yes — 46/46 category tests pass. No regressions in unrelated tests.
