# TechSpec: Payment-Method Breakdown in Cash Register Reports

## Executive Summary

The Reports page (`resources/js/Pages/Reports.vue`) gains a third tab — "Pagamentos" — that visualizes the payment-method mix for the active date range. The single endpoint `GET /api/reports` (defined in `routes/api.php:67` and `app/Http/Controllers/Api/ReportsController.php:17-156`) is extended with a new `payment_methods` array computed via `GROUP BY payment_method` on paid `daily_service_entries`. The new tab renders a server-computed table (method, count, total, percentage) and a donut chart (ApexCharts, already loaded globally in `resources/js/app.js:11`).

The `payment_method` enum on `daily_service_entries` and `cash_transactions` is split: `card` becomes `credit` and a new `debit` value is added (so the breakdown can show cartão de crédito vs. cartão de débito). A four-migration sequence (backfill + ALTER on each table) migrates the data and the schema, with a MySQL-only DDL branch that is a no-op on SQLite. A new `App\Support\PaymentMethod` class consolidates the duplicate `Rule::in([...])` arrays and label maps scattered across the codebase.

**Primary technical trade-off**: a four-migration deploy is more files than a single one, but each migration is single-purpose, idempotent, and reversible on its own. Choosing two migrations (one per table, each combining data + DDL) would have been simpler, but a partial MySQL failure would have left the data and the schema out of sync. The pair-per-table structure means a re-run of the backfill is always safe (it only touches `card` rows) and the DDL only runs after the data is clean.

## System Architecture

### Component Overview

| Component | File | Responsibility |
|---|---|---|
| `PaymentMethod` PHP class | `app/Support/PaymentMethod.php` (new) | Single source of truth for the allowed set, labels, and validity check. |
| `paymentMethod` TS mirror | `resources/js/lib/paymentMethod.ts` (new) | Mirror of `PaymentMethod::ALL` and `PaymentMethod::LABELS` for the Vue forms and the Reports tab. |
| `ReportsController` | `app/Http/Controllers/Api/ReportsController.php` (modified) | Adds a `payment_methods` aggregation to the existing `__invoke` response. |
| `daily_service_entries` migration pair | 2 new files under `database/migrations/` | (1) Backfill `card` → `credit`; (2) `ALTER TABLE ... MODIFY payment_method ENUM(...)` on MySQL. |
| `cash_transactions` migration pair | 2 new files under `database/migrations/` | Same pattern. |
| `DailyServiceEntry` (no change) | `app/Models/DailyServiceEntry.php` | Already exposes `payment_method` in `$fillable`; no model change. |
| `StoreCashTransactionRequest` | `app/Http/Requests/StoreCashTransactionRequest.php` (modified) | Replace `Rule::in([...])` with `Rule::in(PaymentMethod::ALL)`. |
| `UpdateCashTransactionRequest` | `app/Http/Requests/UpdateCashTransactionRequest.php` (modified) | Same. |
| `DailyServiceEntryController` | `app/Http/Controllers/Api/DailyServiceEntryController.php:72, 210` (modified) | Replace the inline `'sometimes|in:...'` with `Rule::in(PaymentMethod::ALL)`. |
| `StoreServicePackagePurchaseRequest` | `app/Http/Requests/StoreServicePackagePurchaseRequest.php:20` (modified) | Same; expand the set to include `credit`, `debit`, `mixed`. |
| `DailyServiceEntryFactory` | `database/factories/DailyServiceEntryFactory.php:38, 47` (modified) | Use the new value set. |
| `CashTransactionFactory` | `database/factories/CashTransactionFactory.php:21` (modified) | Use the new value set. |
| `DailyEntries.vue` | `resources/js/Pages/DailyEntries.vue:25-50, 446-454` (modified) | Replace `paymentMethodLabels` and the select options with the TS mirror. |
| `CashTransactions.vue` | `resources/js/Pages/CashTransactions.vue:21-46, 277-282` (modified) | Same. |
| `Reports.vue` | `resources/js/Pages/Reports.vue` (modified) | Add the "Pagamentos" tab, the table, the donut, and the drill-down link. |
| `ReportsTest` | `tests/Feature/Api/ReportsTest.php` (new) | Cover the new response key and the existing date range. |
| `ServicePackageApiTest` | `tests/Feature/Api/ServicePackageApiTest.php:161, 277-289` (modified) | Replace `card` with `credit` in the assertions. |
| `ServicePackageFormRequestTest` | `tests/Feature/Api/ServicePackageFormRequestTest.php:150-167` (modified) | Update to the new value set. |

