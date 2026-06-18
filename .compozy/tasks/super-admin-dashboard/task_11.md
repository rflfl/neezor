---
status: completed
title: PlatformMetricsService + cached GET /api/admin/metrics + full Admin/Dashboard.vue (KPIs + charts + per-tenant table + least active view)
type: backend
complexity: high
dependencies:
    - task_07
---

# Task 11: PlatformMetricsService + cached GET /api/admin/metrics + full Admin/Dashboard.vue (KPIs + charts + per-tenant table + least active view)

## Overview

Builds the platform dashboard's data and rendering: the `PlatformMetricsService` that composes the full payload (acquisition KPIs, MRR, per-tenant operational health, "least active" view), the cached JSON endpoint, and the full `Admin/Dashboard.vue` page that renders the KPIs as cards, the MRR chart and acquisition chart with ApexCharts, the per-tenant table, and a "least active tenants" surface. The 60-second cache is per-range (`7d`/`30d`/`90d`/custom). Replaces the placeholder dashboard from task_02.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `app/Services/Admin/PlatformMetricsService.php` with a `snapshot(string $range): array` method
- MUST compute acquisition KPIs: total active tenants, total trial tenants, new signups per day (last 7/30/90), trial→paid conversion rate, churned tenants in the period
- MUST compute MRR estimate: sum of each tenant's current plan's `price_cents`, grouped by plan (basic/pro/enterprise), expansion/contraction events when a plan changed, revenue churn
- MUST compute operational health: per-tenant table with name, plan, status, customer count, services performed, transactions logged, last user login, last activity timestamp
- MUST compute a "least active tenants" surface: top 10 tenants by oldest last-activity, excluding `suspended`
- MUST wrap the heavy computation in `Cache::remember('admin.metrics.'.$range, 60, fn () => ...)` (60-second TTL)
- MUST provide a `invalidate(): void` method that calls `Cache::forget('admin.metrics.7d')`, `Cache::forget('admin.metrics.30d')`, `Cache::forget('admin.metrics.90d')` (used by the controller actions from task_07 to bust the cache on state change)
- MUST NOT use `withoutGlobalScope('organization')` (per ADR-002 — `Organization` and `DailyServiceEntry` and other tenant-scoped models must be queried in the no-tenant mode set by `EnsureSuperAdmin`)
- MUST create `app/Http/Controllers/Admin/DashboardController.php` with a single `metrics` method that returns `Inertia::render('Admin/Dashboard', $this->metrics->snapshot($request->query('range', '30d')))`
- MUST create `app/Http/Controllers/Admin/Api/DashboardController.php` (or reuse the Inertia one with a `?json=1` flag) for the `GET /api/admin/metrics?range=30d` JSON endpoint
- MUST replace the placeholder `resources/js/Pages/Admin/Dashboard.vue` with the full dashboard (KPI cards, ApexCharts line chart for signups, ApexCharts pie chart for MRR by plan, sortable per-tenant table, "least active" panel)
- MUST wire the `invalidate()` call into the tenant state-changing controller actions (suspend, reactivate, changePlan, changeStatus, extendTrial) — small edits to the existing `TenantController` methods
</requirements>

## Subtasks

- [ ] 11.1 Create `PlatformMetricsService` with `snapshot($range)` and `invalidate()`
- [ ] 11.2 Create `Admin\DashboardController` (Inertia) that calls the service and returns the page
- [ ] 11.3 Create the `GET /api/admin/metrics` JSON endpoint (either a second method on the same controller or a sibling controller)
- [ ] 11.4 Mount the Inertia route in `routes/admin.php` (`GET /admin`)
- [ ] 11.5 Mount the JSON route in `routes/api-admin.php` (`GET /api/admin/metrics`)
- [ ] 11.6 Replace `Admin/Dashboard.vue` with the full dashboard (KPI cards + charts + table + least-active panel)
- [ ] 11.7 Wire `PlatformMetricsService::invalidate()` into the 5 tenant state-changing actions from task_07

## Implementation Details

See TechSpec "Core Interfaces" (`PlatformMetricsService::snapshot(string $range): array`) and "Data Models" (per-tenant activity calculations).

The `snapshot($range)` method normalizes the `$range` parameter to a date window: `7d` → `now()->subDays(7)`, `30d` → default, `90d` → `now()->subDays(90)`, or a custom `YYYY-MM-DD,YYYY-MM-DD` string. The cache key is built from the normalized range.

