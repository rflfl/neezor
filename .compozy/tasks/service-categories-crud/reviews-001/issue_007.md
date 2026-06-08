---
provider: manual
pr:
round: 1
round_created_at: 2026-06-08T02:59:32Z
status: resolved
file: database/migrations/2026_06_08_022000_migrate_legacy_categories_to_pivots.php
line: 92
severity: medium
author: claude-code
provider_ref:
---

# Issue 007: Migration queries all ExpenseCategory rows inside the per-org chunk loop

## Review Comment

In `database/migrations/2026_06_08_022000_migrate_legacy_categories_to_pivots.php` line 92, `ExpenseCategory::all()->keyBy(...)` is called **inside** the `Organization::chunk(50, ...)` loop:

```php
Organization::chunk(50, function ($organizations) use (&$serviceCatCount, ...) {
    foreach ($organizations as $organization) {
        // ... service category collapse ...

        // ---- 3. Link monthly_expenses to ExpenseCategory ----
        $monthlyExpenses = $organization->monthlyExpenses()->whereNotNull('category')->get();
        $expenseCategories = ExpenseCategory::all()->keyBy(...);   // <-- runs N times
        // ...
    }
});
```

For a deployment with N organizations, this runs N identical `SELECT * FROM expense_categories` queries. With 1000 orgs and the 12 default categories, that's 1000 round-trips for data that is the same on every iteration.

**Suggested fix:** hoist the `expenseCategories` lookup **outside** the chunk loop. The data is shared across all orgs because each org gets its own 12 default `ExpenseCategory` rows, but the lookup key (lowercased name) is identical.

```php
$expenseCategories = ExpenseCategory::all()
    ->keyBy(fn ($ec) => mb_strtolower(trim($ec->name)));

Organization::chunk(50, function ($organizations) use (..., &$expenseCategories) {
    // ...
    // inside the loop: $match = $expenseCategories->get($key);
});
```

Note: the `BelongsToOrganization` global scope is **not** applied to `ExpenseCategory` from inside the loop because no tenant is set when the lookup runs (it runs before `TenantManager::setCurrentTenant` is called for the org). This is actually a *separate* issue — the lookup relies on the default scope returning cross-tenant data here, but the same call inside a tenant would be tenant-scoped. Confirm the lookup works in production by running the migration's idempotency test (`test_migration_is_idempotent`) with a second tenant seeded in the same DB.

## Triage

- Decision: `VALID`
- Root cause: `ExpenseCategory::all()->keyBy(...)` (line 92) is called inside the per-organization loop. The global scope from `BelongsToOrganization` (see `app/Models/Concerns/BelongsToOrganization.php`) reads `TenantManager::getTenantId()` at query time, so each iteration triggers a fresh `SELECT * FROM expense_categories` scoped to the current tenant. For N organizations the migration issues N nearly-identical queries.
- Fix approach (corrected from the review's suggestion):
  - The review proposes hoisting `ExpenseCategory::all()->keyBy(...)` outside the chunk loop. That is *unsafe*: with no tenant set, the global scope no-ops (see `BelongsToOrganization::bootBelongsToOrganization`), so the query returns cross-tenant rows. The default category names (e.g. "Água") are identical across organizations, so `keyBy('name')` would collapse all orgs into a single map and link expenses to whichever org's category survived `keyBy`, **breaking tenant isolation**.
  - Correct optimization: pre-fetch all expense categories once via `ExpenseCategory::withoutGlobalScopes()->get()` and group by `organization_id`. Inside the loop, look up the per-org subgroup before keying by name. This preserves tenant isolation while reducing N+1 queries to a single bulk read.
- Notes: We document the corrected reasoning in the issue file so future readers do not retry the unsafe hoist.