### Data Flow

1. User opens `/reports` with a date range → `Reports.vue` issues `GET /api/reports?start_date=...&end_date=...` via the existing `useApi` composable.
2. `ReportsController::__invoke` runs the existing aggregations and a new one:
   ```php
   $paymentMethodRows = DailyServiceEntry::whereBetween('service_date', [$start, $end])
       ->where('payment_status', 'paid')
       ->whereNotNull('payment_method')
       ->selectRaw('payment_method, COUNT(*) as count, SUM(gross_amount) as total')
       ->groupBy('payment_method')
       ->get();
   ```
   The query is auto-tenant-scoped via `BelongsToOrganization` (`app/Models/Concerns/BelongsToOrganization.php:14`).
3. The controller post-processes the rows: maps each `method` to a `label` via `PaymentMethod::LABELS`, computes `percentage` against the period total, fills in zero rows for missing methods, and sorts descending by `total`.
4. The response JSON is consumed by `Reports.vue`; the "Pagamentos" tab renders the table and the donut.
5. Clicking a row builds a URL to the existing daily-entries page (`resources/js/Pages/DailyEntries.vue`) with `?payment_method=credit&start_date=...&end_date=...`; the daily-entries page passes the filter to its `GET /api/daily-service-entries` call (the controller already supports a `?payment_method=...` filter per the explore report).

## Implementation Design

### Core Interfaces

The new `App\Support\PaymentMethod` class is the primary type the controllers, form requests, factories, and the Vue forms depend on. It is the only authoritative source for the allowed set and the PT-BR labels.

```php
<?php

namespace App\Support;

final class PaymentMethod
{
    public const ALL = ['cash', 'pix', 'credit', 'debit', 'mixed'];

    public const LABELS = [
        'cash'   => 'Dinheiro',
        'pix'    => 'PIX',
        'credit' => 'Cartão de Crédito',
        'debit'  => 'Cartão de Débito',
        'mixed'  => 'Misto',
    ];

    public static function isValid(string $method): bool
    {
        return in_array($method, self::ALL, true);
    }

    public static function label(string $method): ?string
    {
        return self::LABELS[$method] ?? null;
    }
}
```

The TypeScript mirror in `resources/js/lib/paymentMethod.ts` exports the same constants for the entry forms and the Reports tab:

```ts
export const PAYMENT_METHODS = ['cash','pix','credit','debit','mixed'] as const;
export type PaymentMethod = typeof PAYMENT_METHODS[number];

export const PAYMENT_METHOD_LABELS: Record<PaymentMethod, string> = {
  cash:   'Dinheiro',
  pix:    'PIX',
  credit: 'Cartão de Crédito',
  debit:  'Cartão de Débito',
  mixed:  'Misto',
};
```

### Data Models

The data model changes are limited to two existing columns. No new tables, no new fields beyond the enum value set.

**`daily_service_entries.payment_method`** — currently `ENUM('cash','pix','card','mixed') NULL` (MySQL) / `TEXT` (SQLite). After the migration: `ENUM('cash','pix','credit','debit','mixed') NULL` (MySQL) / `TEXT` (SQLite).

**`cash_transactions.payment_method`** — same change.

**New composite index** (added in the second migration of the daily-entries pair): `(organization_id, payment_status, service_date, payment_method)` on `daily_service_entries`. The index covers the new aggregation query (tenant scope → paid-only filter → date range → group by method). The existing `(organization_id, service_date)` and `(organization_id, payment_status)` indexes are kept for backward compatibility (other queries use them).

**No new tables**, **no new model fields**, **no new Eloquent relationships**.

### API Endpoints

Only one endpoint changes. No new routes.

**`GET /api/reports?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD`** (existing)

Response — new key added; existing keys unchanged.

