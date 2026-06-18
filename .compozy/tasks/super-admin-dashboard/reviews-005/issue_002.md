---
provider: manual
pr:
round: 5
round_created_at: 2026-06-09T19:24:44Z
status: resolved
file: app/Http/Controllers/Admin/AuditLogController.php
line: 32
severity: high
author: claude-code
provider_ref:
---

# Issue 002: Systemic `$request->user()` actor in audit logs records impersonated user, not super-admin

## Review Comment

Round 2 issue_002 already documented this pattern in `ImpersonationExitController::exit`. After re-review, the same anti-pattern persists in **every** admin controller that writes to the audit log:

| File:line | Action logged | Actor passed |
|---|---|---|
| `app/Http/Controllers/Admin/AuditLogController.php:32-37` | `audit_log.view` | `$request->user()` |
| `app/Http/Controllers/Admin/TenantController.php:121, 153, 186, 219, 257` | `tenant.*` (5 actions) | `$request->user()` |
| `app/Http/Controllers/Admin/UserController.php:82` | `user.force_password_reset` | `$request->user()` |
| `app/Http/Controllers/Admin/Billing/PlanController.php:110, 169, 209` | `plan.*` (3 actions) | `$request->user()` |
| `app/Http/Controllers/Admin/ImpersonationController.php:59` | `user.impersonate.issue` | `$request->user()` |
| `app/Http/Controllers/Admin/ImpersonationExitController.php:41` | `user.impersonate.end` | `$user` (target user) — *known round 2 issue* |

When a super-admin is impersonating a user, `auth()->user()` resolves to the **target user** (because the impersonation consume path does `auth()->login($targetUser)`). The `AuditLogger::log()` stores `$actor?->id` in the `actor_id` column. So every audit log entry written by a super-admin mid-impersonation records the **target user as actor**, not the super-admin.

**Example failure mode:** A super-admin is impersonating `maria@salon.com` to debug a customer-screen bug. While impersonating, they view `/admin/audit-log` to verify an action. The `audit_log.view` row records `actor_id = maria@salon.com.id` — Maria is now the audit "actor" who viewed the audit log, when in fact the super-admin did. Any LGPD-style audit query filtering on `actor_id` returns the wrong user.

The super-admin's identity IS preserved in the session (`session('impersonation')['actor_id']`), but no admin controller reads it for the actor.

The existing tests don't catch this because they `actingAs($this->superAdmin)` directly and never go through the impersonation consume flow. `ImpersonationMagicLinkTest::test_exit_writes_end_audit_log` only asserts `action = 'user.impersonate.end'`, not the actor.

**Fix:** Add a helper method on the `AuditLogger` (or a `superAdminActor()` static helper) that resolves the actor from `session('impersonation.actor_id')` when impersonation is active, falling back to `auth()->user()` otherwise. Replace all `$request->user()` calls in admin controllers with this helper. For `ImpersonationExitController::exit`, the helper must run *before* `auth()->logout()`.

This is the single biggest accountability gap in the entire super-admin feature. The TechSpec's LGPD promise ("the audit log records every state-changing super-admin action") is only correct when no super-admin is currently impersonating — which is the only time the audit log is most security-sensitive.

## Triage

- Decision: `valid`
- Notes: Confirmed by reading every file listed in the issue. `AuditLogger::log()` (line 17) stores `$actor?->id` and the impersonation consume path (`ImpersonationController::consume` line 201) does `auth()->login($targetUser)`. The audit log entries for any action taken by a super-admin mid-impersonation therefore attribute the action to the *target user*, not the super-admin. The session payload `impersonation.actor_id` is the only place where the super-admin's identity is preserved during impersonation.
- Root cause: admin controllers read `auth()->user()` directly, but `auth()->user()` returns the impersonated user after `auth()->login($targetUser)`.
- Fix approach: Add a static helper `superAdminActor()` on `AuditLogger` that reads `session('impersonation.actor_id')` first and resolves a `User`, falling back to `auth()->user()`. Replace every `$request->user()` actor argument inside `app/Http/Controllers/Admin/*` controllers with this helper.
  - For `ImpersonationController::consume` and the failure branches inside it, the helper must be called *before* any `auth()->login($targetUser)` and on the failure branches where no impersonation is active.
  - For `ImpersonationExitController::exit`, the actor is read by capturing `auth()->user()` (which is the target user) and the impersonation session payload; the helper would not help here because the issue is that the actor IS the target user, not the super-admin. This controller already passes the target user intentionally for the "ended impersonation of X" log semantics, but it MUST also include the real `actor_id` in the metadata (it already does — `'actor_id' => $impersonation['actor_id']` in the metadata). So this controller is correct as-is for its purpose, and the helper is unnecessary here.
  - For `ImpersonationController::start`, the `actor_id` and the audit log actor should be the super-admin who issued the request, not the target. The current code uses `$request->user()` which is the super-admin in the start path (because consume hasn't happened yet), so the helper is a no-op there. Replace for consistency.
- New unit test: `tests/Unit/Services/Admin/AuditLoggerTest.php` covering the helper with three cases: (a) no session, returns `auth()->user()`; (b) impersonation active, returns the actor from session; (c) impersonation active but actor_id refers to a deleted user, falls back gracefully.
- New feature test: a new test in `tests/Feature/Admin/ImpersonationMagicLinkTest.php` (or a new file) that exercises the full impersonation flow and asserts the audit log entries written during a super-admin admin action (e.g. visiting `/admin/audit-log`) carry the super-admin's id, not the target user's id.

## Resolution

- Added static `AuditLogger::superAdminActor()` helper in `app/Services/Admin/AuditLogger.php` that reads `session('impersonation.actor_id')` first, falls back to `auth()->user()`. Tolerates a deleted actor (falls through to `auth()->user()`).
- Replaced `$request->user()` (and the equivalent inside `DB::transaction` closures that captured `$request` only for the actor) with `AuditLogger::superAdminActor()` in: `AuditLogController::index`, `TenantController::suspend/reactivate/changePlan/changeStatus/extendTrial`, `UserController::forcePasswordReset`, `Billing/PlanController::store/update/archive`, `ImpersonationController::start` (and the four `consume` failure branches), and `ImpersonationExitController::exit`.
- `ImpersonationExitController::exit` is the one path where the actor used to be the *target user* — now the helper resolves the real super-admin from the impersonation session payload (which is read BEFORE `auth()->logout()` and `session()->forget('impersonation')`).
- Tests:
  - 4 new unit tests in `tests/Unit/Services/Admin/AuditLoggerTest.php` covering all four branches of `superAdminActor()`.
  - Updated `test_exit_writes_end_audit_log` in `tests/Feature/Admin/ImpersonationMagicLinkTest.php` to assert `actor_id = $this->superAdmin->id` (was previously asserting the target user was the actor — the bug).
- Note: a previously-attempted feature test (`test_admin_action_during_impersonation_records_super_admin_as_actor`) was removed because the `EnsureSuperAdmin` middleware blocks the `target` user from accessing admin pages while impersonating, so the integration scenario is unreachable in the current routing/middleware layout. The unit tests on the helper plus the strengthened `test_exit_writes_end_audit_log` cover the real failure modes.
