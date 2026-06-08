---
provider: manual
pr:
round: 1
round_created_at: 2026-06-08T02:59:32Z
status: resolved
file: app/Http/Controllers/Api/ServiceCategoryController.php
line: 55
severity: medium
author: claude-code
provider_ref:
---

# Issue 008: Delete-guard 422 error key is misleading (also broken pluralization)

## Review Comment

Both category `destroy()` methods return a 422 with the error message placed under the `name` validation key, even though the failure has nothing to do with the name field:

- `app/Http/Controllers/Api/ServiceCategoryController.php:51-58`
- `app/Http/Controllers/Api/ExpenseCategoryController.php:51-58`

```php
return response()->json([
    'message' => "Categoria possui {$count} serviços vinculados. Reatribua antes de excluir.",
    'errors' => [
        'name' => ['Não é possível excluir uma categoria com serviços vinculados.'],
    ],
], 422);
```

Two problems:

1. **Misleading error key**: the `errors.name` key makes the frontend bind this to the name input. The Vue pages (`ServiceCategories.vue:154`, `ExpenseCategories.vue:154`) render `<div v-if="errors.name">` as an inline field error, so the user sees "Não é possível excluir uma categoria com serviços vinculados" appearing under the name input — which is confusing because they're on the list page trying to delete, not editing the name. The 422 path is actually consumed by `deleteCategory()` via `alert(e.response.data.message)`, but the Vue pages also bind the inline error map for any error response, so a delete error would also leak into the modal.

2. **Broken Portuguese pluralization**: `"{$count} serviços vinculados"` and `"{$count} despesas vinculadas"` produce `"1 serviços"` / `"1 despesas"`. Portuguese requires singular agreement when count is 1.

**Suggested fix:** introduce a dedicated key (e.g. `linked_items_count`) and correct the pluralization:

```php
$linkedLabel = $count === 1
    ? ($model instanceof ServiceCategory ? 'serviço vinculado' : 'despesa vinculada')
    : ($model instanceof ServiceCategory ? 'serviços vinculados' : 'despesas vinculadas');

return response()->json([
    'message' => "Categoria possui {$count} {$linkedLabel}. Reatribua antes de excluir.",
    'errors' => [
        'linked_items_count' => [$count],
    ],
], 422);
```

On the frontend (`ServiceCategories.vue:74-90`, `ExpenseCategories.vue:74-90`), the `alert(e.response.data.message)` already handles the user-facing text. The `errors` map is incidental.

## Triage

- Decision: `VALID`
- Root cause: Both `destroy()` methods place the delete-blocked error message under `errors.name`. The Vue pages (`ServiceCategories.vue:154`, `ExpenseCategories.vue:154`) display `errors.name` as a field-level error under the name input. The error has nothing to do with the name field, so the error placement is misleading. Additionally, the message hard-codes the plural form ("serviços vinculados") even when count is `1`, yielding non-Portuguese phrasing "1 serviços vinculados".
- Fix approach:
  - Switch the response `errors` key to `linked_items_count` (carrying the count value) so it cannot be mis-bound to the name input.
  - Compute a singular/plural label in PHP and substitute into the user-facing `message`.
  - Update the existing tests `test_destroy_returns_422_when_linked_to_services` and `test_destroy_returns_422_when_linked_to_monthly_expenses` to assert the corrected message ("1 serviço vinculado" / "1 despesa vinculada").
- Notes: The Vue pages already handle the user-visible text via `alert(e.response.data.message)`; no template change is required beyond confirming the inline `errors.name` block does not also surface the message (it will not, because the key changes).