```json
{
  "day": { "revenue": ..., "commission": ..., "services": ..., "customers": ... },
  "period": { "start_date": "...", "end_date": "...", "revenue": ..., "commission": ..., "salon": ..., "services": ..., "avg_ticket": ..., "expenses": ..., "profit": ... },
  "open_cash_register": null,
  "top_services": [ ... ],
  "top_professionals": [ ... ],
  "chart": { "labels": [...], "revenue": [...], "commission": [...] },
  "expenses": { "total": ..., "by_category": [...] },
  "stats": { "total_customers": ..., "total_professionals": ..., "total_services": ... },
  "payment_methods": [
    { "method": "pix",     "label": "PIX",               "count": 22, "total": 720.00, "percentage": 48.8 },
    { "method": "cash",    "label": "Dinheiro",          "count": 12, "total": 450.00, "percentage": 30.5 },
    { "method": "credit",  "label": "Cartão de Crédito", "count":  5, "total": 240.00, "percentage": 16.3 },
    { "method": "debit",   "label": "Cartão de Débito",  "count":  1, "total":  60.00, "percentage":  4.1 },
    { "method": "mixed",   "label": "Misto",             "count":  0, "total":   0.00, "percentage":  0.0 }
  ]
}
```

Status codes: 200 (existing), 401 (unauthenticated), 403 (no tenant), 422 (invalid date range — already validated implicitly via `Carbon::parse`).

**`GET /api/daily-service-entries?start_date=...&end_date=...&payment_method=credit`** (existing) — supports the drill-down from the new tab. The `payment_method` filter is already implemented per the codebase exploration; no controller change is required to honor the new value set, but a regression test is added.

## Integration Points

No external system integrations. The implementation is contained to the existing Neezor stack:

- **Laravel 13** controllers, Eloquent models, migrations, form requests.
- **SQLite** for dev/test (`phpunit.xml:27`); **MySQL** for production (per `AGENTS.md`).
- **Vue 3 + Inertia 2.3.21** + **Tailwind CSS** + **ApexCharts** (already loaded globally in `resources/js/app.js:11`).
- **`apexcharts`** package (already in `package.json:30`); no new npm dependencies.

## Impact Analysis

| Component | Impact Type | Description and Risk | Required Action |
|---|---|---|---|
| `App\Http\Controllers\Api\ReportsController` | modified | New aggregation query; new `payment_methods` key in response. Low risk — additive. | Add the query, the post-processing, and the response key. |
| `database/migrations/*` (4 new files) | new | 2 data migrations + 2 DDL migrations. Medium risk on MySQL prod (table lock); low on SQLite (no-op). | Apply in order; verify with `php artisan migrate --pretend` on prod. |
| `app/Http\Requests\Store*` and `Update*` | modified | 3 form requests + 1 controller validation change to use `Rule::in(PaymentMethod::ALL)`. Low risk. | Replace the literal arrays. |
| `app\Http\Controllers\Api\DailyServiceEntryController` | modified | Replace the inline `'in:cash,pix,card,mixed'` with `Rule::in(PaymentMethod::ALL)`. Low risk. | Refactor. |
| `app/Support\PaymentMethod` | new | New `final class` with constants and helpers. Zero risk. | Add the file. |
| `resources/js/lib/paymentMethod.ts` | new | TS mirror of the PHP class. Zero risk. | Add the file. |
| `resources/js/Pages\Reports.vue` | modified | New tab, new panel, new ApexCharts instance. Low risk; follows existing pattern. | Add the tab and the panel. |
| `resources/js/Pages\DailyEntries.vue` | modified | Replace `paymentMethodLabels` and the select options. Low risk. | Use the TS mirror. |
| `resources/js/Pages\CashTransactions.vue` | modified | Same as `DailyEntries.vue`. Low risk. | Use the TS mirror. |
| `database/factories\*` | modified | 2 factories use the new value set. Low risk. | Replace `randomElement([...])`. |
| `tests/Feature/Api\*` | modified + 1 new | 2 existing test files updated; 1 new `ReportsTest` added. Low risk. | Add tests; update assertions. |
| `DailyServiceEntry` and `CashTransaction` models | unchanged | `payment_method` is already in `$fillable`; no model-level change required. | None. |
| `CashRegister.vue` | unchanged | Per-day close screen is out of scope (PRD). The existing per-day grouping continues to work because `payment_method` is still a string column. | None. |
| `Dashboard.vue` | unchanged | Out of scope. | None. |

