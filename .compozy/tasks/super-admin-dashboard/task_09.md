---
status: completed
title: impersonation_tokens migration + ImpersonationToken model + ImpersonationController (start/consume/exit) + signed consume route
type: backend
complexity: high
dependencies:
  - task_01
  - task_06
---

# Task 09: impersonation_tokens migration + ImpersonationToken model + ImpersonationController (start/consume/exit) + signed consume route

## Overview

Implements the backend half of impersonation: the `impersonation_tokens` migration, the `ImpersonationToken` model, and the `ImpersonationController` with three actions (`start` issues a magic link, `consume` validates and signs the super-admin in as the target user, `exit` is the only way to leave). The magic link is a `URL::temporarySignedRoute` (15-min expiry) whose URL contains a `Str::random(64)` secret whose hash is stored in the DB — single-use enforcement is at the DB level via `used_at`. The exit action lives in a separate small controller to keep the consume route URL distinct. This is the data + lifecycle layer; the UX (mailable, modal, banner) is task_10.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create the `impersonation_tokens` migration with columns: `id`, `token_hash` (string 64, unique), `actor_id` (FK users, cascadeOnDelete), `target_user_id` (FK users, cascadeOnDelete), `organization_id` (FK organizations, cascadeOnDelete), `reason` (string 250), `expires_at` (timestamp), `used_at` (nullable), `revoked_at` (nullable), `created_at` (useCurrent); MUST NOT include `updated_at`; MUST add indexes on `(target_user_id, used_at)` and `(actor_id, created_at)`
- MUST create `app/Models/ImpersonationToken.php` with `$fillable`, `$casts` (timestamps to `datetime`); MUST NOT use the `BelongsToOrganization` trait (global concern); MUST disable `updated_at` (`$timestamps = false`); MUST add relations `actor()`, `targetUser()`, `organization()`
- MUST create `database/factories/ImpersonationTokenFactory.php`
- MUST create `app/Http/Controllers/Admin/ImpersonationController.php` with `start` (POST `/api/admin/users/{user}/impersonate`) and `consume` (GET `/admin/impersonation/{token}/consume`)
- MUST create `app/Http/Controllers/Admin/ImpersonationExitController.php` with `exit` (POST `/admin/impersonation/exit`)
- MUST use `URL::temporarySignedRoute('admin.impersonation.consume', now()->addMinutes(15), ['token' => $token])` in `start` to build the magic link
- MUST apply Laravel's `signed` middleware to the `consume` route
- MUST generate the token with `Str::random(64)` and store `hash('sha256', $token)` in `token_hash`; the plaintext is only in the URL
- MUST wrap `consume` in `DB::transaction` with `LockForUpdate()` on the matching token row to prevent concurrent use
- MUST reject (403) if `used_at` is not null, `revoked_at` is not null, or `expires_at <= now()`; each rejection writes an `audit_logs` row with `action='user.impersonate.failed'`
- MUST reject (403) if the actor is no longer a super-admin at the moment of consume
- MUST reject (422) if the target user is also a super-admin (defense in depth — mirrors the "no impersonating other super-admins" rule)
- MUST set `TenantManager::setCurrentTenant($organization)` and call `auth()->login($targetUser)` and `session(['impersonation' => [...]])` inside the same transaction
- MUST write an `audit_logs` row with `action='user.impersonate.start'`, `target_type=User::class`, `target_id=$targetUser->id`, metadata `{actor_id, organization_id, reason, started_at}`
- MUST wrap `exit` in `DB::transaction`: call `auth()->logout()`, `TenantManager::clearCurrentTenant()`, `session()->forget('impersonation')`, write `audit_logs` row with `action='user.impersonate.end'`
- MUST redirect after `exit` to `/admin/users` (the super-admin context)
</requirements>

## Subtasks

- [ ] 9.1 Create the `impersonation_tokens` migration
- [ ] 9.2 Create the `ImpersonationToken` model with the 3 relations
- [ ] 9.3 Create `ImpersonationTokenFactory`
- [ ] 9.4 Create `ImpersonationController` with `start` and `consume`
- [ ] 9.5 Create `ImpersonationExitController` with `exit`
- [ ] 9.6 Mount the JSON API route in `routes/api-admin.php` (POST `/api/admin/users/{user}/impersonate`)
- [ ] 9.7 Mount the web route in `routes/admin.php` (GET `/admin/impersonation/{token}/consume`) with the `signed` middleware
- [ ] 9.8 Mount the exit route in `routes/admin.php` (POST `/admin/impersonation/exit`)

## Implementation Details

See TechSpec "Data Models" (the `impersonation_tokens` table) and "API Endpoints" (the impersonate, exit, and consume routes).

Important: the `consume` route is the one place in the admin area that sets a tenant context. It is the only structured exception to the no-tenant rule from ADR-002. The `LockForUpdate()` prevents race conditions on concurrent clicks of the same link.

