# Task Memory: task_06.md

## Objective Snapshot
- Add `categories()` belongsToMany to Service and MonthlyExpense models

## Important Decisions
- Followed `User::organizations()` pattern: `belongsToMany(Class, 'pivot_table')->withTimestamps()`
- No `withPivot` needed per ADR-003
- Tests added to existing ServiceApiTest and MonthlyExpenseTest (integration style)

## Learnings
- `ServiceCategory` and `ExpenseCategory` already have the inverse `services()`/`monthlyExpenses()` relations since task_02
- Existing `Service::booted` percent-sum invariant is untouched and still passes

## Files / Surfaces
- `app/Models/Service.php` — added `BelongsToMany` import, `ServiceCategory` import, `categories()` method
- `app/Models/MonthlyExpense.php` — added `BelongsToMany` import, `ExpenseCategory` import, `categories()` method
- `tests/Feature/Api/ServiceApiTest.php` — added 5 tests (relation type, empty, attach, sync, load)
- `tests/Feature/Api/MonthlyExpenseTest.php` — added 5 tests (relation type, empty, attach, sync, load)

## Errors / Corrections
- None

## Ready for Next Run
- task_06 complete
