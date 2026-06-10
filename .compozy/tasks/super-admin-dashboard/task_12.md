---
status: completed
title: "Billing pages: PlanController + SubscriptionController + InvoiceController + 3 Admin/Billing/* Inertia pages"
type: backend
complexity: high
dependencies:
  - task_04
  - task_07
---

# Task 12: Billing pages: PlanController + SubscriptionController + InvoiceController + 3 Admin/Billing/* Inertia pages

## Overview

Builds the billing control panel UI: three controller groups (`PlanController` for plan CRUD, `SubscriptionController` for subscription list, `InvoiceController` for the billing events log) and three Inertia pages under `resources/js/Pages/Admin/Billing/`. The plans page is the place the founder edits prices; the subscriptions page is a flat list across all tenants; the invoices page is a read-only chronological log of billing events (sourced from `audit_logs` filtered by `action LIKE 'subscription.%'` or `tenant.%`).

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `app/Http/Controllers/Admin/Billing/PlanController.php` with `index`, `store`, `update`, `archive`
- MUST create `app/Http/Controllers/Admin/Billing/SubscriptionController.php` with `index`, `show`
- MUST create `app/Http/Controllers/Admin/Billing/InvoiceController.php` with `index` (read-only events log sourced from `audit_logs`)
- MUST mount JSON API routes in `routes/api-admin.php` for `plans` store/update/archive
- MUST mount Inertia routes in `routes/admin.php` for the 3 index pages
- MUST call `Gate::authorize('access-admin')` in every controller method
- MUST wrap mutating actions in `DB::transaction` with `AuditLogger::log`
- MUST show the MRR impact in a confirmation modal before any plan price update (compute the impact inline: `delta = (new_price - old_price) * active_subscriptions_count`)
- MUST create `resources/js/Pages/Admin/Billing/Plans/Index.vue` — list of plans, add-plan form, edit-price modal with MRR-impact preview, archive button (with confirmation)
- MUST create `resources/js/Pages/Admin/Billing/Subscriptions/Index.vue` — flat table of all subscriptions with current plan, status, trial end, last change timestamp; row links to the tenant detail page
- MUST create `resources/js/Pages/Admin/Billing/Invoices/Index.vue` — chronological log of billing-related audit events (subscription change, plan change, trial extended, manual credit, cancellation), filtered by `action` prefix
- MUST NOT add bulk operations (one-by-one actions only, per PRD non-goals)
- MUST NOT introduce tenant-side notifications (out of scope, per PRD non-goals)
</requirements>

## Subtasks

- [x] 12.1 Create `Admin\Billing\PlanController` (index, store, update, archive) with audit + transaction behaviors
- [x] 12.2 Create `Admin\Billing\SubscriptionController` (index, show)
- [x] 12.3 Create `Admin\Billing\InvoiceController` (index — read-only audit log)
- [x] 12.4 Mount the JSON API routes in `routes/api-admin.php` (store, update, archive for plans)
- [x] 12.5 Mount the Inertia routes in `routes/admin.php` (3 index pages)
- [x] 12.6 Create `resources/js/Pages/Admin/Billing/Plans/Index.vue`
- [x] 12.7 Create `resources/js/Pages/Admin/Billing/Subscriptions/Index.vue`
- [x] 12.8 Create `resources/js/Pages/Admin/Billing/Invoices/Index.vue`

## Implementation Details

See TechSpec "API Endpoints" (the plan/subscription/invoice routes) and "Impact Analysis" (the new admin controller files).

The MRR-impact preview on plan price changes is computed as `(new_price_cents - old_price_cents) * active_subscriptions_count` (in cents, displayed in BRL). The form does NOT submit if the impact is more than ±10% of current total MRR (defense in depth — a typo is harder to slip through). This threshold is hard-coded in the controller and a TODO comment explains how to make it configurable.

The archive action sets `archived_at = now()` and `is_active = false`. Archived plans are excluded from `Plan::active()` queries. The `changePlan` action in `TenantController` (from task_07) already rejects archived plans, so an archived plan cannot be assigned to a tenant.

