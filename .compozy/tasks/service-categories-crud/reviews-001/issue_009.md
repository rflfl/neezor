---
provider: manual
pr:
round: 1
round_created_at: 2026-06-08T02:59:32Z
status: resolved
file: database/factories/ServiceFactory.php
line: 33
severity: low
author: claude-code
provider_ref:
---

# Issue 009: Factories create a new random category for every service/expense in tests

## Review Comment

Both factories always create a brand-new `ServiceCategory`/`ExpenseCategory` in their `afterCreating` hook and attach it to the parent record:

- `database/factories/ServiceFactory.php:33-39`
- `database/factories/MonthlyExpenseFactory.php:26-32`

```php
public function configure(): static
{
    return $this->afterCreating(function (Service $service) {
        $category = ServiceCategory::factory()->create();   // <-- always new
        $service->categories()->attach($category->id);
    });
}
```

A test that creates 100 services ends up with 100 unrelated `ServiceCategory` rows, which slows the test, inflates assertion counts on global-scope tests, and obscures the actual count under test. The same pattern in `MonthlyExpenseFactory` adds 12 more rows per expense in test data (waste).

**Suggested fix:** prefer an existing category for the current tenant, and only create a new one if none exists:

```php
public function configure(): static
{
    return $this->afterCreating(function (Service $service) {
        $category = ServiceCategory::inRandomOrder()->first()
            ?? ServiceCategory::factory()->create();
        $service->categories()->attach($category->id);
    });
}
```

The same change applies to `MonthlyExpenseFactory`. Keep the `withoutCategory()` state for opt-out.

## Triage

- Decision: `VALID`
- Root cause: Both factories unconditionally `create()` a fresh category in `afterCreating`, exploding the categories table for any test that creates more than a handful of records.
- Fix approach:
  - Prefer an existing tenant-scoped category via `ServiceCategory::inRandomOrder()->first()` (or `ExpenseCategory::inRandomOrder()->first()`) and only fall back to `factory()->create()` when none exist.
  - The `withoutCategory()` state stays unchanged so tests that need a category-less record can opt out.
- Notes: Existing tests rely on a category being attached when one is reused, not a *new* one, so behavior is preserved while side-effects (row counts) drop dramatically.
