---
provider: manual
pr:
round: 1
round_created_at: 2026-06-09T13:11:47Z
status: resolved
file: app/Http/Controllers/Admin/TenantController.php
line: 103
severity: high
author: claude-code
provider_ref:
---

# Issue 002: Domain exceptions from BillingProvider not caught, propagate as 500

## Review Comment

The TechSpec ($_techspec.md:97) and ADR-004 specify: "adapters throw domain exceptions that map to HTTP 422 in the controllers." Three domain exceptions (`PlanArchivedException`, `NoActiveSubscriptionException`, `OrganizationSuspendedException`) are defined for this purpose.

However, only `extendTrial()` in `TenantController` (line 252) catches the domain exception. The other four state-changing actions (`suspend`, `reactivate`, `changePlan`, `changeStatus`) let these exceptions bubble up uncaught. A `PlanArchivedException` thrown by `ManualBillingProvider::changePlan()` will propagate as a 500 Internal Server Error instead of the documented 422.

Affected endpoints:
- `POST /api/admin/tenants/{org}/suspend` (calls `cancel()` → may throw `NoActiveSubscriptionException`)
- `POST /api/admin/tenants/{org}/reactivate` (calls `resume()` → may throw `NoActiveSubscriptionException`)
- `POST /api/admin/tenants/{org}/change-plan` (calls `changePlan()` → may throw `PlanArchivedException`, `NoActiveSubscriptionException`)
- `POST /api/admin/tenants/{org}/change-status` (calls `setStatus()` → may throw `NoActiveSubscriptionException`)
- `POST /api/admin/tenants/{org}/extend-trial` (already handles `RuntimeException` but could also receive `NoActiveSubscriptionException`)

**Fix:** Either catch the specific domain exceptions in each controller method and return `response()->json(['message' => $e->getMessage()], 422)`, or register an exception handler in `bootstrap/app.php` that maps all `App\Exceptions\Billing\*` exceptions to 422 responses.

## Triage

- Decision: `valid`
- Root cause: `suspend()`, `reactivate()`, `changePlan()`, `changeStatus()` and `extendTrial()` in TenantController don't catch `NoActiveSubscriptionException` or `PlanArchivedException` from the billing provider. Only `extendTrial()` catches `RuntimeException` locally (line 252), but `NoActiveSubscriptionException` extends `Exception`, not `RuntimeException`, so it escapes.
- Fix approach: Register centralized exception renderers in `bootstrap/app.php` for all three billing exceptions (`NoActiveSubscriptionException`, `PlanArchivedException`, `OrganizationSuspendedException`) to return `{"message": $e->getMessage()}` with HTTP 422. This avoids repetitive try-catch blocks in each controller method. Mark them as `dontReport` since these are expected domain errors. Why bootstrap/app.php instead of controller changes: (1) single point of handling for all billing exceptions across all controllers, (2) no risk of forgetting a catch in a new method, (3) the issue explicitly suggests this approach as an alternative. The controller (`app/Http/Controllers/Admin/TenantController.php`) is still listed as the code file in scope because the exceptions originate from calls made there.
