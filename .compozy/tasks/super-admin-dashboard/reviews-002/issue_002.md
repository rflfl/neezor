---
provider: manual
pr:
round: 2
round_created_at: 2026-06-09T15:30:00Z
status: open
file: app/Http/Controllers/Admin/ImpersonationExitController.php
line: 34
severity: high
author: claude-code
provider_ref:
---

# Issue 002: Impersonation exit audit log records wrong actor

## Review Comment

In `ImpersonationExitController::exit()` at line 34, the audit log is recorded with the impersonated user as the actor:

```php
$user = $request->user();  // line 25 — this is the impersonated user

$this->auditLogger->log(
    $user,                        // actor = impersonated user (!)
    'user.impersonate.end',
    null,
    [
        'actor_id' => $impersonation['actor_id'],  // actual super-admin only in metadata
        'target_user_id' => $impersonation['target_user_id'],
        // ...
    ]
);
```

**What happens:** When the super-admin clicks "Exit Impersonation", they are currently authenticated as the target user (because impersonation works by logging in as them). So `$request->user()` resolves to the **target user**, not the super-admin. The `AuditLogger::log()` stores `$actor->id` in the `audit_logs.actor_id` column, which means the database records the impersonated user as the actor who "ended" the impersonation.

The actual super-admin's identity is embedded only in `metadata['actor_id']`, which is not directly queryable via Eloquent relationships or the `actor()` polymorphic relation.

**Impact:** Any audit log queries filtering by `actor_id` or loading the `actor` relationship will return the wrong user for impersonation-end events. This breaks accountability — auditing who performed the impersonation requires parsing JSON metadata instead of using the relational column.

## Triage

- Decision: `VALID`
- Root cause: The controller executes while authenticated as the target user, so `$request->user()` returns the impersonated user instead of the super-admin.
- Fix approach: Fetch the super-admin user by `$impersonation['actor_id']` before logging, and pass that to `AuditLogger`. The target user can be stored in metadata for reference.
- Files affected:
  - `app/Http/Controllers/Admin/ImpersonationExitController.php:25-45`
