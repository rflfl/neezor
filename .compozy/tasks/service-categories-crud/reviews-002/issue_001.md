---
provider: manual
pr:
round: 2
round_created_at: 2026-06-08T03:37:44Z
status: resolved
file: app/Actions/Fortify/CreateNewUser.php
line: 53
severity: high
author: claude-code
provider_ref:
---

# Issue 001: New organizations get no default expense categories on registration

## Review Comment

The PRD §"Technical Considerations / Key Decisions" mandates: "Auto-create 12 default expense categories per org … no empty-state friction." The implementation provides those defaults only via the one-time data migration `2026_06_08_022000_migrate_legacy_categories_to_pivots.php` (lines 78-85), which iterates `Organization::chunk(50, ...)` — i.e., it seeds **only organizations that already existed when the migration ran**.

`app/Actions/Fortify/CreateNewUser.php` is the registration entry point that creates new `Organization` records (line 53). It does NOT seed default `ExpenseCategory` rows for the new org. Result: every salon that signs up after deployment opens the Reports → Despesas tab and sees an empty `MultiSelect`, hitting the exact "empty-state friction" the PRD says to avoid.

Symptoms:
- Brand-new tenant tries to record an expense and has zero category options.
- The `/api/expense-categories/list/all` endpoint returns `[]` for them.
- They have to create the same 12 categories manually that every other tenant got for free.

**Suggested fix:** seed the defaults whenever an `Organization` is created. Two options:

1. Centralize the constant and call it from both the migration and `CreateNewUser`:

```php
// app/Models/ExpenseCategory.php
public const DEFAULTS = [
    'Água', 'Luz', 'Aluguel', 'Internet', 'Produtos', 'Materiais',
    'Salário', 'Pró-labore', 'Marketing', 'Manutenção', 'Impostos', 'Outros',
];

public static function seedDefaultsForCurrentTenant(): void
{
    foreach (self::DEFAULTS as $name) {
        self::firstOrCreate(['name' => $name]);
    }
}
```

```php
// CreateNewUser::create() after TenantManager::setCurrentTenant($organization);
ExpenseCategory::seedDefaultsForCurrentTenant();
```

2. Or attach an Eloquent `created` observer on `Organization` that seeds the defaults (cleaner because it covers any future creation path including console / tests / future API).

Add a test in `tests/Feature/Auth/RegistrationTest.php` (or similar) that asserts the 12 default categories exist for a newly registered tenant.

## Triage

- Decision: `VALID`
- Root cause: defaults lived only in the migration's `private const DEFAULT_EXPENSE_CATEGORIES`; `CreateNewUser::create()` (line 53) creates a new `Organization` and sets the tenant, but never seeds default `ExpenseCategory` rows. New tenants signing up post-migration hit an empty `MultiSelect` for expenses.
- Fix approach:
  1. Lifted the constant onto the `ExpenseCategory` model as `public const DEFAULTS` and added `ExpenseCategory::seedDefaultsForCurrentTenant()`.
  2. Called `ExpenseCategory::seedDefaultsForCurrentTenant()` from `CreateNewUser::create()` immediately after `TenantManager::setCurrentTenant($organization)`.
  3. Refactored the migration to consume `ExpenseCategory::DEFAULTS` (single source of truth, fixes the duplication noted in Issue 006 too).
  4. Added `tests/Feature/RegistrationTest::test_registration_seeds_default_expense_categories_for_new_tenant` that asserts all 12 defaults exist for the new tenant's org.
- Notes: Implementation chosen over a `created` observer on `Organization` because the observer would require `TenantManager` to be set inside the observer (it relies on `setCurrentTenant` having been called) and the synchronous `setCurrentTenant → seedDefaults` flow in `CreateNewUser` already guarantees the contract. Future creation paths (console commands, factories) still go through `Organization::create()` which doesn't auto-set the tenant — those are out of scope per the issue's primary symptom (registration).