The MRR estimate uses each tenant's `subscription.plan.price_cents` (not the denormalized `organizations.plan` string). A tenant with no subscription is counted as $0.

The "least active" view uses `MAX(daily_service_entries.created_at)` per tenant as the activity signal, joined with `last_login_at` from the most recent user login (a separate query, cached). Suspended tenants are excluded.

The chart data shape matches the existing `DashboardController` and `ReportsController` shapes (arrays of labels and values) so the ApexCharts options from those pages can be reused.

### Relevant Files
- `app/Services/Admin/PlatformMetricsService.php` — new file
- `app/Http/Controllers/Admin/DashboardController.php` — new file (or extend the placeholder)
- `app/Http/Controllers/Admin/Api/DashboardController.php` — new file
- `app/Http/Controllers/Admin/TenantController.php` (from task_07) — add `invalidate()` call to the 5 mutating methods
- `routes/admin.php` — add the Inertia route
- `routes/api-admin.php` — add the JSON route
- `resources/js/Pages/Admin/Dashboard.vue` — replace the placeholder

### Dependent Files
- `app/Models/Plan.php` and `app/Models/Subscription.php` (from task_03) — for MRR
- `app/Models/Organization.php` and `app/Models/User.php` — for tenant/user activity
- `app/Models/DailyServiceEntry.php` — for per-tenant service count and last-activity timestamp
- `resources/js/Pages/Dashboard.vue` and `resources/js/Pages/Reports.vue` (existing) — ApexCharts pattern to reuse
- `app/Http/Middleware/EnsureSuperAdmin.php` (from task_01) — guarantees no-tenant mode

### Related ADRs
- [ADR-001: Pluggable Platform Console for Super-Admin](../adrs/adr-001.md) — defines F2 (platform dashboard)
- [ADR-002: No-Tenant Mode for Cross-Tenant Admin Queries](../adrs/adr-002.md) — the no-tenant-mode assumption is essential for the cross-tenant aggregation
- [ADR-004: Pluggable Billing via BillingProvider Interface](../adrs/adr-004.md) — the MRR estimate reads from the `Subscription.plan` (the source of truth)

## Deliverables

- `PlatformMetricsService` with `snapshot` and `invalidate`
- `Admin\DashboardController` (Inertia) + `Admin\Api\DashboardController` (JSON)
- 2 new routes
- Full `Admin/Dashboard.vue` with KPIs, charts, table, and "least active" panel
- `TenantController` updated to call `invalidate()` on state changes
- Unit tests for the service with 80%+ coverage **(REQUIRED)**
- Integration tests for the endpoint and the cache behavior **(REQUIRED)**

## Tests

- Unit tests (`tests/Unit/Services/Admin/PlatformMetricsServiceTest.php`):
  - [ ] `snapshot('30d')` returns a payload with the expected top-level keys (`kpis`, `mrr`, `acquisition_chart`, `per_tenant`, `least_active`)
  - [ ] `snapshot('30d')` counts `total_active_tenants` correctly (active orgs only)
  - [ ] `snapshot('30d')` counts `total_trial_tenants` correctly (trialing orgs only)
  - [ ] `snapshot('30d')` sums MRR correctly across 3 tenants on 3 different plans
  - [ ] `snapshot('30d')` excludes suspended tenants from the "least active" list
  - [ ] `invalidate()` removes the 3 cached entries (`7d`, `30d`, `90d`)
  - [ ] `snapshot('30d')` is cached for 60 seconds (assert `Cache::has` before and after the call)
- Integration tests (`tests/Feature/Admin/DashboardMetricsTest.php`):
  - [ ] `GET /api/admin/metrics?range=30d` returns 200 for super-admin, 403 for tenant user, 401 for guest
  - [ ] The response includes data from at least 2 different organizations (the cross-tenant test pattern)
  - [ ] `GET /admin` (Inertia) returns 200 with the dashboard HTML for super-admin
  - [ ] After `POST /api/admin/tenants/{org}/suspend`, the next `GET /api/admin/metrics` returns a fresh payload (cache invalidated)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- The dashboard payload includes data from at least 2 different organizations in a single response
- The cache is invalidated by every state-changing action on the tenant controller
- The dashboard renders in under 3 seconds p95 with 500 tenants and 100k transactions (per PRD target — manual benchmark, no automated perf test in MVP)
- The ApexCharts charts reuse the same options shape as the existing `Dashboard.vue` and `Reports.vue`
- Existing 97-test baseline still passes unchanged
