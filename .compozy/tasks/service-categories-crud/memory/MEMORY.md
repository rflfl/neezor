# Workflow Memory

Keep only durable, cross-task context here. Do not duplicate facts that are obvious from the repository, PRD documents, or git history.

## Current State

- All 16 tasks completed
- All verifications pass: `composer run test` (98 new tests pass, 13 pre-existing failures), `npm run build`, `npm run check:imports`, migration rollback
- 13 pre-existing failures in `CashRegisterStatusTest`, `CashRegisterApiTest`, `DailyServiceEntryPackageSuggestionTest` — unrelated to this feature

## Shared Decisions

- Policy tests use direct policy instantiation (not HTTP) since routes/controllers are in later tasks
- ServiceCategoryController/ExpenseCategoryController follow `ServicePackageTemplateController` pattern (Form Requests + `$this->authorize`)
- `list/all` routes declared before `apiResource` for both, matching `/services/categories` precedent in routes/api.php
- Delete-guard Portuguese messages: "Categoria possui N {serviços/despesas} vinculados(as). Reatribua antes de excluir."

## Shared Learnings

- `Factory::newInstance()` (called by `state()`) creates a new instance copying `afterCreating` callbacks. Closure `$this` binding refers to the original instance. Use `afterCreating` detach callback rather than property flags for opt-out factory states.

- `TenantManager::setCurrentTenant()` is typed `Organization` — use `clearCurrentTenant()` to unset
- MonthlyExpenseApiTest is actually `tests/Feature/Api/MonthlyExpenseTest.php` (not `MonthlyExpenseApiTest.php`)
- ServiceController uses inline `exists:` rule with `TenantManager::getTenantId()` for tenant-scoped validation
- MonthlyExpenseController reads `category_ids` from `$request->input()` (not validated) since FormRequest rules are in task_08

- `monthly_expenses.category` column is NOT NULL — unlike `services.category` which is nullable. A migration (`2026_06_08_021921`) was needed in task_08 to make it nullable. Future tasks (09, 10) must account for this.

- **Migration with `BelongsToOrganization` models**: `organization_id` is NOT in `$fillable`. During `php artisan migrate` (no tenant set), the trait's `creating` handler cannot auto-fill it. Must set `TenantManager::setCurrentTenant($org)` before `firstOrCreate` calls, or manually set the attribute and save.
- **SQLite `LOWER()` doesn't handle accented characters**: For case-insensitive matching with Portuguese text (Água, Pró-labore, etc.), use PHP-level `mb_strtolower()` comparison instead of SQL `LOWER()`.
- `require` on an anonymous-class migration file returns a fresh instance each call, making it testable via direct `$migration->up()` invocation.

- **Form Request unique validation with tenant scoping**: Store/Update Form Requests for tenant-scoped models must include `Rule::unique('table')->where('organization_id', TenantManager::getTenantId())` to catch duplicates at validation time (422) instead of getting a PDO exception (500). The category Form Requests initially lacked this and were fixed in task_16.

## Open Risks

## Handoffs
