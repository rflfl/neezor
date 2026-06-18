---
status: completed
title: Inertia shared props + AdminLayout.vue + minimal placeholder Admin/Dashboard.vue + top-bar link from AppLayout.vue
type: frontend
complexity: medium
dependencies:
  - task_01
---

# Task 02: Inertia shared props + AdminLayout.vue + minimal placeholder Admin/Dashboard.vue + top-bar link from AppLayout.vue

## Overview

Builds the visual scaffolding for the admin area: extends the Inertia shared props with `auth.user.is_super_admin` (and a placeholder `impersonation` prop), creates a new `AdminLayout.vue` distinct from the tenant `AppLayout.vue`, and renders a minimal placeholder `Admin/Dashboard.vue` that just says "Admin Console — welcome". Also adds a top-bar link to `/admin` in `AppLayout.vue` that is only visible to super-admins. After this task, the founder can navigate to `/admin` and see the placeholder; later tasks fill in the real dashboard.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST extend `HandleInertiaRequests::share()` to include `is_super_admin: bool` on `auth.user`
- MUST add a top-level `impersonation` shared prop (placeholder: always `null` for now; impersonation is filled in by task_10)
- MUST create `resources/js/Layouts/AdminLayout.vue` modeled on `AppLayout.vue` with a distinct wordmark ("Admin Console") and an admin-specific nav placeholder
- MUST create `resources/js/Pages/Admin/Dashboard.vue` as a minimal placeholder page rendered inside `AdminLayout`
- MUST register the `Admin/Dashboard.vue` route in `routes/admin.php` returning `Inertia::render('Admin/Dashboard')`
- MUST update the `usePage<...>` type in `AppLayout.vue` (and any shared types) to include `is_super_admin` and `impersonation`
- MUST add a top-bar link to `/admin` in `AppLayout.vue` that is only rendered when `page.props.auth.user?.is_super_admin` is true
- MUST NOT introduce a second UI library or framework; reuse the existing shadcn/ui + Tailwind + Phosphor Icons
- MUST NOT modify the tenant-side navigation groups in `useNavigation.ts`; `AdminLayout.vue` defines its own admin nav in-script
</requirements>

## Subtasks

- [x] 2.1 Update `HandleInertiaRequests::share()` to add `is_super_admin` to `auth.user` and a top-level `impersonation: null`
- [x] 2.2 Update the `usePage<...>` type in `resources/js/Layouts/AppLayout.vue` (and any shared types file) to include the new fields
- [x] 2.3 Create `resources/js/Layouts/AdminLayout.vue` with the admin wordmark, admin nav placeholder, and a slot for the persistent impersonation banner
- [x] 2.4 Create `resources/js/Pages/Admin/Dashboard.vue` as a minimal placeholder rendered inside `AdminLayout`
- [x] 2.5 Add the `GET /admin` route in `routes/admin.php` returning `Inertia::render('Admin/Dashboard')`
- [x] 2.6 Add the top-bar link to `/admin` in `AppLayout.vue` gated on `is_super_admin`

## Implementation Details

See TechSpec "System Architecture" (AdminLayout.vue role) and "Impact Analysis" (HandleInertiaRequests, AppLayout.vue).

The `AdminLayout.vue` should NOT import `useNavigation.ts` (which is tenant-only). Define a small static admin nav constant in `<script setup>` with the future sections (Dashboard, Tenants, Users, Billing, Audit Log) but only Dashboard is wired in this task.

### Relevant Files
- `app/Http/Middleware/HandleInertiaRequests.php` — extend `share()` method
- `resources/js/Layouts/AppLayout.vue` — update `usePage<...>` type, add top-bar link
- `resources/js/Layouts/AdminLayout.vue` — new file
- `resources/js/Pages/Admin/Dashboard.vue` — new file
- `routes/admin.php` — add `GET /admin` route

### Dependent Files
- `app/Http/Middleware/EnsureSuperAdmin.php` (from task_01) — guarantees the route only fires for super-admins; Vue side trusts the middleware
- `resources/js/composables/useNavigation.ts` — must not be modified (intentional non-coupling)

### Related ADRs
- [ADR-001: Pluggable Platform Console for Super-Admin](../adrs/adr-001.md) — defines the `AdminLayout.vue` and the path-prefix routing decision
- [ADR-002: No-Tenant Mode for Cross-Tenant Admin Queries](../adrs/adr-002.md) — relevant because the placeholder page runs in no-tenant mode (no cross-tenant data is loaded yet)

## Deliverables

- Updated `HandleInertiaRequests` with the two new shared props
- Updated `AppLayout.vue` with the typed `is_super_admin` field and the conditional top-bar link
- New `AdminLayout.vue` with the admin wordmark and placeholder nav
- New `Admin/Dashboard.vue` placeholder page
- `routes/admin.php` updated with the `GET /admin` route
- Integration tests for the navigation visibility **(REQUIRED)**

## Tests

- Unit tests:
  - [ ] (No new PHP unit tests — this task is mostly Vue/Inertia wiring)
- Integration tests:
  - [x] `GET /admin` as super-admin returns 200 with the dashboard HTML
  - [x] `GET /admin` as tenant user returns 403
  - [x] `Inertia::share()` payload contains `auth.user.is_super_admin` for a super-admin (assert via `actingAs($superAdmin)->get('/dashboard')` and reading the shared props in a test)
  - [x] `Inertia::share()` payload contains `impersonation: null` for a non-impersonating request
  - [x] `Inertia::share()` payload's `auth.user.is_super_admin` is `false` for a regular tenant user
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- A super-admin sees the "Admin Console" link in the top bar of `AppLayout.vue` and can navigate to `/admin`
- A tenant user does NOT see the top-bar link (verified by reading the page HTML in a test)
- The placeholder `Admin/Dashboard.vue` renders inside `AdminLayout.vue` (not the tenant `AppLayout`)
- The `usePage<...>` type compiles without TypeScript errors (verified by `npm run check:imports` or equivalent)
- Existing 97-test baseline still passes unchanged
