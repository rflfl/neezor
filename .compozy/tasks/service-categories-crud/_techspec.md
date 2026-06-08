# TechSpec: Service & Expense Category Management

## Executive Summary

This TechSpec defines the implementation of managed service and expense category lists, replacing the current free-text `category` fields on the `services` and `monthly_expenses` tables. Two new Eloquent models (`ServiceCategory`, `ExpenseCategory`) own their own CRUD APIs and Vue pages, joined to their parent entities via two new many-to-many pivot tables. A custom Vue `MultiSelect` component replaces the existing `<input list="…">` pattern on the service and expense forms. A one-time data migration collapses distinct free-text values into managed category records, preserves the linkages via the pivot, and nulls out the legacy columns (which remain on the table as nullable deprecation markers). All mutations are admin-only, and delete is blocked when the category is in use.

**Primary technical trade-off:** We build a bespoke `MultiSelect` Vue component rather than generating the radix-vue Popover/Command/Checkbox primitives that are already in `package.json`. The trade-off favors visual and architectural consistency with the existing inline-CRUD pages over the long-term a11y benefit of radix-vue primitives. The component is small enough (~150 lines) to revisit in a future shadcn-vue adoption wave.

## System Architecture

### Component Overview

| Component | Responsibility | Boundaries |
|-----------|----------------|-----------|
| `ServiceCategory` model | Eloquent entity for service categories | Owns fillable, casts, `services()` relation |
| `ExpenseCategory` model | Eloquent entity for expense categories | Owns fillable, casts, `monthlyExpenses()` relation |
| `Service` model (modified) | Add `categories()` `belongsToMany` | Backward-compat keeps `category` string column nullable |
| `MonthlyExpense` model (modified) | Add `categories()` `belongsToMany` | Replace `Rule::in([...])` validation with `exists:` rule |
| `ServiceCategoryController` | REST CRUD for service categories | Uses Form Requests, admin-only mutations |
| `ExpenseCategoryController` | REST CRUD for expense categories | Same pattern |
| `ServiceCategoryPolicy` / `ExpenseCategoryPolicy` | Authorization | Admin-only mutations; tenant-scoped reads |
| `MultiSelect.vue` (new component) | Custom multi-select for category assignment | Used by Services.vue and MonthlyExpenses form |
| `ServiceCategories.vue` (new page) | Service category management UI | Inertia page at `/categorias-servicos` |
| `ExpenseCategories.vue` (new page) | Expense category management UI | Inertia page at `/categorias-despesas` |
| `useClickOutside` composable (new) | Tiny helper for the `MultiSelect` popover | 5-line composable |
| `MigrateLegacyCategories` migration | One-time data migration | Runs in the same release as the feature |

Data flow:
1. Admin opens `/categorias-servicos` (or `/categorias-despesas`) → Inertia page → `fetchServiceCategories()` (or `fetchExpenseCategories()`).
2. The page calls `GET /api/service-categories` (or `/api/expense-categories`) which returns the paginated list scoped to the current tenant (via the `BelongsToOrganization` global scope).
3. Admin creates/edits a category → `POST`/`PUT /api/service-categories` → Form Request validates → policy checks `isAdmin` → model created/updated.
4. Admin deletes a category → `DELETE /api/service-categories/{id}` → policy checks → controller counts linked services → if 0, soft-delete; if > 0, return 422 with the count.
5. Attendant opens service create/edit modal → form shows `MultiSelect` populated with `GET /api/service-categories/list/all` (or the paginated list filtered) → on save, the request body includes `category_ids: number[]` → controller validates via `exists:` rule scoped to the tenant → `Service::create(...)` then `->categories()->sync($ids)`.

External system interactions: none. The feature is entirely internal to the existing Laravel + Inertia stack.

## Implementation Design

### Core Interfaces

The primary contract is the `ServiceCategory` Eloquent model. Other components depend on its `categories()` relation and its fillable surface.