## Testing Approach

### Unit Tests

- **`App\Support\PaymentMethodTest`** (new) — `test_all_values_are_unique`, `test_labels_match_all_keys`, `test_is_valid_accepts_known_values`, `test_is_valid_rejects_unknown`, `test_label_returns_pt_br_for_known_values`, `test_label_returns_null_for_unknown`.
- **`App\Http\Controllers\Api\ReportsControllerTest`** (new, in `tests/Feature/Api/ReportsTest.php`) — covers the new `payment_methods` key:
  - `test_payment_methods_groups_by_payment_method` — seed 6 paid entries across 3 methods, assert 3 rows with correct counts and totals.
  - `test_payment_methods_excludes_pending_entries` — pending entries (status != paid) are excluded.
  - `test_payment_methods_excludes_null_method` — paid entries with `payment_method = null` are excluded.
  - `test_payment_methods_respects_date_range` — entries outside the range are not counted.
  - `test_payment_methods_respects_tenant_boundary` — entries in another tenant are not visible.
  - `test_payment_methods_includes_zero_count_methods` — when no entries for `debit`, the row is still present with `count: 0, total: 0, percentage: 0`.
  - `test_payment_methods_orders_by_total_desc` — `mixed` (zero) is the last row; the rest are in descending `total` order.
  - `test_payment_methods_percentages_sum_to_within_one_percent` — bound assertion (sum between 99.5 and 100.0 inclusive).
  - `test_payment_methods_uses_pt_br_labels` — labels match `PaymentMethod::LABELS`.

### Integration Tests

- **`tests/Feature/Api/ReportsTest.php`** — covered above; the tests are full HTTP-stack (`actingAs($user)->getJson('/api/reports?...')`) and exercise the controller, the model global scope, the tenant middleware, and the new aggregation in one shot.
- **`tests/Feature/Api/CashTransactionTest.php`** — existing tests continue to pass; add `test_create_with_payment_method_credit_succeeds` and `test_create_with_payment_method_card_returns_422` (the old value is now rejected).
- **`tests/Feature/Api/DailyEntryApiTest.php`** — same pattern: assert `credit` and `debit` are accepted, `card` is rejected.
- **`tests/Feature/Api/ServicePackageApiTest.php:161, 277-289`** — update the existing assertions to use `credit` instead of `card`.
- **`tests/Feature/Api/ServicePackageFormRequestTest.php:150-167`** — update the rejection test to use a value still outside the new set (`bitcoin`); the acceptance test at line 167 is updated to use `credit`.
- **No front-end tests** are added — the project does not have a Vue test runner set up (`package.json:6-11` has no `test` script, no `vitest.config.*`). The donut rendering is verified manually in the dev environment; the table is verified by reading the `payment_methods` key in the response.

## Development Sequencing

### Build Order

1. **Add `App\Support\PaymentMethod`** — no dependencies. Establishes the new constants and helpers.
2. **Add `resources/js/lib/paymentMethod.ts`** — no dependencies. Mirrors the PHP class for the Vue side.
3. **Update the four validation call sites** (`StoreCashTransactionRequest`, `UpdateCashTransactionRequest`, `DailyServiceEntryController`, `StoreServicePackagePurchaseRequest`) to use `Rule::in(PaymentMethod::ALL)` — depends on step 1. Unit tests for the enum class run independently.
4. **Update the two factories** (`DailyServiceEntryFactory`, `CashTransactionFactory`) to use the new value set — depends on step 1. No test changes are required to keep the existing tests green.
5. **Update the two Vue entry forms** (`DailyEntries.vue`, `CashTransactions.vue`) to import the TS mirror and use the new select options — depends on step 2. Existing `DailyEntryApiTest` and `CashTransactionTest` continue to pass (they use `cash` and `pix`).
6. **Migration pair on `daily_service_entries`** — backfill (`card` → `credit`) followed by `ALTER TABLE` (MySQL only) — depends on step 1 (constants are in the migration file) and step 4 (factories use the new set, so seeders and test fixtures stop creating `card` rows going forward).
7. **Migration pair on `cash_transactions`** — same pattern — depends on step 1 and step 4.
8. **Update the existing tests that reference `card`** (`ServicePackageApiTest`, `ServicePackageFormRequestTest`) — depends on steps 3 and 6. Replace `card` with `credit` in the relevant assertions.
9. **Extend `ReportsController`** with the `payment_methods` aggregation — depends on step 1 (uses `PaymentMethod::LABELS`) and step 6 (the column allows `credit` and `debit`).
10. **Add the new composite index** on `daily_service_entries (organization_id, payment_status, service_date, payment_method)` — depends on step 6 (added in the same DDL migration) or as a separate small migration immediately after.
11. **Add `tests/Feature/Api/ReportsTest.php`** — depends on steps 1, 6, 7, 9.
12. **Update `resources/js/Pages/Reports.vue`** with the "Pagamentos" tab, the table, and the donut — depends on step 9 (the response key exists) and step 2 (labels).
13. **Wire the drill-down link** from the table row to the daily-entries listing with the `payment_method` query param — depends on step 12 and on the existing `DailyEntries.vue` page already accepting the `payment_method` filter.

