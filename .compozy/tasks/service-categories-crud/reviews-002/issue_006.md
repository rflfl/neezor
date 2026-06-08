---
provider: manual
pr:
round: 2
round_created_at: 2026-06-08T03:37:44Z
status: resolved
file: database/seeders/DatabaseSeeder.php
line: 67
severity: medium
author: claude-code
provider_ref:
---

# Issue 006: Seeder creates random-word expense categories instead of the production defaults

## Review Comment

`database/seeders/DatabaseSeeder.php:67` seeds the demo organization with 12 expense categories using the factory's randomized names:

```php
$expenseCategories = ExpenseCategory::factory()->count(12)->create();
```

`ExpenseCategoryFactory::definition()` uses `fake()->unique()->word()`, so the seeder produces names like "consequatur", "minima", "rerum", etc. Production tenants get the canonical list defined in `database/migrations/2026_06_08_022000_migrate_legacy_categories_to_pivots.php` (`'Água', 'Luz', 'Aluguel', 'Internet', 'Produtos', 'Materiais', 'Salário', 'Pró-labore', 'Marketing', 'Manutenção', 'Impostos', 'Outros'`).

**Why this matters:**

1. **Dev environment diverges from production.** A developer running `php artisan migrate --seed` sees gibberish category names, not the names users actually see. UI screenshots, demo videos, and onboarding flows tested locally don't match what a real tenant gets.
2. **The 12-default constant is duplicated.** It lives only in the migration's `private const DEFAULT_EXPENSE_CATEGORIES`. Issue 001 of this round suggests extracting it to the `ExpenseCategory` model for reuse — fixing both at once.
3. **`ServiceCategory` doesn't have an analogous default, so the service-category seeder using random words is acceptable.** The asymmetry is intentional but worth noting in the seeder.

**Suggested fix:** seed expense categories using the canonical list (after issue 001's refactor lifts it onto the model):

```php
// Criar categorias de despesa (12 defaults, alinhadas com a migration de produção)
ExpenseCategory::seedDefaultsForCurrentTenant();
$expenseCategories = ExpenseCategory::all();
$this->command->info("{$expenseCategories->count()} categorias de despesa criadas");
```

Or, if not refactoring the constant yet:

```php
foreach (['Água', 'Luz', 'Aluguel', 'Internet', 'Produtos', 'Materiais',
          'Salário', 'Pró-labore', 'Marketing', 'Manutenção', 'Impostos', 'Outros'] as $name) {
    ExpenseCategory::firstOrCreate(['name' => $name]);
}
```

## Triage

- Decision: `VALID`
- Root cause: `DatabaseSeeder` produced 12 random `fake()->unique()->word()` expense category names, diverging from the canonical production list.
- Fix approach: Replaced the random factory with `ExpenseCategory::seedDefaultsForCurrentTenant()` (the same model helper introduced for Issue 001). The seeder now uses the canonical names from `ExpenseCategory::DEFAULTS` — same source the migration and registration flow use.
- Added `tests/Feature/DatabaseSeederTest` with two assertions covering presence and exact count of the 12 default categories on the `salao-demo` organization.
- Notes: Service categories are intentionally left to the factory because the PRD does not declare a default service category list (per issue 001's analysis).