```php
class ServiceCategory extends Model
{
    use HasFactory, SoftDeletes, BelongsToOrganization;

    protected $fillable = ['name'];

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'service_category_service')
            ->withTimestamps();
    }
}
```

```php
class ExpenseCategory extends Model
{
    use HasFactory, SoftDeletes, BelongsToOrganization;

    protected $fillable = ['name'];

    public function monthlyExpenses(): BelongsToMany
    {
        return $this->belongsToMany(MonthlyExpense::class, 'expense_category_monthly_expense')
            ->withTimestamps();
    }
}
```

The `MultiSelect` Vue component contract:

```ts
defineProps<{
  modelValue: number[];
  options: { id: number; name: string }[];
  placeholder?: string;
  error?: string;
}>();

defineEmits<{
  (e: 'update:modelValue', value: number[]): void;
}>();
```

The `useApi` composable is consumed as today; no changes to the composable are required for this feature.

Error handling conventions:
- API errors return JSON `422` with `{ message: string, errors: { field: string[] } }` — matches existing app convention.
- Authorization failures (non-admin user) return `403` — Laravel default.
- Cross-tenant access returns `404` — global scope makes the model invisible.
- Validation of `category_ids` uses the `exists:` rule with tenant scoping: `'category_ids.*' => ['integer', 'exists:service_categories,id,organization_id,' . TenantManager::getTenantId()]`.

### Data Models

#### `service_categories`
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint pk | auto |
| `organization_id` | foreignId | constrained, cascadeOnDelete |
| `name` | string(255) | not null |
| `created_at` | timestamp | |
| `updated_at` | timestamp | |
| `deleted_at` | timestamp | nullable, soft-delete |

Indexes:
- `unique(['organization_id', 'name'])` — same name cannot exist twice per tenant
- `index('organization_id')` — for global-scope queries

#### `expense_categories`
Same shape as `service_categories`.

#### `service_category_service` (pivot)
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint pk | |
| `service_category_id` | foreignId | constrained → service_categories, cascadeOnDelete |
| `service_id` | foreignId | constrained → services, cascadeOnDelete |
| `created_at` | timestamp | |
| `updated_at` | timestamp | |

Indexes:
- `unique(['service_category_id', 'service_id'])`
- `index('service_id')` — for "categories of this service" reverse lookups

#### `expense_category_monthly_expense` (pivot)
Same shape as `service_category_service`.

#### Modified: `services` table
- The `category` string column is **kept nullable** for backward compatibility. New writes do not populate it. The Form Request no longer accepts `category` in the request body.

#### Modified: `monthly_expenses` table
- The `category` string column is **kept nullable**. New writes do not populate it. The Form Request validation changes from `Rule::in([...])` to a soft requirement that the legacy string be omitted; the actual categorization is via `category_ids`.

#### Modified: `services` and `monthly_expenses` models
- Add the `categories(): BelongsToMany` relation.
- No changes to `$fillable` (categories are attached via the relation, not via mass assignment).

### API Endpoints

All endpoints are inside the existing `auth + TenantMiddleware + throttle:120,1` group in `routes/api.php`.

#### Service Categories
| Method | Path | Description | Auth |
|--------|------|-------------|------|
| GET | `/api/service-categories` | Paginated list, filterable by `?search=` | Auth (tenant) |
| POST | `/api/service-categories` | Create a category | Admin only |
| GET | `/api/service-categories/{serviceCategory}` | Show one | Auth (tenant) |
| PUT | `/api/service-categories/{serviceCategory}` | Update name | Admin only |
| DELETE | `/api/service-categories/{serviceCategory}` | Soft-delete; 422 if in use | Admin only |
| GET | `/api/service-categories/list/all` | Unpaginated list (id, name) for selects | Auth (tenant) |

#### Expense Categories
Same shape, with `expense-categories` in the path.

#### Backward-compat (preserved)
| Method | Path | Behavior change |
|--------|------|-----------------|
| GET | `/api/services/categories` | **Source changes** from `services.category` DISTINCT to `service_categories` ordered by name. Response shape unchanged (array of strings). |
| GET | `/api/monthly-expenses/categories/list` | **Source changes** from `monthly_expenses.category` DISTINCT to `expense_categories` ordered by name. Response shape unchanged. |

