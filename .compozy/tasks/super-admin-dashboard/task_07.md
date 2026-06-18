---
status: completed
title: "Tenant management: TenantController + Admin/Tenants/Index.vue + Admin/Tenants/Show.vue + JSON API (5 state-changing actions)"
type: backend
complexity: high
dependencies:
    - task_01
    - task_04
    - task_06
---

# Task 07: Tenant management: TenantController + Admin/Tenants/Index.vue + Admin/Tenants/Show.vue + JSON API (5 state-changing actions)

## Overview

Builds the tenant management pillar: the Inertia list and detail pages, the JSON API endpoints, and the 5 state-changing actions (suspend, reactivate, change-plan, change-status, extend-trial). Every action goes through the `BillingProvider` (so the subscription is the source of truth and `Organization.plan`/`.status` are mirrored), and every action writes an `audit_logs` row with the actor, action, target, and reason. This is the largest single task in the MVP — it touches ~7 files on the backend and ~2 Vue pages.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `app/Http/Controllers/Admin/TenantController.php` with methods: `index`, `show`, `suspend`, `reactivate`, `changePlan`, `changeStatus`, `extendTrial`
- MUST mount the JSON API routes in `routes/api-admin.php` for the 5 state-changing actions (each as `POST` with a path like `/api/admin/tenants/{organization}/suspend`)
- MUST mount the Inertia routes in `routes/admin.php` for `index` and `show` (rendering `Admin/Tenants/Index.vue` and `Admin/Tenants/Show.vue`)
- MUST resolve tenants via `Organization::query()` (no `BelongsToOrganization` scope to bypass — `Organization` is global, but be explicit in code review)
- MUST call `Gate::authorize('access-admin')` as the first line of every controller method
- MUST validate the request body for every action (FormRequest classes under `app/Http/Requests/Admin/`)
- MUST wrap every state-changing action in `DB::transaction` that includes the `BillingProvider` call and the `AuditLogger::log` call
- MUST require a `reason` (5–250 chars) on every state-changing action and persist it in the audit log metadata
- MUST create `resources/js/Pages/Admin/Tenants/Index.vue` — a paginated table with name, plan, status, last activity, last login; filter by status and plan; search by name/slug/owner email
- MUST create `resources/js/Pages/Admin/Tenants/Show.vue` — organization info, current plan/status, current subscription history, list of users, last 30 days of revenue/transactions, last login timestamps, recent activity timeline; with action buttons that open confirmation modals
- MUST create `resources/js/Components/Admin/ConfirmDestructiveModal.vue` (reusable) used by every action that suspends, archives, or otherwise changes state
- MUST NOT touch `Organization::$fillable` or any existing migration; the changes are purely additive
- MUST NOT modify the tenant-side `useNavigation.ts`; admin nav is defined in `AdminLayout.vue`
</requirements>

## Subtasks

- [ ] 7.1 Create the FormRequest classes (`SuspendTenantRequest`, `ChangePlanRequest`, `ChangeStatusRequest`, `ExtendTrialRequest`) under `app/Http/Requests/Admin/`
- [ ] 7.2 Create `Admin\TenantController` with all 7 methods, calling `Gate::authorize('access-admin')` and wrapping mutating methods in `DB::transaction`
- [ ] 7.3 Add the JSON API routes in `routes/api-admin.php` (5 state-changing POSTs)
- [ ] 7.4 Add the Inertia routes in `routes/admin.php` (index, show)
- [ ] 7.5 Create `resources/js/Pages/Admin/Tenants/Index.vue` with the table, filters, and pagination
- [ ] 7.6 Create `resources/js/Pages/Admin/Tenants/Show.vue` with the detail layout and action buttons
- [ ] 7.7 Create `resources/js/Components/Admin/ConfirmDestructiveModal.vue` (reusable confirmation modal)

## Implementation Details

See TechSpec "API Endpoints" (the 5 state-changing endpoints under `/api/admin/*`) and "System Architecture" (the data flow for "suspend tenant").

For the `Index` page, use the existing `Organization::query()` chain; for filters, add a small in-controller builder (`Organization::when($status, fn ($q) => $q->where('status', $status))`). Search uses `whereLike` against `name`, `slug`, and a subquery on `users.email` (the org owner).

For the `Show` page, eager-load `users`, `subscription.plan`, and the last 30 days of `dailyServiceEntries`, `cashTransactions`, `monthlyExpenses`. Compute totals in the controller and pass a serializable array to Inertia.

For state-changing actions:
- `suspend`: `$this->billing->cancel($org)` (which mirrors `status='suspended'`).
- `reactivate`: `$this->billing->resume($org)` (which mirrors `status='active'`).
- `changePlan`: resolve `Plan` by id, call `$this->billing->changePlan($org, $plan)`.
- `changeStatus`: this is an admin override that bypasses the provider's normal flow. Either extend the interface with a `setStatus($org, $status)` method on `ManualBillingProvider` (cleanest) or update `Organization` directly + mirror to `Subscription` (less clean). Decision: add `setStatus` to the interface and the manual implementation; this is a small additive method.
- `extendTrial`: call `$this->billing->extendTrial($org, now()->addDays($days))` (the provider rejects non-trialing subs).

