---
status: completed
title: "Final hardening: AdminTestCase base class + /admin/help static page + dashboard empty-state checklist + least active view"
type: backend
complexity: medium
dependencies:
    - task_07
    - task_11
    - task_12
    - task_13
---

# Task 15: Final hardening: AdminTestCase base class + /admin/help static page + dashboard empty-state checklist + least active view

## Overview

The polish + safety net task: an `AdminTestCase` base class that future admin tests can extend (which calls `TenantManager::clearCurrentTenant()` and creates a super-admin in `setUp()`), a static `/admin/help` page with 3-4 sentences per area, an empty-state checklist on the dashboard that shows when no real data exists, and a small in-page "least active tenants" panel (if not already added in task_11). The empty-state checklist links to the real actions so the founder always has a next step.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `tests/Feature/Admin/AdminTestCase.php` extending `tests/TestCase.php`, with a `setUp()` that calls `TenantManager::clearCurrentTenant()` and creates a super-admin via `User::factory()->superAdmin()->create()`
- MUST create `app/Http/Controllers/Admin/HelpController.php` with a single `index` method that returns `Inertia::render('Admin/Help')`
- MUST create `resources/js/Pages/Admin/Help.vue` with the 3-4 sentence help text per area (Dashboard, Tenants, Users, Billing, Audit Log, Impersonation, Help)
- MUST update `Admin/Dashboard.vue` to render an empty-state checklist when no tenants exist: "Add your first plan" (link to `/admin/billing/plans`), "Promote another operator" (link to the help page), "Review the audit log" (link to `/admin/audit-log`); each item is a link, not a button
- MUST mount the `/admin/help` route in `routes/admin.php`
- MUST refactor at least the 3 most important existing admin tests (the access control test from task_01, the metrics test from task_11, the audit-log test from task_13) to extend `AdminTestCase` instead of duplicating the `setUp()` boilerplate
- MUST NOT introduce new dependencies or new abstractions beyond `AdminTestCase` itself
- MUST NOT change any existing test's assertions — only the `extends` and the `setUp()` boilerplate
</requirements>

## Subtasks

- [ ] 15.1 Create `tests/Feature/Admin/AdminTestCase.php`
- [ ] 15.2 Create `Admin\HelpController` and mount the `/admin/help` route
- [ ] 15.3 Create `resources/js/Pages/Admin/Help.vue`
- [ ] 15.4 Update `Admin/Dashboard.vue` with the empty-state checklist
- [ ] 15.5 Refactor 3 existing admin tests to extend `AdminTestCase`
- [ ] 15.6 Verify the "least active" panel is present in `Admin/Dashboard.vue` (from task_11); add it if missing

## Implementation Details

See TechSpec "User Experience" (the empty-state checklist, the in-app help page) and "Testing Approach" (the `AdminTestCase` base class).

The `AdminTestCase` is intentionally small:

```php
abstract class AdminTestCase extends TestCase
{
    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        TenantManager::clearCurrentTenant();
        $this->superAdmin = User::factory()->create(['is_super_admin' => true]);
    }
}
```

The empty-state checklist is rendered conditionally on `$payload['kpis']['total_tenants'] === 0` (or similar) — the check uses a count from the platform metrics, not a separate query. If the count is non-zero, the checklist does not render and the normal dashboard does.

The "least active" panel is a 5-row table on the dashboard, sourced from `PlatformMetricsService::snapshot()`'s `least_active` key. If task_11 added it, this task only verifies and tests it; if not, this task adds the small panel.

### Relevant Files
- `tests/Feature/Admin/AdminTestCase.php` — new file
- `app/Http/Controllers/Admin/HelpController.php` — new file
- `routes/admin.php` — add the `/admin/help` route
- `resources/js/Pages/Admin/Help.vue` — new file
- `resources/js/Pages/Admin/Dashboard.vue` — add empty-state checklist; verify "least active" panel
- 3 existing test files — refactor to extend `AdminTestCase`

### Dependent Files
- `app/Services/Admin/PlatformMetricsService.php` (from task_11) — the `least_active` key
- `app/Http/Middleware/EnsureSuperAdmin.php` (from task_01) — the help route is admin-only
- `tests/TestCase.php` (existing) — the base class extended by `AdminTestCase`
- `tests/Feature/Admin/AccessControlTest.php` (from task_01) and 2 others — refactored

### Related ADRs
- [ADR-001: Pluggable Platform Console for Super-Admin](../adrs/001.md) — defines the empty-state and help-page UX in F1 and "Onboarding and discoverability"

## Deliverables

- `AdminTestCase` base class
- `HelpController` + `Admin/Help.vue` + the help route
- Empty-state checklist in `Admin/Dashboard.vue`
- 3 refactored test files using `AdminTestCase`
- Unit/integration tests for the help page and the empty-state behavior **(REQUIRED)**

## Tests

- Unit tests:
  - [ ] (No new pure-PHP unit tests — this task is integration + UX)
- Integration tests:
  - [ ] `GET /admin/help` returns 200 for super-admin; 403 for tenant user
  - [ ] The help page HTML contains the section titles (Dashboard, Tenants, Users, Billing, Audit Log, Impersonation)
  - [ ] `GET /admin` (dashboard) when no tenants exist renders the empty-state checklist HTML
  - [ ] `GET /admin` (dashboard) when tenants exist does NOT render the empty-state checklist
  - [ ] `GET /admin` (dashboard) when tenants exist renders the "least active" panel with up to 5 rows
  - [ ] `AdminTestCase` itself: a trivial test that extends it and asserts `$this->superAdmin->isSuperAdmin() === true` and `TenantManager::getCurrentTenant() === null`
  - [ ] The 3 refactored tests still pass with identical assertions
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- `AdminTestCase` is the base for new admin tests
- The help page is reachable and contains all required sections
- The empty-state checklist appears on a fresh DB and disappears when tenants exist
- The "least active" panel is present in the dashboard
- No existing test's assertions changed; only the `extends` and `setUp()` boilerplate were refactored
- Existing 97-test baseline + the new admin tests from tasks 1–14 all pass
