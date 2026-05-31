# TechSpec — Pacotes de Serviços (Service Packages)

## Executive Summary

This specification covers the implementation of the Service Packages module for the Neezor salon management SaaS. The module allows admins to define package templates (N sessions at a fixed price), sell them to clients, and track session usage with automatic suggestions during scheduling.

**Primary trade-off:** Two-table model (templates + purchases) + history table trades implementation complexity for clear separation between "package definition" and "client purchase instance" — ensuring that editing a template does not corrupt historical purchase data.

## System Architecture

### Component Overview

The feature spans four components across backend and frontend:

| Component | Purpose | Location |
|-----------|---------|----------|
| `ServicePackageTemplate` | Domain model for package definition (admin CRUD) | `app/Models/` |
| `ServicePackagePurchase` | Domain model for client purchase instances | `app/Models/` |
| `ServicePackageUsage` | Domain model for session usage history | `app/Models/` |
| `PackageService` | Business logic: detect availability, decrement counter | `app/Services/` |
| `ServicePackageController` | REST API for templates | `app/Http/Controllers/Api/` |
| `ServicePackagePurchaseController` | REST API for purchases + sales | `app/Http/Controllers/Api/` |
| `Packages.vue` | Admin UI: template CRUD + purchase list | `resources/js/Pages/` |
| Customer detail section | Client package ledger (extend existing) | `resources/js/Pages/Customer.vue` |

### Data Flow

1. Admin creates `ServicePackageTemplate` via `ServicePackageController`.
2. Admin sells package → `ServicePackagePurchaseController::store` creates `ServicePackagePurchase` with `sessions_remaining = template.sessions_quantity`, decrements cash register, creates `ServicePackageUsage` entry.
3. Receptionist creates `Appointment` or `DailyServiceEntry` → backend checks `PackageService::getActivePurchaseForCustomer()` → if found, returns package suggestion in response.
4. Receptionist confirms → `PackageService::useSession()` decrements `sessions_remaining`, creates `ServicePackageUsage` row.

## Implementation Design

### Core Interfaces

#### ServicePackageTemplate Model

```php
class ServicePackageTemplate extends Model
{
    use HasFactory, SoftDeletes, BelongsToOrganization;

    protected $fillable = ['name', 'sessions_quantity', 'price', 'is_active'];
    protected $casts = ['price' => 'decimal:2', 'sessions_quantity' => 'integer', 'is_active' => 'boolean'];

    public function purchases(): HasMany
    {
        return $this->hasMany(ServicePackagePurchase::class, 'package_template_id');
    }
}
```

#### ServicePackagePurchase Model

```php
class ServicePackagePurchase extends Model
{
    use HasFactory, BelongsToOrganization;

    protected $fillable = ['customer_id', 'package_template_id', 'sessions_total', 'sessions_remaining', 'purchase_date'];
    protected $casts = ['sessions_total' => 'integer', 'sessions_remaining' => 'integer', 'purchase_date' => 'date'];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function template(): BelongsTo { return $this->belongsTo(ServicePackageTemplate::class, 'package_template_id'); }
    public function usages(): HasMany { return $this->hasMany(ServicePackageUsage::class, 'package_purchase_id'); }
}
```

#### PackageService (Business Logic)

```php
class PackageService
{
    public static function getActivePurchaseForCustomer(Customer $customer): ?ServicePackagePurchase
    {
        return ServicePackagePurchase::where('customer_id', $customer->id)
            ->where('sessions_remaining', '>', 0)
            ->orderByDesc('sessions_remaining')
            ->first();
    }

    public static function useSession(ServicePackagePurchase $purchase): void
    {
        $purchase->decrement('sessions_remaining');
        ServicePackageUsage::create(['package_purchase_id' => $purchase->id]);
    }
}
```

### Data Models

#### Migrations

**`service_package_templates`**
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `organization_id` | bigint | FK → organizations, cascadeOnDelete |
| `name` | string | e.g., "Pacote Manicure" |
| `sessions_quantity` | integer unsigned | e.g., 4 |
| `price` | decimal(10,2) | total price |
| `is_active` | boolean | default true |
| `created_at`, `updated_at` | timestamp | |
| `deleted_at` | timestamp | soft delete |

Index: `[organization_id, is_active]`

**`service_package_purchases`**
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `organization_id` | bigint | FK → organizations, cascadeOnDelete |
| `customer_id` | bigint | FK → customers |
| `package_template_id` | bigint | FK → service_package_templates |
| `sessions_total` | integer unsigned | copied from template at purchase time |
| `sessions_remaining` | integer unsigned | decremented on use |
| `purchase_date` | date | |
| `created_at`, `updated_at` | timestamp | |

Index: `[customer_id, sessions_remaining]`

**`service_package_usages`**
| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | PK |
| `package_purchase_id` | bigint | FK → service_package_purchases |
| `appointment_id` | bigint nullable | FK → appointments |
| `daily_entry_id` | bigint nullable | FK → daily_service_entries |
| `used_at` | timestamp | |
| `created_at` | timestamp | |

