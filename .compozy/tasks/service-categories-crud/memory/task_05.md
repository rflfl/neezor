# Task Memory: task_05.md

Keep only task-local execution context here. Do not duplicate facts that are obvious from the repository, task file, PRD documents, or git history.

## Objective Snapshot

Create ServiceCategoryController + ExpenseCategoryController + API routes + initial CRUD tests.

## Important Decisions

- Delete-guard error key is `name` (field on the category model), matching task spec `errors: { name: [...] }`.
- Portuguese messages for delete-guard: "Categoria possui N {serviços/despesas} vinculados(as). Reatribua antes de excluir."
- Follow `ServicePackageTemplateController` pattern (Form Requests + `$this->authorize`).

## Learnings

## Files / Surfaces

- `app/Http/Controllers/Api/ServiceCategoryController.php` — NEW
- `app/Http/Controllers/Api/ExpenseCategoryController.php` — NEW
- `routes/api.php` — MODIFIED (4 new route lines)
- `tests/Feature/Api/ServiceCategoryApiTest.php` — MODIFIED (add CRUD tests)
- `tests/Feature/Api/ExpenseCategoryApiTest.php` — MODIFIED (add CRUD tests)

## Errors / Corrections

- Route comment "Rotas específicas DEVEM vir antes dos apiResource para evitar conflito" — matched existing comment style in routes/api.php.

## Ready for Next Run

- Two controllers created, routes added, initial CRUD tests passing (70 tests, 138 assertions).
- No regressions introduced (pre-existing CashRegisterStatus test failures unrelated).
- Ready for task_06 and task_07.