The `InvoiceController::index` queries `AuditLog::query()->whereIn('action', ['subscription.change_plan', 'subscription.cancel', 'subscription.resume', 'subscription.extend_trial', 'subscription.manual_event', 'plan.update_price', 'plan.archive', 'plan.create', 'tenant.suspend', 'tenant.reactivate', 'tenant.change_status'])->orderByDesc('created_at')->paginate(50)`. The list of actions can be expanded; the contract is "any audit log action that is billing-related".

### Relevant Files
- `app/Http/Controllers/Admin/Billing/PlanController.php` — new file
- `app/Http/Controllers/Admin/Billing/SubscriptionController.php` — new file
- `app/Http/Controllers/Admin/Billing/InvoiceController.php` — new file
- `routes/admin.php` — add 3 Inertia routes
- `routes/api-admin.php` — add 3 JSON routes
- `resources/js/Pages/Admin/Billing/Plans/Index.vue` — new file
- `resources/js/Pages/Admin/Billing/Subscriptions/Index.vue` — new file
- `resources/js/Pages/Admin/Billing/Invoices/Index.vue` — new file

### Dependent Files
- `app/Services/Billing/ManualBillingProvider.php` (from task_04) — the price changes do NOT go through the provider (manual price edits are not subscription lifecycle changes); the controller updates the `Plan` row directly
- `app/Services/Admin/AuditLogger.php` (from task_06) — required for the audit calls
- `app/Models/Plan.php`, `app/Models/Subscription.php`, `app/Models/AuditLog.php` (from task_03, task_06) — read by the controllers
- `app/Http/Controllers/Admin/ConfirmDestructiveModal.vue` (from task_07) — reused for the archive-plan confirmation

### Related ADRs
- [ADR-001: Pluggable Platform Console for Super-Admin](../adrs/adr-001.md) — defines F6 (billing control panel) and F8 (plan catalog)
- [ADR-004: Pluggable Billing via BillingProvider Interface](../adrs/adr-004.md) — establishes that plan price edits do NOT go through the provider (those are catalog management, not subscription lifecycle)

## Deliverables

- 3 controller classes (Plan, Subscription, Invoice)
- 3 Inertia Vue pages
- 6 new routes (3 Inertia + 3 JSON)
- Unit tests for the controllers **(REQUIRED)**
- Integration tests with 80%+ coverage **(REQUIRED)**

## Tests

- Unit tests:
  - [x] (No new pure-PHP unit tests — controllers are integration-heavy)
- Integration tests (`tests/Feature/Admin/BillingPagesTest.php`):
  - [x] `GET /admin/billing/plans` returns 200 for super-admin; lists the 3 seeded plans
  - [x] `POST /api/admin/billing/plans` creates a new plan with the given slug/name/price/description; writes an audit log row
  - [x] `PUT /api/admin/billing/plans/{plan}` updates the price; computes the MRR-impact preview; rejects changes whose impact is >±10% of current total MRR with 422
  - [x] `POST /api/admin/billing/plans/{plan}/archive` sets `archived_at` and `is_active=false`; rejects an already-archived plan with 422
  - [x] `GET /admin/billing/subscriptions` returns 200; lists every subscription across all orgs
  - [x] `GET /admin/billing/invoices` returns 200; lists only audit log rows with billing-related actions
  - [x] Every endpoint returns 403 for a tenant user
  - [x] Every endpoint returns 401 for a guest
- Test coverage target: >=80%
- [x] All tests pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- The plans page shows the 3 seeded plans and supports add/edit/archive
- The price-edit modal shows the MRR impact preview
- The MRR-impact threshold (±10%) is enforced server-side (not just client-side)
- Archived plans cannot be assigned to tenants (verified by re-running the task_07 change-plan test against an archived plan)
- The subscriptions list is a flat cross-tenant view
- The invoices list filters audit log rows to billing-related actions
- A tenant user gets 403 on every endpoint
- Existing 97-test baseline still passes unchanged
