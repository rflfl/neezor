---
status: completed
title: "User directory: UserController + Admin/Users/Index.vue + Admin/Users/Show.vue + JSON API (force password reset)"
type: backend
complexity: medium
dependencies:
    - task_01
    - task_06
---

# Task 08: User directory: UserController + Admin/Users/Index.vue + Admin/Users/Show.vue + JSON API (force password reset)

## Overview

Builds the cross-tenant user directory: an Inertia list and detail page that shows every user across every organization, plus a single state-changing action — force password reset — that sends a reset email via Fortify. The list is searchable by name/email; the detail page shows every organization the user belongs to, their per-tenant role, last login, and recent activity. This is a smaller sibling of the tenant management task; no billing integration is needed.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `app/Http/Controllers/Admin/UserController.php` with methods: `index`, `show`, `forcePasswordReset`
- MUST mount the JSON API route in `routes/api-admin.php` for the force-password-reset action
- MUST mount the Inertia routes in `routes/admin.php` for `index` and `show`
- MUST call `Gate::authorize('access-admin')` as the first line of every controller method
- MUST NOT allow a super-admin to reset another super-admin's password (defense in depth — return 403 with a clear message)
- MUST use Laravel's password reset broker (`Password::broker()`) to send the reset email; MUST NOT generate a new password directly
- MUST wrap the force-password-reset action in `DB::transaction` with the `AuditLogger::log` call
- MUST record the audit log with `action = 'user.force_password_reset'`, `target_type = User::class`, `target_id = $user->id`, metadata `{reason}`
- MUST create `resources/js/Pages/Admin/Users/Index.vue` — a paginated table with name, email, organizations (one row per user, multi-org badge), last login, last activity
- MUST create `resources/js/Pages/Admin/Users/Show.vue` — user info, all orgs with per-tenant role, last login, recent activity, action buttons (impersonate button is wired by task_10; force-password-reset is wired here)
- MUST NOT expose a way to edit user fields from this UI (no edit form); only view + the 2 actions
</requirements>

## Subtasks

- [ ] 8.1 Create `app/Http/Controllers/Admin/UserController.php` with `index`, `show`, `forcePasswordReset`
- [ ] 8.2 Add the JSON API route in `routes/api-admin.php` (POST `/api/admin/users/{user}/force-password-reset`)
- [ ] 8.3 Add the Inertia routes in `routes/admin.php` (index, show)
- [ ] 8.4 Create `resources/js/Pages/Admin/Users/Index.vue` with the table, search, and pagination
- [ ] 8.5 Create `resources/js/Pages/Admin/Users/Show.vue` with the detail layout and the force-password-reset action button

## Implementation Details

See TechSpec "API Endpoints" (the `forcePasswordReset` endpoint).

The `index` query joins through `organization_user` to enable filtering by org membership; the simplest implementation is to eager-load `organizations` and use a `whereHas` for the search.

For `forcePasswordReset`, use `Password::broker()->sendResetLink(['email' => $user->email])` and wrap in a try/catch — if the mail driver is misconfigured, the action should fail loudly (not silently).

The "cannot reset another super-admin's password" guard is a controller-level check: `if ($user->is_super_admin) abort(403, 'Cannot reset a super-admin password.')`. This is a defense-in-depth measure; the route middleware does not differentiate.

### Relevant Files
- `app/Http/Controllers/Admin/UserController.php` — new file
- `routes/admin.php` — add index + show routes
- `routes/api-admin.php` — add 1 JSON route
- `resources/js/Pages/Admin/Users/Index.vue` — new file
- `resources/js/Pages/Admin/Users/Show.vue` — new file

### Dependent Files
- `app/Services/Admin/AuditLogger.php` (from task_06) — required for the audit call
- `app/Models/User.php` — target of the action
- `app/Models/Organization.php` — used in the `users.organizations` eager load

### Related ADRs
- [ADR-001: Pluggable Platform Console for Super-Admin](../adrs/adr-001.md) — defines F4 (user directory) and the cross-tenant search requirement

## Deliverables

- `UserController` with 3 methods
- 1 JSON API route
- 2 Inertia routes
- 2 Vue pages (`Index`, `Show`)
- Unit tests for the controller validation **(REQUIRED)**
- Integration tests with 80%+ coverage **(REQUIRED)**

## Tests

- Unit tests:
  - [ ] (No new unit tests — this is integration-heavy)
- Integration tests (`tests/Feature/Admin/UserManagementTest.php`):
  - [ ] `GET /admin/users` returns 200 for super-admin; lists users from at least 2 different organizations (the cross-tenant test pattern from the TechSpec)
  - [ ] `GET /admin/users?q=email` filters by email
  - [ ] `GET /admin/users/{user}` returns 200; shows every org the user belongs to with the per-tenant role
  - [ ] `POST /api/admin/users/{user}/force-password-reset` calls `Password::broker()->sendResetLink` (assert via `Mail::assertQueued`)
  - [ ] `POST /api/admin/users/{user}/force-password-reset` writes an `audit_logs` row with `action='user.force_password_reset'`
  - [ ] `POST /api/admin/users/{otherSuperAdmin}/force-password-reset` returns 403
  - [ ] `POST /api/admin/users/{user}/force-password-reset` returns 403 for a tenant user
  - [ ] `POST /api/admin/users/{user}/force-password-reset` returns 401 for a guest
  - [ ] `POST /api/admin/users/{user}/force-password-reset` is wrapped in a transaction (mock `Password::broker` to throw and assert NO audit log row is created)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- The user list shows users from at least 2 different orgs in a single response
- The force-password-reset action sends a queued email and writes an audit log row in the same transaction
- A super-admin cannot reset another super-admin's password (returns 403)
- A tenant user gets 403 on every endpoint
- Existing 97-test baseline still passes unchanged
