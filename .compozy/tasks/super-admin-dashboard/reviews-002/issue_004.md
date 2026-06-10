---
provider: manual
pr:
round: 2
round_created_at: 2026-06-09T15:30:00Z
status: open
file: routes/api-admin.php
line: 28
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: Missing API endpoint to revoke impersonation tokens

## Review Comment

The TechSpec specifies a `POST /api/admin/users/{user}/revoke-impersonation-token` endpoint for revoking active impersonation tokens, but **no route file implements it**.

The current `routes/api-admin.php` has:

```php
Route::prefix('users/{user}')->group(function () {
    Route::post('/impersonate', [ImpersonationController::class, 'start'])->name('admin.users.impersonate');
    Route::post('/force-password-reset', [UserController::class, 'forcePasswordReset'])->name('admin.users.force-password-reset');
});
```

There is no `revoke-impersonation-token` route. The `ImpersonationController` does not contain a `revoke()` method either (only `start()` and `consume()`).

**Impact:** If a super-admin generates an impersonation magic link and then needs to invalidate it before it expires (e.g., accidental generation, security concern), there is no API to do so. The only recourse is to wait for token expiry or directly manipulate the database.

This is not a security vulnerability per se (tokens already have expiry), but it is a missing feature explicitly scoped in the TechSpec and prevents super-admins from proactively revoking access.

## Triage

- Decision: `VALID`
- Root cause: The TechSpec-defined endpoint was never implemented; either the corresponding task was skipped or the implementation was missed.
- Fix approach: Add the route to `routes/api-admin.php` and implement `ImpersonationController::revoke()` to delete or expire the user's impersonation tokens.
- Files affected:
  - `routes/api-admin.php:28` (should add route after line 28)
  - `app/Http/Controllers/Admin/ImpersonationController.php` (needs `revoke()` method)
  - Possibly a new FormRequest for token revocation validation
