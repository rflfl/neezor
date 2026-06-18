---
provider: manual
pr:
round: 2
round_created_at: 2026-06-09T15:30:00Z
status: open
file: app/Services/Admin/PlatformMetricsService.php
line: 91
severity: low
author: claude-code
provider_ref:
---

# Issue 006: `trial_to_paid_conversion_rate` metric is a status ratio, not a conversion rate

## Review Comment

`PlatformMetricsService::computeKpis()` at line 91 returns a field named `trial_to_paid_conversion_rate` computed as:

```php
$totalNonSuspended = Organization::whereIn('status', ['active', 'trial'])->count();
$conversionRate = $totalNonSuspended > 0
    ? round(($totalActive / $totalNonSuspended) * 100, 1)
    : 0.0;
```

This formula computes: **`active / (active + trial)`** — a snapshot of the current status distribution across all non-suspended tenants. This is a **status ratio** (what fraction of active non-suspended orgs are in paid status right now), not a **conversion rate** (what fraction of trials that ended actually converted to paid over a time period).

A true conversion rate requires tracking organizations that transitioned from `trial` to `active` within a time window, divided by all organizations that ended their trial in that same window. The current implementation does not measure this.

**Impact:** Low severity, but the misnamed metric can mislead super-admins viewing the dashboard KPIs. They may interpret "75% trial-to-paid conversion" as a healthy funnel when it actually means "75% of current non-suspended orgs happen to be on paid plans."

## Triage

- Decision: `VALID`
- Root cause: The metric was implemented as a point-in-time ratio because computing true cohort conversion requires tracking status transitions over time (a more complex query).
- Fix approach (two options):
  1. Rename to `active_ratio` or `paid_tenant_ratio` so the name accurately describes what is computed.
  2. Implement true cohort conversion tracking using `audit_logs` entries with `tenant.change_status` or `tenant.reactivate` actions within the date range.
- Files affected:
  - `app/Services/Admin/PlatformMetricsService.php:91`
  - Frontend dashboard KPI label if the metric name is displayed