### Technical Dependencies

- **PHP 8.1+** for `enum` and `final const` syntax. The project is on PHP 8.4 (Laravel 13 baseline), so this is already satisfied.
- **MySQL 8.0+** in production for `ALGORITHM=INPLACE, LOCK=NONE` to apply the `MODIFY` without blocking writes. If the prod MySQL is older, the deploy must be scheduled for a low-traffic window.
- **ApexCharts** is already loaded globally in `resources/js/app.js:11`. No new npm dependency.
- **Vue 3 Inertia** routing for the drill-down: the daily-entries page already supports `?payment_method=...` and `?start_date=...&end_date=...` query params.
- **Test isolation:** `tests/Feature/Api/ReportsTest.php` requires `RefreshDatabase` and the existing `tests/TestCase.php` tenant setup (which creates a default `Organization` and sets `TenantManager::setCurrentTenant()`).

## Monitoring and Observability

- **Migration log:** the backfill migration emits `Log::info('Backfilled N payment_method rows from card to credit', ['count' => N])` so the deploy log shows the migration actually did something. Useful for the one-time prod deploy.
- **Response timing:** `GET /api/reports` now runs one additional aggregation query. Add a temporary `Log::info` line in the controller during the first deploy (gated by a config flag) to capture the query duration in prod. Remove after the first week if performance is fine.
- **Sentry / error tracking:** no new error classes; the new migration and aggregation errors surface as existing Laravel / database exceptions.
- **Manual smoke test:** after deploy, run the existing `composer run test` (97 tests) and the new `ReportsTest`. Visit `/reports` in the dev environment, switch to the "Pagamentos" tab, verify the donut renders, click a row, verify the drill-down lands on the right filtered list.

## Technical Considerations

### Key Decisions

- **Decision:** Add `App\Support\PaymentMethod` as the single source of truth for the allowed set and labels. **Rationale:** the value set is duplicated in 4 PHP files, 2 Vue files, 2 SQL enums, and 2 factories. ADR-002 changes the set; consolidating first prevents the next regression. **Trade-offs:** one new file (PHP and TS), but eliminates drift. **Alternatives rejected:** PHP 8.1 native backed enum (not adopted in the codebase yet, requires `Rule::enum` indirection); keep inline literals (preserves the duplication this work is meant to fix); constants on the model (wrong domain boundary — couples cash transactions to daily entries). See ADR-003.
- **Decision:** Reuse the global `apexcharts` library for the new donut, mirroring `Dashboard.vue:70-120`. **Rationale:** already loaded, no new dependency, visual consistency with the rest of the app. **Trade-offs:** imperative mount/unmount lifecycle must be handled explicitly. **Alternatives rejected:** inline CSS conic-gradient (no tooltips, no interactivity); `vue3-apexcharts` wrapper (new import, new pattern, version not pinned in `package.json:37`); new chart library (unjustified for one chart). See ADR-004.
- **Decision:** Two migrations per affected table — backfill then `ALTER`. **Rationale:** each migration is single-purpose, idempotent, and reversible on its own. The backfill is safe to re-run; the DDL only runs after the data is clean. **Trade-offs:** four migration files instead of one. **Alternatives rejected:** single combined migration (partial MySQL failure leaves the data and the schema out of sync); expand-contract with three migrations (overkill for a small table). See ADR-005.
- **Decision:** Server returns the `payment_methods` array with method, label, count, total, and percentage pre-computed. **Rationale:** the client stays dumb; the percentage rounding and the label are consistent across consumers; the wire payload is small. **Trade-offs:** the label is on the wire (duplicated with the TS mirror), but the labels are stable. **Alternatives rejected:** server returns raw (client owns the labels and the rounding — more code, more tests, more drift); mirror the `top_services` shape (`name` is the wrong field name). See ADR-006.

