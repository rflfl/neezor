---
status: completed
title: Add is_super_admin to users + EnsureSuperAdmin middleware + access-admin Gate + routes/admin.php + routes/api-admin.php
type: backend
complexity: medium
dependencies: []
---

# Task 01: Add is_super_admin to users + EnsureSuperAdmin middleware + access-admin Gate + routes/admin.php + routes/api-admin.php

## Overview

Lays the auth foundation for the super-admin area: a boolean column on `users`, a model method, a middleware that clears the tenant context, the `access-admin` Gate, and the empty `routes/admin.php` + `routes/api-admin.php` files mounted under `/admin` and `/api/admin`. After this task, super-admin promotion is possible (via Tinker or factory) and the `/admin` route group exists with a placeholder 200 response, while tenant users get 403.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add a boolean `is_super_admin` column on the `users` table with `default(false)` and an index
- MUST add `is_super_admin` to `User::$fillable` and `User::$casts` (as `boolean`)
- MUST add an `isSuperAdmin(): bool` method to the `User` model (no organization-scoped argument; reads the column directly)
- MUST add a `superAdmin()` state method to `UserFactory` (default state stays `false`)
- MUST create `app/Http/Middleware/EnsureSuperAdmin.php` that aborts 403 for non-super-admin users and calls `TenantManager::clearCurrentTenant()` for super-admins
- MUST register a `super-admin` middleware alias in `bootstrap/app.php` inside `withMiddleware()`
- MUST define a `Gate::define('access-admin', ...)` in `AppServiceProvider::boot()` that returns true only for super-admins
- MUST create empty `routes/admin.php` and `routes/api-admin.php` files (initially with a single placeholder route that returns 200)
- MUST mount both route files in `bootstrap/app.php` via `withRouting(then: ...)` with the `web` middleware, the `auth` + `super-admin` middleware groups, no `TenantMiddleware`
- MUST add a `is_super_admin` index migration as a separate migration file with the standard timestamp format
- MUST update the existing test suite so the default `TestCase::setUp()` does not break (no new tenant-leak test is required here, but tests must still pass)
</requirements>

## Subtasks

- [x] 1.1 Create the `add_is_super_admin_to_users_table` migration with the column, default, and index
- [x] 1.2 Update `User` model: fillable, cast, `isSuperAdmin()` method
- [x] 1.3 Update `UserFactory`: add `is_super_admin` to definition (default `false`) and add `superAdmin()` state
- [x] 1.4 Create `EnsureSuperAdmin` middleware (reject 403, clear tenant)
- [x] 1.5 Add `super-admin` alias in `bootstrap/app.php` `withMiddleware()` closure
- [x] 1.6 Add `Gate::define('access-admin', ...)` in `AppServiceProvider::boot()`
- [x] 1.7 Create `routes/admin.php` and `routes/api-admin.php` with placeholder routes under `/admin` and `/api/admin`
- [x] 1.8 Mount both route files in `bootstrap/app.php` `withRouting(then: ...)` callback with correct middleware groups

## Implementation Details

See TechSpec "Impact Analysis" (User model, factory, EnsureSuperAdmin, AppServiceProvider, bootstrap/app.php) and TechSpec "API Endpoints" / "System Architecture" (route layout, middleware chain).

The middleware ordering must be: `auth` → `super-admin` (which clears the tenant) → controller. The route group must **not** include `TenantMiddleware`.

### Relevant Files
- `database/migrations/` — directory for the new migration (timestamp `2026_06_08_130000_*`)
- `app/Models/User.php` — add fillable, cast, `isSuperAdmin()` method
- `database/factories/UserFactory.php` — add `is_super_admin` to definition + `superAdmin()` state
- `app/Http/Middleware/EnsureSuperAdmin.php` — new file
- `app/Providers/AppServiceProvider.php` — add `Gate::define('access-admin', ...)` in `boot()`
- `bootstrap/app.php` — add `super-admin` alias and `withRouting(then: ...)` mount
- `routes/admin.php` — new file (Inertia routes)
- `routes/api-admin.php` — new file (JSON routes)

### Dependent Files
- `tests/TestCase.php` — may need to be aware that the new `is_super_admin` column is added in `setUp()` if any base test uses User factory
- `database/seeders/ProductionSeeder.php` — confirm it does NOT seed a super-admin (per ADR-001)

### Related ADRs
- [ADR-001: Pluggable Platform Console for Super-Admin](../adrs/adr-001.md) — establishes the `is_super_admin` flag and `/admin/*` route surface
- [ADR-002: No-Tenant Mode for Cross-Tenant Admin Queries](../adrs/adr-002.md) — the `TenantManager::clearCurrentTenant()` call in `EnsureSuperAdmin` is the central decision this task implements

## Deliverables

- New migration file `add_is_super_admin_to_users_table.php`
- `User` model updated with `isSuperAdmin()` method, fillable, cast
- `UserFactory` updated with `is_super_admin` and `superAdmin()` state
- `EnsureSuperAdmin` middleware file
- `bootstrap/app.php` updated with alias and route mount
- `AppServiceProvider` updated with `Gate::define`
- Two empty route files with a placeholder 200 response each
- Unit tests with 80%+ coverage **(REQUIRED)**
- Integration tests for the 403 / 200 / tenant-clear behaviors **(REQUIRED)**

## Tests

- Unit tests:
  - [ ] `User::isSuperAdmin()` returns `true` when `is_super_admin` is `true` and `false` otherwise
  - [ ] `UserFactory::superAdmin()` state sets `is_super_admin` to `true`
- Integration tests:
  - [ ] `GET /admin` (placeholder route) returns 200 for a super-admin
  - [ ] `GET /admin` returns 403 for a tenant user
  - [ ] `GET /admin` returns 401 (or redirect to login) for an unauthenticated request
  - [ ] `GET /api/admin/...` (placeholder) returns 200 for super-admin, 403 for tenant user, 401 for guest
  - [ ] After `GET /admin` as super-admin, `TenantManager::getCurrentTenant()` is `null` (asserted in a follow-up test request)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- A super-admin user (promoted via `User::factory()->superAdmin()->create()`) gets 200 on `/admin`
- A tenant user gets 403 on every `/admin/*` and `/api/admin/*` route
- The existing 97-test baseline still passes unchanged
- `TenantManager::getCurrentTenant()` is `null` at the start of any admin controller
