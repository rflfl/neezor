---
provider: manual
pr:
round: 1
round_created_at: 2026-06-08T02:59:32Z
status: resolved
file: app/Http/Controllers/Api/ServiceCategoryController.php
line: 19
severity: high
author: claude-code
provider_ref:
---

# Issue 004: Category list endpoints and pages missing the PRD-required link count

## Review Comment

The PRD §"User Experience" → "List page" requires the list page to show "name, **link count**, created date". The implementation is missing the link count in three places:

1. `app/Http/Controllers/Api/ServiceCategoryController.php:13-20` — `index()` returns a plain paginator without `withCount('services')`.
2. `app/Http/Controllers/Api/ExpenseCategoryController.php:13-20` — same.
3. `app/Http/Controllers/Api/ServiceCategoryController.php:65-68` (`listAll`) and the equivalent on `ExpenseCategoryController` — only return `id, name`, no count. The listAll endpoint is the one the service/expense forms use, so the count is not strictly required there.
4. `resources/js/Pages/ServiceCategories.vue:108-127` — cards show only the name, no count.
5. `resources/js/Pages/ExpenseCategories.vue:108-127` — same.

**Impact:** an admin reviewing the list page cannot tell which categories are in use, which is the key signal for cleanup. The "see which services/expenses use a category before deleting" user story (PRD §"User Stories") is half-implemented because the delete-guard controller response has the count but the list page does not.

**Suggested fix:** add `->withCount('services')` (or `->withCount('monthlyExpenses')`) to the index query, and display it in the card:

```php
// ServiceCategoryController.php
return ServiceCategory::query()
    ->when($request->search, fn($q) => $q->where('name', 'like', '%' . $request->search . '%'))
    ->withCount('services')
    ->orderBy('name')
    ->paginate(20);
```

```vue
<!-- ServiceCategories.vue card -->
<div class="flex items-center gap-3">
  <PhTag class="w-5 h-5 text-teal-600" />
  <div>
    <h3 class="font-semibold text-text dark:text-white">{{ category.name }}</h3>
    <p class="text-xs text-muted">{{ category.services_count }} {{ category.services_count === 1 ? 'serviço vinculado' : 'serviços vinculados' }}</p>
  </div>
</div>
```

## Triage

- Decision: `VALID`
- Root cause: The PRD §"User Experience" → "List page" requires categories to show "name, link count, created date". The two index endpoints return only the category fields with no count, and the Vue card templates do not surface a link count.
- Fix approach:
  - Add `->withCount('services')` to `ServiceCategoryController::index()` and `->withCount('monthlyExpenses')` to `ExpenseCategoryController::index()`.
  - Surface the count in `ServiceCategories.vue` and `ExpenseCategories.vue` cards using `services_count` / `monthly_expenses_count` with Portuguese pluralization ("1 serviço vinculado" / "N serviços vinculados").
  - Keep `listAll` endpoints untouched — they feed the multi-select forms where the count is not needed.
  - Add tests asserting the index payload exposes the count field and that it matches the number of linked rows.
- Notes: This complements issue 008 by giving admins a count *before* attempting deletion, which is the exact UX the PRD documents.
