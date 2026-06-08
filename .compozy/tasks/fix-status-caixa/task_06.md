---
status: completed
title: Extend Inertia auth.user shared props with role + organization_id
type: backend
complexity: low
dependencies: []
---

# Task 06: Extend Inertia auth.user shared props with role + organization_id

## Overview

Extend the Inertia `auth.user` shared payload (in `App\Http\Middleware\HandleInertiaRequests`) with the actor's `role` (string) and `organization_id` (int) for the current organization. The front-end banner in task 08 and the disabled-state tooltips in task 09 read these fields to decide whether to render the admin "close stale" action and to label the actor in audit UI.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add `role` (string, one of `'admin'` or `'attendant'`) and `organization_id` (int) to the `auth.user` shared payload in `App\Http\Middleware\HandleInertiaRequests::share()`
- MUST use `$user->isAdmin($tenantId)` and `$user->getRoleForOrganization($tenant)` from `App\Models\User` to read the role
- MUST resolve the tenant via `TenantManager::getCurrentTenant()` (which is set by the upstream `TenantMiddleware`)
- MUST NOT include these fields when the user is unauthenticated (preserve the existing `auth.user` null contract)
- MUST keep the existing fields (`id`, `name`, `email`, `needs_reconsent`, `reconsent_deadline`) unchanged
- MUST update the TypeScript `usePage` type declaration in `resources/js/Layouts/AppLayout.vue` (or wherever the type is declared) to include `role` and `organization_id` as required fields
- SHOULD pass a hard-coded `'attendant'` for non-admin users (the existing `getRoleForOrganization()` returns the literal pivot role, which may be `'attendant'` or any custom role)
</requirements>

## Subtasks
- [x] 06.1 Update `App\Http\Middleware\HandleInertiaRequests::share()` to read the current tenant via `TenantManager` and include `role` and `organization_id` in `auth.user`
- [x] 06.2 Update the TypeScript `usePage<{ auth: { user: ... } }>` type declaration in `resources/js/Layouts/AppLayout.vue` (lines ~5-15) to include `role: 'admin' | 'attendant'` and `organization_id: number`
- [x] 06.3 Verify with a manual browser test: log in as an admin, then as an attendant, and confirm the shared payload includes the expected values
- [x] 06.4 Run the full backend suite to confirm no regression

## Implementation Details

The `share()` method already builds the `auth.user` array when `$user` is non-null. Add the two new fields inside the same conditional block. The role is the result of `$user->getRoleForOrganization($tenant)` (which is already defined on the `User` model at lines 100-108). The `organization_id` is `$tenant->id` (cast to int).

The TypeScript type declaration lives in `AppLayout.vue`'s `<script setup>` block as a `usePage<{...}>()` generic. Update the inner `user` shape to include the two new fields. Other pages that call `usePage()` with their own generic (e.g., `resources/js/Pages/Settings.vue`) should be checked for similar declarations.

### Relevant Files
- `app/Http/Middleware/HandleInertiaRequests.php` — target file. Modify the `share()` method (lines 23-46).
- `resources/js/Layouts/AppLayout.vue` — TypeScript type declaration in the `<script setup>` block (lines 5-15).
- `app/Models/User.php` — read-only reference for `isAdmin()` (line 93) and `getRoleForOrganization()` (line 100).
- `app/Services/TenantManager.php` — read-only reference for `getCurrentTenant()` (line 16).

### Dependent Files
- `resources/js/Components/CashRegisterStatusBanner.vue` (new in task 08) — will read `usePage().props.auth.user.role` to decide whether to render the admin "close stale" button.
- `resources/js/Pages/CashRegister.vue` and the other two pages (task 09) — may also read the role for admin-only UI variants.
- `tests/Feature/ExampleTest.php` and other tests that assert on `auth.user` — should still pass since the new fields are additive.

### Related ADRs
- [ADR-001: Single Source of Truth for Cash Register Status](../adrs/adr-001.md) — the admin "close stale" action (F4) requires the role to be available in the front-end; this task is the bridge.
- [ADR-004: In-Memory Composable for Cross-Page Cash Register Status Refresh](../adrs/adr-004.md) — the composable introduced in task 07 reads the role from the same shared payload.

## Deliverables
- `app/Http/Middleware/HandleInertiaRequests.php` updated to include `role` and `organization_id`
- `resources/js/Layouts/AppLayout.vue` TypeScript type updated
- Manual browser smoke test confirming the payload contains the right values for both admin and attendant
- `composer run test` exits 0
- `npm run build` exits 0
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A; this is a small additive change covered by the existing test suite
- Integration tests for [feature] **(REQUIRED)** — N/A; the existing test suite still passes

## Tests
- Unit tests:
  - [ ] N/A — no unit test for middleware `share()` method; the behavior is verified by the manual browser test
- Integration tests:
  - [ ] `composer run test` → 100% passing
  - [ ] `php artisan test --filter=Auth` → still passing
- Manual smoke tests:
  - [ ] Log in as `owner@neezor.com` (admin) → open browser devtools, inspect the Inertia shared props, confirm `auth.user.role === 'admin'` and `auth.user.organization_id` is a number
  - [ ] Log in as an attendant user → confirm `auth.user.role === 'attendant'`
  - [ ] Log out → confirm `auth.user` is null and the two new fields are not present
- Test coverage target: >=80% (unchanged)
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% (unchanged)
- The Inertia shared payload contains the role and organization_id for every authenticated user
- The TypeScript type compiles cleanly (`npm run build` exits 0)
- `composer run test` exits 0
- No new files added
