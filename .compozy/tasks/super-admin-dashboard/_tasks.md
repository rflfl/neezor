# Super-Admin Dashboard — Task List

## Tasks

| # | Title | Status | Complexity | Dependencies |
|---|-------|--------|------------|--------------|
| 01 | Add `is_super_admin` to users + `EnsureSuperAdmin` middleware + `access-admin` Gate + `routes/admin.php` + `routes/api-admin.php` | completed | medium | — |
| 02 | Inertia shared props + `AdminLayout.vue` + minimal placeholder `Admin/Dashboard.vue` + top-bar link from `AppLayout.vue` | completed | medium | task_01 |
| 03 | `plans` + `subscriptions` migrations + `Plan` + `Subscription` models + factories + `PlanSeeder` (3 launch plans) | completed | medium | — |
| 04 | `BillingProvider` interface + `ManualBillingProvider` + `AsaasBillingProvider` + `StripeBillingProvider` stubs + `BillingServiceProvider` + `config/billing.php` | completed | high | task_03 |
| 05 | Refactor `CreateNewUser` to call `BillingProvider::startTrial` instead of writing `organizations.plan` directly | completed | low | task_04 |
| 06 | `audit_logs` migration + `AuditLog` model + `AuditLogger` service | completed | low | — |
| 07 | Tenant management: `TenantController` + `Admin/Tenants/Index.vue` + `Admin/Tenants/Show.vue` + JSON API (5 state-changing actions) | completed | high | task_01, task_04, task_06 |
| 08 | User directory: `UserController` + `Admin/Users/Index.vue` + `Admin/Users/Show.vue` + JSON API (force password reset) | completed | medium | task_01, task_06 |
| 09 | `impersonation_tokens` migration + `ImpersonationToken` model + `ImpersonationController` (start/consume/exit) + signed consume route | completed | high | task_01, task_06 |
| 10 | Impersonation UX: `ImpersonationMagicLink` Mailable + email view + `ImpersonationModal.vue` + `ImpersonationBanner.vue` + wire `impersonation` shared prop | completed | high | task_09 |
| 11 | `PlatformMetricsService` + cached `GET /api/admin/metrics` + full `Admin/Dashboard.vue` (KPIs + charts + per-tenant table + "least active" view) | completed | high | task_07 |
| 12 | Billing pages: `PlanController` + `SubscriptionController` + `InvoiceController` + 3 `Admin/Billing/*` Inertia pages | completed | high | task_04, task_07 |
| 13 | Audit log page: `AuditLogController` (index + filters + CSV export) + `Admin/AuditLog/Index.vue` + self-audit on read | completed | medium | task_06 |
| 14 | `make:super-admin` artisan command + top-bar "Admin Console" link in `AppLayout.vue` for super-admins | completed | low | task_01 |
| 15 | Final hardening: `AdminTestCase` base class + `/admin/help` static page + dashboard empty-state checklist + "least active" view | completed | medium | task_07, task_11, task_12, task_13 |
| 16 | Verification pass: full `php artisan test` + `npm run check:imports` + `vendor/bin/pint` + manual smoke of every user journey | pending | low | task_15 |
