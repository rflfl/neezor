# Service & Expense Category Management — Task List

## Tasks

| # | Title | Status | Complexity | Dependencies |
|---|-------|--------|------------|--------------|
| 01 | Database migrations: categories + pivots | completed | low | — |
| 02 | Eloquent models: ServiceCategory + ExpenseCategory | completed | low | task_01 |
| 03 | Policies + Factories for the two category models | completed | low | task_02 |
| 04 | Form Requests for category CRUD (4 classes) | completed | low | task_02 |
| 05 | ServiceCategoryController + ExpenseCategoryController + API routes | completed | medium | task_03, task_04 |
| 06 | Add `categories()` belongsToMany to Service + MonthlyExpense | completed | low | task_01 |
| 07 | Modify ServiceController + MonthlyExpenseController (category_ids, sync, legacy endpoint) | completed | high | task_05, task_06 |
| 08 | Replace `Rule::in([...])` in MonthlyExpense Form Requests | completed | low | task_06 |
| 09 | Update ServiceFactory + MonthlyExpenseFactory + DatabaseSeeder | completed | medium | task_06 |
| 10 | Data migration: collapse free-text values + create default expense categories | completed | high | task_02, task_06 |
| 11 | MultiSelect.vue component + useClickOutside composable | completed | medium | — |
| 12 | ServiceCategories.vue + ExpenseCategories.vue + Inertia web routes | completed | medium | task_02, task_05 |
| 13 | Update useNavigation.ts (add 2 sidebar entries) | completed | low | task_12 |
| 14 | Modify Services.vue form (replace free-text with MultiSelect) | completed | medium | task_07, task_11 |
| 15 | Modify Monthly Expense form (replace free-text with MultiSelect) | completed | medium | task_07, task_08, task_11 |
| 16 | Integration tests + final verification | completed | medium | task_05, task_07, task_09, task_10, task_12, task_14, task_15 |