The `start` action returns `{url, expires_at}` JSON; the modal in task_10 displays the URL with a copy button and an optional "send by email" toggle. The Mailable itself is built in task_10; in this task, `start` does NOT queue the email yet (the email is added in task_10). The JSON response shape is stable: `{url, expires_at}`.

The `consume` route uses the `signed` middleware, so URL tampering returns 403 before the controller runs. Inside the controller, the token is hashed and looked up; the `signed` middleware validates the signature + expiry of the URL (transport layer) and the controller validates `used_at`/`revoked_at`/`expires_at` (application layer).

The `ImpersonationExitController` is a separate class to keep the `consume` route's controller (`ImpersonationController`) focused on the start/consume lifecycle. Both share the same audit conventions.

### Relevant Files
- `database/migrations/2026_06_08_130400_create_impersonation_tokens_table.php` — new file
- `app/Models/ImpersonationToken.php` — new file
- `database/factories/ImpersonationTokenFactory.php` — new file
- `app/Http/Controllers/Admin/ImpersonationController.php` — new file
- `app/Http/Controllers/Admin/ImpersonationExitController.php` — new file
- `routes/admin.php` — add the `consume` and `exit` routes
- `routes/api-admin.php` — add the `start` route

### Dependent Files
- `app/Services/Admin/AuditLogger.php` (from task_06) — required for every audit call
- `app/Services/TenantManager.php` — `setCurrentTenant` and `clearCurrentTenant` are called
- `app/Http/Middleware/EnsureSuperAdmin.php` (from task_01) — the `start` and `exit` routes are admin-only
- `app/Mail/ImpersonationMagicLink.php` (from task_10) — NOT in this task; the start action does not queue the email yet
- `resources/js/Layouts/AdminLayout.vue` and `resources/js/Layouts/AppLayout.vue` (from task_02) — banner slot is added in task_10, not here

### Related ADRs
- [ADR-001: Pluggable Platform Console for Super-Admin](../adrs/adr-001.md) — defines F5 (impersonation)
- [ADR-002: No-Tenant Mode for Cross-Tenant Admin Queries](../adrs/adr-002.md) — `consume` is the structured exception that sets a tenant context
- [ADR-003: Signed URL + DB-Backed Single-Use Token for Impersonation Magic Link](../adrs/adr-003.md) — the central decision this task implements; the two-layer design, the lifecycle, the revocation model, and the audit conventions are all from this ADR

## Deliverables

- `impersonation_tokens` migration
- `ImpersonationToken` model + factory
- `ImpersonationController` (start, consume)
- `ImpersonationExitController` (exit)
- 3 new routes (1 JSON start, 1 web consume, 1 web exit)
- Unit tests for the token model **(REQUIRED)**
- Integration tests for all 6 magic-link scenarios **(REQUIRED)**

## Tests

- Unit tests (`tests/Unit/ImpersonationTokenTest.php`):
  - [ ] `ImpersonationToken::create([...token_hash => hash('sha256', $plaintext)...])` persists the hash, not the plaintext
  - [ ] The `ImpersonationToken` model does not have an `updated_at` attribute
- Integration tests (`tests/Feature/Admin/ImpersonationMagicLinkTest.php`):
  - [ ] **Valid link**: `POST /api/admin/users/{user}/impersonate` returns `{url, expires_at}`; visiting the URL authenticates as the target user, sets the tenant, writes the `user.impersonate.start` audit log
  - [ ] **Expired link**: a token with `expires_at < now()` returns 403 on consume and writes `user.impersonate.failed`
  - [ ] **Used link**: a token with `used_at != null` returns 403 on second consume and writes `user.impersonate.failed`
  - [ ] **Revoked link**: a token with `revoked_at != null` returns 403 on consume and writes `user.impersonate.failed`
  - [ ] **Tampered signature**: modifying any character in the URL returns 403 from the `signed` middleware (before the controller)
  - [ ] **Wrong target**: a token whose DB row's `target_user_id` no longer exists returns 403 on consume
  - [ ] **Concurrent use**: two parallel requests to consume the same token — exactly one succeeds, the other gets 403
  - [ ] **No super-admin target**: attempting to impersonate a user where `is_super_admin = true` returns 422 from the start action
  - [ ] **Tenant context after consume**: after a successful consume, `TenantManager::getCurrentTenant()->id` equals the target user's primary org
  - [ ] **`start` returns 403 for a tenant user** (the start action is admin-only)
  - [ ] **`exit` clears the tenant and session**: after exit, `TenantManager::getCurrentTenant()` is `null` and `session('impersonation')` is `null`
  - [ ] **`exit` writes the `user.impersonate.end` audit log**
  - [ ] **`exit` redirects to `/admin/users`**
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- The 6 magic-link scenarios (valid, expired, used, revoked, tampered, wrong target) all behave correctly
- Concurrent use is safe (one wins, the other gets 403)
- The signed URL is rejected at the middleware layer (the `signed` middleware returns 403 before the controller runs)
- After consume, the actor is authenticated as the target user with the correct tenant context
- After exit, the actor is logged out, the tenant is cleared, and the audit log records the end
- Existing 97-test baseline still passes unchanged
