# Task Memory: task_07.md

## Objective Snapshot
Modified ServiceController + MonthlyExpenseController to:
- Accept `category_ids: number[]` in request body
- Validate each ID with tenant-scoped `exists:` rule (ServiceController inline)
- Sync pivot after create/update
- Switch legacy `categories()` endpoint from free-text DISTINCT to new managed models
- Add comprehensive tests

## Important Decisions
- ServiceController uses inline `exists:service_categories,id,organization_id,{tenantId}` via TenantManager::getTenantId()
- MonthlyExpenseController reads `category_ids` from `$request->input()` (not validated) since FormRequest rules are handled in task_08
- For update(), only sync when `category_ids` is present in the request (`$request->has('category_ids')`)
- For create(), sync with empty array default when not provided
- Existing `test_lists_categories` in ServiceApiTest had to be updated since the data source changed from `services.category` DISTINCT to `ServiceCategory` model

## Learnings
- MonthlyExpenseTest file is named `MonthlyExpenseTest.php` (not `MonthlyExpenseApiTest.php`)
- CashRegister failures are pre-existing (date-sensitive), not related to this task
- The `category` string key is still sent by old tests but is no longer validated — it's silently ignored by Laravel validation (not in rules, not in `$validated`)

## Files / Surfaces
- `app/Http/Controllers/Api/ServiceController.php` — store(), update(), categories()
- `app/Http/Controllers/Api/MonthlyExpenseController.php` — store(), update(), categories()
- `tests/Feature/Api/ServiceApiTest.php` — updated test_lists_categories, added 6 new test methods
- `tests/Feature/Api/MonthlyExpenseTest.php` — added 4 new test methods

## Errors / Corrections
- None

## Ready for Next Run
- All implementation complete. 41 service+expense tests pass, 70 category tests pass.