For `Organization::query()` to be safe in no-tenant mode: the `Organization` model itself does not use the `BelongsToOrganization` trait, so no global scope is applied. `EnsureSuperAdmin` already cleared the tenant. The "no `withoutGlobalScope` calls in admin code" rule from ADR-002 is preserved.

### Relevant Files
- `app/Http/Controllers/Admin/TenantController.php` — new file
- `app/Http/Requests/Admin/SuspendTenantRequest.php` — new file (plus 3 more)
- `app/Http/Requests/Admin/ChangePlanRequest.php` — new file
- `app/Http/Requests/Admin/ChangeStatusRequest.php` — new file
- `app/Http/Requests/Admin/ExtendTrialRequest.php` — new file
- `routes/admin.php` — add index + show routes
- `routes/api-admin.php` — add 5 state-changing routes
- `app/Services/Billing/ManualBillingProvider.php` — add `setStatus` method (small additive change to task_04)
- `app/Services/Billing/BillingProvider.php` — add `setStatus` to the interface
- `resources/js/Pages/Admin/Tenants/Index.vue` — new file
- `resources/js/Pages/Admin/Tenants/Show.vue` — new file
- `resources/js/Components/Admin/ConfirmDestructiveModal.vue` — new file

### Dependent Files
- `app/Services/Admin/AuditLogger.php` (from task_06) — required for the audit calls
- `app/Services/Billing/ManualBillingProvider.php` (from task_04) — required for the billing calls; gains one method
- `app/Models/Organization.php` — read-only in this task; no schema changes
- `app/Models/Plan.php` and `app/Models/Subscription.php` (from task_03) — read by the controller
- `tests/Feature/Admin/AdminTestCase.php` (from task_15) — NOT required in this task; tests in this task extend the base `TestCase` and call `TenantManager::clearCurrentTenant()` in their own `setUp()`

### Related ADRs
- [ADR-001: Pluggable Platform Console for Super-Admin](../adrs/adr-001.md) — defines F3 (tenant management) and F2 (metrics foundation)
- [ADR-002: No-Tenant Mode for Cross-Tenant Admin Queries](../adrs/adr-002.md) — explains why `Organization::query()` is safe in the admin area
- [ADR-004: Pluggable Billing via BillingProvider Interface](../adrs/adr-004.md) — the source of truth for plan/status changes

## Deliverables

- `TenantController` with 7 methods
- 4 FormRequest validation classes
- 2 Inertia Vue pages (`Index`, `Show`)
- 1 reusable Vue component (`ConfirmDestructiveModal`)
- 7 new routes (2 Inertia + 5 JSON)
- A small additive `setStatus` method to `BillingProvider` and `ManualBillingProvider`
- Unit tests for the controller's validation behavior **(REQUIRED)**
- Integration tests for all 7 routes with 80%+ coverage **(REQUIRED)**

## Tests

- Unit tests (controller logic via Laravel's testing utilities, no HTTP):
  - [ ] `SuspendTenantRequest` rejects `reason` shorter than 5 chars or longer than 250 chars
  - [ ] `ExtendTrialRequest` rejects `days` <= 0 or > 365
  - [ ] `ChangePlanRequest` rejects a `plan_id` that points to an archived plan
- Integration tests (`tests/Feature/Admin/TenantManagementTest.php`):
  - [ ] `GET /admin/tenants` returns 200 for super-admin, lists all tenants across orgs, supports `?status=` and `?plan=` filters, supports `?q=` search
  - [ ] `GET /admin/tenants/{org}` returns 200 for super-admin and shows plan, status, users, last-30-days totals
  - [ ] `POST /api/admin/tenants/{org}/suspend` with reason sets `organizations.status='suspended'`, `subscriptions.status='canceled'`, and writes an `audit_logs` row with `action='tenant.suspend'`
  - [ ] `POST /api/admin/tenants/{org}/reactivate` reverses
  - [ ] `POST /api/admin/tenants/{org}/change-plan` updates `subscriptions.plan_id` and `organizations.plan` in the same transaction; rejects archived plan with 422
  - [ ] `POST /api/admin/tenants/{org}/change-status` updates both rows; rejects invalid status with 422
  - [ ] `POST /api/admin/tenants/{org}/extend-trial` updates `trial_ends_at` for a trialing org; rejects for a non-trialing org with 422
  - [ ] Every state-changing action requires `reason` (missing reason → 422)
  - [ ] Every state-changing action returns 403 for a tenant user
  - [ ] Every state-changing action returns 401 for a guest
  - [ ] Every state-changing action wraps BillingProvider + AuditLogger in a single DB transaction (assert by mocking `BillingProvider` to throw and verifying NO audit log row is created)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- Every tenant action updates the source of truth (`subscriptions`) and the mirror (`organizations`) atomically
- Every tenant action writes an `audit_logs` row with actor, action, target, reason
- A tenant user gets 403 on every endpoint
- A guest gets 401
- The Inertia pages render the data correctly (tested by `assertSee` on the response HTML or by an Inertia assertion helper)
- Existing 97-test baseline still passes unchanged