#### Service & MonthlyExpense (modified)
| Method | Path | Body change |
|--------|------|-------------|
| POST | `/api/services` | `category` (string) field REMOVED from validation; `category_ids: number[]` ADDED |
| PUT | `/api/services/{service}` | Same as POST |
| POST | `/api/monthly-expenses` | `category` (string) validation replaced by `category_ids: number[]`; legacy string field becomes optional and unused |
| PUT | `/api/monthly-expenses/{monthlyExpense}` | Same as POST |

#### Request/response shapes

Create service-category request:
```json
{ "name": "Cabelo" }
```

Create service-category response (201):
```json
{ "id": 1, "name": "Cabelo", "organization_id": 1, "created_at": "...", "updated_at": "..." }
```

Delete-guard error response (422):
```json
{
  "message": "Categoria possui 3 serviços vinculados. Reatribua antes de excluir.",
  "errors": { "category": ["..."] }
}
```

Service create with categories request:
```json
{
  "name": "Corte Feminino",
  "duration_minutes": 60,
  "price": 80,
  "professional_percentage": 40,
  "salon_percentage": 60,
  "active": true,
  "category_ids": [1, 4]
}
```

Service create response (201) — the `categories` relation is loaded:
```json
{
  "id": 42,
  "name": "Corte Feminino",
  "categories": [{ "id": 1, "name": "Cabelo" }, { "id": 4, "name": "Promocional" }],
  "..."
}
```

## Integration Points

No external services. All integrations are internal to the existing Laravel + Inertia stack.

## Impact Analysis

| Component | Impact Type | Description and Risk | Required Action |
|-----------|-------------|----------------------|-----------------|
| `ServiceController` | Modified | Add `category_ids` validation, sync pivot; remove `category` string from validation. **Risk:** breaking change for any client posting `category`. | Update Form Request; sync pivot after create/update |
| `ServiceController::categories()` | Modified | Source changes from `services.category` DISTINCT to `service_categories`. **Risk:** zero (response shape unchanged). | Update query |
| `MonthlyExpenseController` | Modified | Replace `Rule::in([...])` with `category_ids` validation; remove `category` from validation. **Risk:** breaking change for any client posting `category`. | Update Form Request; sync pivot after create/update |
| `MonthlyExpenseController::categories()` | Modified | Source changes from `monthly_expenses.category` DISTINCT to `expense_categories`. **Risk:** zero. | Update query |
| `Service` model | Modified | Add `categories()` relation. | Add `belongsToMany` |
| `MonthlyExpense` model | Modified | Add `categories()` relation. | Add `belongsToMany` |
| `ServiceFactory` | Modified | Add `category_ids` to the factory or attach via `afterCreating` for test parity. **Risk:** test factories break. | Update factory to attach a random category by default |
| `MonthlyExpenseFactory` | Modified | Same as ServiceFactory. | Update factory |
| `DatabaseSeeder` | Modified | Add `ServiceCategory` and `ExpenseCategory` seed data + attach to existing seeded services/expenses. | Update seeder |
| `Services.vue` | Modified | Replace free-text `<input list>` with `MultiSelect`; add `category_ids` to form initial state. | Update page |
| `MonthlyExpenses` form (in `Reports.vue` or dedicated page) | Modified | Same multi-select replacement. | Update form |
| `routes/api.php` | Modified | Add two `apiResource` declarations; new `list/all` route before each resource. | Update routes |
| `routes/web.php` | Modified | Add two Inertia page routes. | Update routes |
| `useNavigation.ts` | Modified | Add two new entries under "Cadastros". | Update composable |
| `services` and `monthly_expenses` tables | Deprecated | Legacy `category` column stays nullable. | Add migration (no-op) or do nothing in this release; drop in a follow-up |
| `tests/Feature/Api/ServiceApiTest.php` | Modified | Add multi-category tests; update existing tests that used the legacy `category` field. | Add tests |
| `tests/Feature/Api/MonthlyExpenseApiTest.php` | Modified | Same. | Add tests |
| New: `tests/Feature/Api/ServiceCategoryApiTest.php` | New | Full CRUD coverage, multi-tenant isolation, delete-guard, admin-only. | Add file |
| New: `tests/Feature/Api/ExpenseCategoryApiTest.php` | New | Same. | Add file |
| New: `tests/Feature/Api/LegacyCategoriesBackwardCompatTest.php` | New | Assert `/api/services/categories` and `/api/monthly-expenses/categories/list` still work and source from the new models. | Add file |
| New: `tests/Feature/Api/CategoryMigrationTest.php` | New | Verify the data migration collapses free-text values into category records and links them. | Add file |

