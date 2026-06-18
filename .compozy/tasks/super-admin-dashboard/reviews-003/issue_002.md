---
provider: manual
pr:
round: 3
round_created_at: 2026-06-09T16:29:32Z
status: resolved
file: app/Http/Controllers/Admin/ImpersonationController.php
line: 161
severity: critical
author: claude-code
provider_ref:
---

# Issue 002: `auth()->login()` and audit insert share one transaction — partial failure leaves user impersonating without an audit trail and the link consumable

## Review Comment

`ImpersonationController::consume` (lines 161-199) wraps the entire impersonation effect in a single `DB::transaction`:

```php
DB::transaction(function () use ($impersonationToken, $actor, $targetUser) {
    $freshToken = ImpersonationToken::where('id', $impersonationToken->id)
        ->lockForUpdate()
        ->first();
    if ($freshToken->used_at !== null) { abort(403, '...'); }
    $freshToken->update(['used_at' => now()]);
    $organization = $freshToken->organization;
    TenantManager::setCurrentTenant($organization);
    session([...]);
    auth()->login($targetUser);
    $this->auditLogger->log($actor, 'user.impersonate.start', ...);
});
```

Auth state (`auth()->login`), tenant state (`TenantManager::setCurrentTenant`), and session state are **not** part of the database transaction. Only the `used_at` update and the audit-log insert are transactional.

Failure modes:

1. **Audit insert fails** (e.g., FK violation, DB outage, disk full). The transaction rolls back the `used_at` update, but the user is now authenticated as the target. The session contains the `impersonation` payload. The DB shows no consumption, no audit entry, no started_at. The link is now **re-consumable** because `used_at` is still null.
2. **Used_at update succeeds, audit fails**: same as above. The token is logically "consumed" by the audit, but the row says otherwise.
3. **Auth/login throws** (extremely unlikely with the standard `Auth::login` implementation, but still): the transaction rolls back cleanly, which is fine.

The tech spec and ADR-003 require that every state-changing super-admin action is recorded in the audit log; the PRD §"Impersonation safety" promises "zero successful uses of an expired, revoked, or reused magic link." This implementation breaks both promises in the audit-failure path.

The same pattern exists in `ImpersonationExitController::exit` (lines 27-46): `auth()->logout()`, `session()->forget`, and `TenantManager::clearCurrentTenant()` are all inside a transaction with the audit insert. If the audit fails, the impersonation is still torn down but the audit row is missing — no record of exit. This breaks PRD §F7 "audit_log … view" which needs to be complete for LGPD.

## Suggested fix

Split the work into two phases:

```php
// Phase 1: persist the consumption
$consumed = DB::transaction(function () use ($impersonationToken) {
    $freshToken = ImpersonationToken::where('id', $impersonationToken->id)
        ->lockForUpdate()
        ->first();
    if ($freshToken->used_at !== null) {
        return null;
    }
    $freshToken->update(['used_at' => now()]);
    return $freshToken;
});

if (! $consumed) {
    abort(403, '...');
}

// Phase 2: side-effects (not transactional)
TenantManager::setCurrentTenant($consumedToken->organization);
session([...]);
auth()->login($targetUser);

// Phase 3: audit (best-effort, with logging on failure)
try {
    $this->auditLogger->log(...);
} catch (\Throwable $e) {
    Log::error('impersonation_audit_failed', [...]);
}
```

Apply the same pattern to `ImpersonationExitController::exit`. Note that this changes the test contract slightly: tests must assert the audit log is created even if the side-effects are mocked; consider asserting the audit row in a `try/finally` in the test if needed.


## Triage

- Decision: `valid`
- Notes: Confirmed. The `ImpersonationController::consume` method (`app/Http/Controllers/Admin/ImpersonationController.php:161-199`) wraps `used_at` update, `TenantManager::setCurrentTenant`, `session(...)`, `auth()->login($targetUser)`, and `$this->auditLogger->log(...)` in a single `DB::transaction`. Only the `used_at` update and the audit insert are in the DB transaction; auth/tenant/session are not. The same problem exists in `ImpersonationExitController::exit` (lines 27-46).
- Failure modes (per the review, all accurate):
  1. Audit insert fails → `used_at` is rolled back, but `auth()->login`, `setCurrentTenant`, and the session are already executed. The link is re-consumable; no audit trail exists.
  2. Used_at update succeeds but audit insert fails: same.
  3. Auth throws (rare): the rollback is fine.
- Fix approach: Split the work into three phases per the review's suggested fix:
  1. Persist the consumption in a small, atomic DB transaction with `lockForUpdate`. The transaction returns the freshly-loaded `ImpersonationToken` or `null` if it was already used.
  2. Apply side effects (`TenantManager::setCurrentTenant`, `session(...)`, `auth()->login($targetUser)`) outside the transaction.
  3. Best-effort audit log: wrap `$this->auditLogger->log(...)` in a `try/catch` and `Log::error(...)` on failure.
  Apply the same split to `ImpersonationExitController::exit`. Existing tests use `try/finally` patterns and re-authenticate via `actingAs(...)` after `auth()->logout()`, so the side-effect order is fine. Add a new test that asserts the audit row exists even when the audit insert throws (via mocked `AuditLogger`), and the token row's `used_at` is set.