**Add to `daily_service_entries`:** `package_purchase_id` nullable, `package_session_used` boolean (default false).

**Add to `appointments`:** `package_purchase_id` nullable, `package_session_used` boolean (default false).

### API Endpoints

#### Package Templates

| Method | Path | Description |
|--------|------|-------------|
| GET | `/api/service-package-templates` | List active templates (admin) |
| POST | `/api/service-package-templates` | Create template |
| PUT | `/api/service-package-templates/{id}` | Update template |
| DELETE | `/api/service-package-templates/{id}` | Soft delete template |

#### Package Purchases

| Method | Path | Description |
|--------|------|-------------|
| GET | `/api/service-package-purchases` | List purchases (admin) |
| POST | `/api/service-package-purchases` | Sell package to client |
| GET | `/api/customers/{id}/packages` | Get client package ledger |
| POST | `/api/customers/{id}/use-package` | Confirm package session use (called after appointment/entry creation) |

Request `POST /api/service-package-purchases`:
```json
{
  "customer_id": 1,
  "package_template_id": 1,
  "payment_method": "pix"
}
```

Response includes updated `sessions_remaining` and creates a `CashTransaction` income entry.

## Integration Points

### Cash Register Integration

When a package is sold, a `CashTransaction` income entry is created with:
- `type`: `income`
- `amount`: package `price`
- `payment_method`: provided at sale
- `description`: "Venda de pacote: {package_name}"

This ensures the cash register's `expected_amount` reflects the revenue immediately at sale time.

**Constraint:** Sell operation fails if no open cash register exists (same validation as `DailyServiceEntry`).

### Appointment / DailyServiceEntry Integration

The `PackageService::getActivePurchaseForCustomer()` is called:
- In `AppointmentController::store` — returns package suggestion in response
- In `DailyServiceEntryController::store` — returns package suggestion in response

The frontend displays the suggestion and calls `POST /api/customers/{id}/use-package` with the `purchase_id` and the `appointment_id` or `daily_entry_id`. The backend decrements `sessions_remaining` and links the usage record.

**Constraint:** If `sessions_remaining` is 0, no suggestion is returned. If the user declines, the flow continues normally with standard payment.

### Customer Detail (Ledger)

The existing `CustomerController::show` response is extended to include the customer's `service_package_purchases` with their `usages`. No new endpoint needed.

## Impact Analysis

| Component | Impact Type | Description | Required Action |
|-----------|-------------|-------------|-----------------|
| `app/Models/ServicePackageTemplate.php` | new | Template model with BelongsToOrganization | Create file |
| `app/Models/ServicePackagePurchase.php` | new | Purchase model with relationships | Create file |
| `app/Models/ServicePackageUsage.php` | new | Usage history model | Create file |
| `app/Services/PackageService.php` | new | Business logic layer | Create file |
| `app/Http/Controllers/Api/ServicePackageTemplateController.php` | new | Template CRUD | Create file |
| `app/Http/Controllers/Api/ServicePackagePurchaseController.php` | new | Purchase operations | Create file |
| `app/Policies/ServicePackageTemplatePolicy.php` | new | Admin-only access | Create file |
| `app/Policies/ServicePackagePurchasePolicy.php` | new | Admin-only access | Create file |
| `app/Http/Requests/StoreServicePackageTemplateRequest.php` | new | Validation | Create file |
| `app/Http/Requests/UpdateServicePackageTemplateRequest.php` | new | Validation | Create file |
| `app/Http/Requests/StoreServicePackagePurchaseRequest.php` | new | Validation | Create file |
| `app/Http/Requests/UsePackageSessionRequest.php` | new | Validation | Create file |
| `database/migrations/YYYY_*_create_service_package_tables.php` | new | 3 tables + 2 add columns | Create migration |
| `database/factories/ServicePackageTemplateFactory.php` | new | Factory for tests | Create file |
| `routes/api.php` | modified | Add new routes | Add 8 routes |
| `app/Http/Controllers/Api/AppointmentController.php` | modified | Call PackageService | Add suggestion logic |
| `app/Http/Controllers/Api/DailyServiceEntryController.php` | modified | Call PackageService | Add suggestion logic |
| `app/Http/Controllers/Api/CustomerController.php` | modified | Include package ledger | Extend response |
| `resources/js/Pages/Packages.vue` | new | Admin UI | Create page |
| `resources/js/Pages/Customer.vue` | modified | Show package ledger section | Add section |
| `tests/Feature/Api/ServicePackageApiTest.php` | new | Feature tests | Create file |
| `tests/Feature/Api/AppointmentPackageTest.php` | new | Package suggestion tests | Create file |

## Testing Approach

### Unit Tests