## Testing Approach

### Unit Tests

- **MultiSelect.vue** — manual visual + a11y check. No Vitest setup exists in the project (verified by `package.json`).
- **`BelongsToOrganization` trait** — implicit, verified by the existing `ServiceApiTest` patterns. The new models get the same coverage.
- **`useClickOutside` composable** — trivial, no dedicated test.
- **Migration logic** — covered by integration test (see below).

### Integration Tests

`tests/Feature/Api/ServiceCategoryApiTest.php`:
- `test_lists_only_current_tenant_service_categories` — multi-tenant isolation via global scope.
- `test_creates_a_service_category_as_admin` — admin auth + 201.
- `test_rejects_create_for_attendant` — non-admin → 403.
- `test_requires_name_on_create` — 422 with `name` validation error.
- `test_rejects_duplicate_name_within_tenant` — 422 with unique constraint.
- `test_updates_a_service_category_as_admin` — 200.
- `test_blocks_delete_when_services_attached` — 422 with count.
- `test_soft_deletes_when_unused` — 204 + `assertSoftDeleted`.
- `test_list_all_endpoint_returns_unpaginated` — for select population.

`tests/Feature/Api/ExpenseCategoryApiTest.php`: same shape.

`tests/Feature/Api/ServiceApiTest.php` (modified):
- `test_creates_service_with_categories` — `category_ids` accepted; pivot created.
- `test_rejects_invalid_category_ids` — `category_ids: [999]` where 999 doesn't exist → 422.
- `test_rejects_category_id_from_other_tenant` — cross-tenant category → 422.
- `test_filter_by_category` — `GET /api/services?category_ids[]=1` returns only services with category 1.

`tests/Feature/Api/MonthlyExpenseApiTest.php` (modified): analogous changes; remove the existing `test_requires_valid_category` test that asserted the old `Rule::in([...])` behavior (replace with the new validation).

`tests/Feature/Api/LegacyCategoriesBackwardCompatTest.php`:
- `test_legacy_services_categories_endpoint_returns_managed_categories`
- `test_legacy_monthly_expenses_categories_endpoint_returns_managed_categories`

`tests/Feature/Api/CategoryMigrationTest.php`:
- `test_migration_collapses_distinct_free_text_values` — seed `services` with rows having `category = 'Cabelo'`, `category = 'cabelo'`, `category = ' Cabelo '`; run migration in a test; assert a single `ServiceCategory` was created with normalized name and three pivot rows.
- `test_migration_creates_default_expense_categories_for_existing_orgs` — seed an organization with no categories; run migration; assert the 12 default categories exist.
- `test_migration_preserves_existing_data` — after migration, original `services` rows still exist with same IDs and content (minus the legacy `category` value, which is nulled).

Test environment: SQLite in-memory via `RefreshDatabase`. Run with `composer run test` or `php artisan test --filter=…`.

## Development Sequencing

### Build Order

