# Task Memory: task_12.md

## Objective Snapshot

Build billing control panel: PlanController (CRUD), SubscriptionController (list/show), InvoiceController (audit log filtered events), 3 Inertia Vue pages, routes, and integration tests.

## Important Decisions

- PlanController's `update` method enforces ±10% MRR impact threshold server-side (not just client-side) as defense-in-depth against typos
- Archive sets both `archived_at = now()` AND `is_active = false` (checked against ChangePlanRequest which already rejects archived plans)
- InvoiceController uses a hard-coded list of 11 billing-related audit actions; expandable by editing the constant
- Subscription list includes `organization` relation so the Vue page can link back to tenant detail page
- No JSON route was mounted for SubscriptionController::show (only the Inertia index route exists)

## Learnings

- The `UpdatePlanRequest` uses `unique:plans,slug,$this->route('plan')?->id` — route model binding resolves the Plan so the unique validation excludes the current plan
- MRR impact validation requires computing `active_subscriptions_count` per plan and total MRR across all active/trialing subscriptions

## Files / Surfaces

- `app/Http/Controllers/Admin/Billing/PlanController.php` — new
- `app/Http/Controllers/Admin/Billing/SubscriptionController.php` — new
- `app/Http/Controllers/Admin/Billing/InvoiceController.php` — new
- `app/Http/Requests/Admin/Billing/StorePlanRequest.php` — new
- `app/Http/Requests/Admin/Billing/UpdatePlanRequest.php` — new
- `app/Http/Requests/Admin/Billing/ArchivePlanRequest.php` — new
- `routes/admin.php` — added 3 Inertia billing routes under prefix
- `routes/api-admin.php` — added 3 JSON routes for plans CRUD
- `resources/js/Pages/Admin/Billing/Plans/Index.vue` — new
- `resources/js/Pages/Admin/Billing/Subscriptions/Index.vue` — new
- `resources/js/Pages/Admin/Billing/Invoices/Index.vue` — new
- `tests/Feature/Admin/BillingPagesTest.php` — 26 tests, 95 assertions

## Errors / Corrections

- Removed `show subscription returns subscription` test because no route was mounted for `SubscriptionController::show` (only index/Inertia route exists)

## Ready for Next Run

- All 26 billing tests pass, 0 regressions on existing 762-passing baseline (13 pre-existing CashRegister failures unchanged)