- `PackageService::getActivePurchaseForCustomer` — returns null when no purchase, returns purchase with most sessions when multiple exist, ignores purchases with 0 remaining.
- `PackageService::useSession` — decrements counter, creates usage record, throws if counter already 0.
- Validation: package template fields, purchase fields, `use-package` with expired session.

### Integration Tests

- Sell package with open cash register → creates purchase + cash transaction + correct `sessions_remaining`.
- Sell package without open cash register → returns 422.
- Schedule appointment for client with package → API response includes `package_suggestion`.
- Confirm package use → `sessions_remaining` decrements, `service_package_usages` created, `daily_entry` or `appointment` updated.
- Decline package use → schedule proceeds normally, counter unchanged.
- Customer ledger → returns all purchases with usages count.

### Test Data

Use `RefreshDatabase` trait with SQLite in-memory. Factories for `ServicePackageTemplate`, `ServicePackagePurchase`, `ServicePackageUsage`. Set up: open cash register, customer with existing purchase.

## Development Sequencing

### Build Order

1. **Database migration** — creates 3 tables + adds columns to `daily_service_entries` and `appointments`. No dependencies.
2. **Models** — `ServicePackageTemplate`, `ServicePackagePurchase`, `ServicePackageUsage` with factories. Depends on step 1.
3. **Policies** — `ServicePackageTemplatePolicy`, `ServicePackagePurchasePolicy`. Depends on step 2.
4. **Form Requests** — validation classes for all 4 store/update endpoints. Depends on step 3.
5. **`PackageService`** — business logic class. Depends on step 2.
6. **`ServicePackageTemplateController`** — CRUD for templates. Depends on steps 4, 5.
7. **`ServicePackagePurchaseController`** — sell package + cash transaction integration. Depends on steps 4, 5.
8. **Routes** — add all 8 new API routes in `routes/api.php`. Depends on steps 6, 7.
9. **Extend `CustomerController`** — add package ledger to customer response. Depends on step 2.
10. **Extend `AppointmentController`** — call `PackageService` in `store`. Depends on steps 5, 8.
11. **Extend `DailyServiceEntryController`** — call `PackageService` in `store`. Depends on steps 5, 8.
12. **`UsePackageSessionController`** — handle session use confirmation. Depends on steps 5, 8.
13. **Vue page `Packages.vue`** — admin UI for template CRUD and purchase list. Depends on steps 6, 7, 8.
14. **Extend `Customer.vue`** — add package ledger section to customer detail. Depends on step 9.
15. **Feature tests** — `ServicePackageApiTest`, `AppointmentPackageTest`. Depends on steps 6-12.
16. **Lint + typecheck** — `composer run test` passes. Depends on all above.

### Technical Dependencies

- Cash transaction integration requires existing `CashTransaction` model and open register validation.
- Appointment/entry extension requires existing `AppointmentController` and `DailyServiceEntryController` structure.
- Vue page uses existing `useApi` composable and modal pattern from `Services.vue`.

## Monitoring and Observability

- Log: package sale events (`info` level, channel `default`) with `customer_id`, `template_id`, `amount`.
- Log: package usage events (`info`) with `purchase_id`, `remaining_before`, `remaining_after`.
- No dedicated metrics needed for MVP. Future: track `package_suggestion_accepted` vs `declined` rate.

## Technical Considerations

### Key Decisions

**Revenue at sale time (vs. at use time):** Package sale creates `CashTransaction` income immediately when sold. This reflects actual money flow and ensures cash register accuracy. Alternative (revenue at use) was rejected because it would require complex pro-rata calculation and delay revenue recognition.

**Backend suggestion logic:** The `AppointmentController` and `DailyServiceEntryController` call `PackageService::getActivePurchaseForCustomer()` and include the suggestion in the API response. The frontend only displays it. This keeps business rules centralized in PHP and avoids duplicating logic in Vue.

**Single active purchase suggestion:** When a customer has multiple active purchases, suggest the one with the most `sessions_remaining`. This maximizes usage of the most "at-risk" package and simplifies UX.

### Known Risks

- **Race condition on counter:** Two simultaneous session uses could both read `sessions_remaining = 1` and decrement to 0. Mitigation: use `atomic` decrement (`decrement()` Eloquent method handles this) and validate `sessions_remaining > 0` before use.
- **Package sale without open register:** Fails with 422. Risk: low since admin is warned. Mitigation: UI could check register status before showing "sell" button.
- **Linking usage to appointment/entry:** If an appointment is cancelled after package session was used, the session is not automatically refunded. Mitigation: implement reversal logic in appointment cancellation flow (Phase 2 scope).

## Architecture Decision Records

- [ADR-001: Pacotes de Serviços Completos](adrs/adr-001.md) — Product decision: implement full module with automated session tracking, automatic suggestion at scheduling, and reports.
- [ADR-002: Service Package Data Model](adrs/adr-002.md) — Technical decision: two-table model (templates + purchases) with dedicated usage history table, following existing Laravel conventions.