1. **New migrations: `service_categories`, `expense_categories`, `service_category_service`, `expense_category_monthly_expense`** — no dependencies. The legacy `services.category` and `monthly_expenses.category` columns are left untouched (still nullable).
2. **New Eloquent models: `ServiceCategory`, `ExpenseCategory`** — depends on step 1.
3. **New policies: `ServiceCategoryPolicy`, `ExpenseCategoryPolicy`** — depends on step 2.
4. **New factories: `ServiceCategoryFactory`, `ExpenseCategoryFactory`** — depends on step 2.
5. **New Form Requests: `StoreServiceCategoryRequest`, `UpdateServiceCategoryRequest`, `StoreExpenseCategoryRequest`, `UpdateExpenseCategoryRequest`** — depends on step 2.
6. **New controllers: `ServiceCategoryController`, `ExpenseCategoryController`** — depends on steps 3-5.
7. **New API routes** — depends on step 6. The `list/all` route is declared before `apiResource`.
8. **New Inertia web routes + new Vue pages: `ServiceCategories.vue`, `ExpenseCategories.vue`** — depends on steps 2, 5, 6.
9. **Update `useNavigation.ts`** — depends on step 8 (uses the route names from step 7's web counterpart).
10. **New `MultiSelect.vue` component + `useClickOutside` composable** — depends on no specific prior step, can be built in parallel with step 8. Self-contained.
11. **Modify `Service` and `MonthlyExpense` models** — add the `categories()` `belongsToMany` relation. Depends on step 1 (pivot tables exist).
12. **Modify `ServiceController` and `MonthlyExpenseController`** — add `category_ids` validation; sync the pivot. Depends on step 11.
13. **Modify Form Requests: `StoreServiceRequest`/`UpdateServiceRequest` (or inline-validate in controller, TBD per current ServiceController convention) + `StoreMonthlyExpenseRequest`/`UpdateMonthlyExpenseRequest`** — depends on step 12. Replace the `category` string with `category_ids` array.
14. **Modify the legacy `categories()` endpoints in `ServiceController` and `MonthlyExpenseController`** — depends on step 2. Switch the data source to the new models.
15. **Modify `Services.vue` (form)** — replace `<input list>` with `<MultiSelect v-model="form.category_ids" :options="serviceCategoryOptions" />`. Depends on steps 10, 13.
16. **Modify the Monthly Expense form (in `Reports.vue` or a new dedicated page)** — same change as step 15. Depends on steps 10, 13.
17. **Update `ServiceFactory` and `MonthlyExpenseFactory`** — attach a random category by default. Depends on step 11.
18. **Update `DatabaseSeeder`** — add `ServiceCategory` and `ExpenseCategory` seed records and attach to existing seeded services/expenses. Depends on step 17.
19. **Data migration: `MigrateLegacyCategories`** — one-time migration that collapses free-text `services.category` values into new `ServiceCategory` records and links via the pivot; creates the 12 default `ExpenseCategory` records for every existing organization and links any current `monthly_expenses.category` values to the corresponding `ExpenseCategory`. Depends on steps 1, 2, 11.
20. **Tests for all new components and the migration** — depends on steps 6, 7, 8, 12, 19. Run the full suite and fix any breakage.
21. **Run `npm run check:imports`** — depends on steps 8, 9, 10, 15, 16. Ensures `@/Components/`, `@/Pages/`, etc. casing is correct.

### Technical Dependencies

- The existing `BelongsToOrganization` trait and `TenantManager` singleton — no changes needed.
- The existing `User::isAdmin(int $organizationId)` helper — no changes needed.
- `radix-vue`, `class-variance-authority`, `clsx`, `tailwind-merge` — already in `package.json`. The new `MultiSelect` uses only the last three for utility composition (via `cn()` from `lib/utils.ts`).
- No new Composer or npm packages required.

## Monitoring and Observability

This is a CRUD feature with no novel operational concerns. Standard Laravel logging applies.

- **Log events:**
  - `ServiceCategory` / `ExpenseCategory` create/update/delete → existing Eloquent event log (none currently, so no new logs).
  - The data migration logs a summary at `info` level: number of distinct values collapsed, number of pivot rows created, number of default expense categories seeded per org.
- **Metrics:** None required. Usage can be inferred from `route('api.service-categories.index')` hits in existing APM (none configured).
- **Alerting:** None required.

## Technical Considerations

### Key Decisions

| Decision | Rationale | Trade-offs | Alternatives rejected |
|----------|-----------|-----------|------------------------|
| Custom `MultiSelect.vue` component (ADR-002) | Matches existing inline-CRUD aesthetic; no new deps; small footprint | Bespoke a11y (focus, keyboard) | shadcn-vue primitives; native `<select multiple>` |
| Pivot tables without `SoftDeletes` + hard-cascade (ADR-003) | Matches existing `organization_user` pivot precedent; simpler schema | Soft-deleting an in-use category via tinker leaves orphan pivot rows (API blocks this anyway) | SoftDeletes on pivots; no soft-delete on categories; DB triggers |
| Single-request body with `category_ids` (sync) | One request, one transaction; matches typical CRUD semantics | Couples the parent model and pivot in the same write | Separate attach/detach/sync endpoints |
| Inline `exists:` rule with tenant scope | Built-in Laravel rule; no custom class needed | Couples the rule to the tenant context (acceptable since `TenantManager` is global) | Custom `BelongsToTenantCategories` Rule class; controller-level validation |
| Admin-only mutations | Matches `ServicePackageTemplatePolicy` precedent; categories are a catalog concern | Attendants cannot add new categories; tradeoff for control | Any-tenant-member; read-only for attendants |
| Block delete with 422 + count | Better UX (clear message); explicit; no data loss | Cannot force-delete via the API | Soft-delete anyway; cascade force-delete |
| Auto-create 12 default expense categories per org | Immediate value; matches the existing `Rule::in([...])` data; no empty-state friction | New orgs get a fixed catalog; future customization needed | Empty by default |

### Known Risks

- **A11y of custom MultiSelect** — Likelihood: medium. Mitigation: explicit `role="listbox"`, `aria-multiselectable="true"`, `aria-activedescendant`, focus management, Escape-to-close, click-outside, keyboard arrow nav. Document keyboard shortcuts in the component docblock.
- **Migration duplicate detection false positives** — Likelihood: low. Free-text values like "Cabelo" and "Cabelo " (trailing space) must collapse to one category. The migration normalizes via `trim()` + `mb_strtolower()`. False positives (collapsing two distinct categories that happen to share case-insensitive name) are a known compromise; documented as acceptable for MVP.
- **Backward-compat breakage for clients** — Likelihood: low. The legacy `/api/services/categories` and `/api/monthly-expenses/categories/list` endpoints are preserved. The breaking change is for clients that POST/PUT `services` or `monthly-expenses` with the legacy `category` string field — these will be silently ignored (the field is removed from validation). Mitigation: log a deprecation warning at the controller level for the first 30 days.
- **Form Request validator changes** — Likelihood: low. The `Service` controller currently uses inline `$request->validate([...])`; the new `category_ids` validation will be added inline (matching the existing style). For MonthlyExpense, the existing `StoreMonthlyExpenseRequest`/`UpdateMonthlyExpenseRequest` will be modified.
- **`apiResource` route conflict with `list/all`** — Likelihood: zero. Pattern is already used in the codebase (`/api/services/categories` declared before `apiResource('services')`). The new `list/all` route follows the same pattern.

## Architecture Decision Records

- [ADR-001: Dedicated Category CRUDs](adrs/adr-001.md) — Two separate list pages for service and expense categories, full CRUD lifecycle, multi-select tag assignment.
- [ADR-002: Custom Vue Multi-Select Component](adrs/adr-002.md) — Build a bespoke `MultiSelect.vue` matching the inline-CRUD aesthetic, instead of generating shadcn-vue Popover/Command/Checkbox primitives.
- [ADR-003: Pivot Tables Without SoftDeletes + Hard-Delete Cascade](adrs/adr-003.md) — Pivots are simple join tables with `cascadeOnDelete`; soft-delete on the category does NOT cascade to the pivot, but the API blocks delete when usage > 0.