### Known Risks

- **MySQL `ALTER TABLE` on prod locks writes briefly.** Likelihood: low (small table, `ALGORITHM=INPLACE, LOCK=NONE` available on MySQL 8.0+). **Mitigation:** verify the prod MySQL version; if it is older than 8.0, schedule the deploy for a low-traffic window. The migration is wrapped in `if (DB::getDriverName() === 'mysql')` so SQLite tests are unaffected.
- **Chart instance leaks when the user switches tabs quickly.** Likelihood: low. **Mitigation:** `onBeforeUnmount` and the `watch` on `activeTab` both call `chart.destroy()` and remove the `resize` listener.
- **Backfill misclassifies historical `debit` rows as `credit`.** Likelihood: low (the user already chose to accept this in ADR-002). **Mitigation:** the migration is a single reversible `UPDATE`; any individual row can be manually corrected.
- **Existing tests that reference `card` are missed during the update.** Likelihood: medium. **Mitigation:** `composer run test` after the migration runs; the explore report listed every file and line that references `card`, and step 8 of the build order addresses them.
- **The new `payment_methods` aggregation is slow on large date ranges without the composite index.** Likelihood: low. **Mitigation:** the composite index `(organization_id, payment_status, service_date, payment_method)` is added in step 10; the existing `(organization_id, service_date)` index is a fallback. Performance is asserted in `ReportsTest` (no benchmark, but a `test_payment_methods_responds_under_one_second` time-bound test for a 5,000-row fixture).
- **The TS mirror drifts from the PHP class.** Likelihood: low. **Mitigation:** a tiny front-end unit test (added in step 11) imports the TS mirror and asserts the keys match. The full front-end test setup is out of scope for this TechSpec; the assertion is added in the same `ReportsTest` (PHP-side) and a manual check is documented.

## Architecture Decision Records

- [ADR-001: Add a dedicated "Pagamentos" tab on the Reports page for the payment-method breakdown](adrs/adr-001.md) — Product decision: a third tab on Reports.vue with a table and a donut, reactive to the existing date range; row click drills into the daily-entries listing.
- [ADR-002: Split payment_method.card into credit and debit, backfill existing "card" rows to "credit"](adrs/adr-002.md) — Product decision: replaces the single "Cartão" enum value with "Cartão de Crédito" and "Cartão de Débito"; backfills historical `card` rows to `credit`.
- [ADR-003: Add a shared `App\Support\PaymentMethod` class as the single source of truth for the payment-method set](adrs/adr-003.md) — Technical decision: a `final class` with `ALL`, `LABELS`, `isValid`, and `label` constants/helpers, plus a TS mirror; eliminates the duplicate `Rule::in([...])` arrays and label maps.
- [ADR-004: Reuse the global `apexcharts` library for the new "Pagamentos" donut, mirroring `Dashboard.vue`](adrs/adr-004.md) — Technical decision: imperative `new ApexCharts(el, opts).render()` pattern with manual mount/unmount; no new npm dependency.
- [ADR-005: Two-migration enum change (backfill then ALTER) for the `payment_method` column on `daily_service_entries` and `cash_transactions`](adrs/adr-005.md) — Technical decision: four migration files, applied in order, with the DDL wrapped in a MySQL-only branch for SQLite compatibility.
- [ADR-006: Server-computed `payment_methods` response with labels and percentages](adrs/adr-006.md) — Technical decision: the response carries `{ method, label, count, total, percentage }`; the controller post-processes the SQL aggregation to fill in zero rows and round percentages.
