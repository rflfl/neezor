---
provider: manual
pr:
round: 3
round_created_at: 2026-06-09T16:29:32Z
status: resolved
file: app/Http/Controllers/Admin/UserController.php
line: 70
severity: high
author: claude-code
provider_ref:
---

# Issue 004: `UserController::forcePasswordReset` accepts unvalidated `reason` and has no FormRequest

## Review Comment

`UserController::forcePasswordReset` (lines 62-90) reads the reason directly from the request and writes it to the audit log without validation:

```php
public function forcePasswordReset(User $user, Request $request): JsonResponse
{
    Gate::authorize('access-admin');
    if ($user->isSuperAdmin()) { abort(403, '...'); }
    $reason = $request->input('reason', 'Force password reset by super-admin.');
    DB::transaction(function () use ($user, $reason, $request) {
        $status = Password::broker()->sendResetLink(['email' => $user->email]);
        ...
        $this->auditLogger->log(
            $request->user(),
            'user.force_password_reset',
            $user,
            ['reason' => $reason]
        );
    });
    return response()->json(['message' => 'Password reset link sent successfully.']);
}
```

The reason field is `nullable` (no validation), accepts any string length, and falls back to a hard-coded default if missing. Compare to `SuspendTenantRequest`, `ChangePlanRequest`, `ReactivateTenantRequest`, `ExtendTrialRequest`, `ChangeStatusRequest`, `ArchivePlanRequest`, and `StorePlanRequest` — every other admin action goes through a `FormRequest` that enforces `required|string|min:5|max:250` for the reason.

This breaks the PRD §F7 guarantee that every state-changing super-admin action has a meaningful, bounded reason recorded in the audit log. A super-admin can submit `reason: ""` (or skip it entirely) and the audit log row will record a generic default. The audit log is the LGPD accountability trail — it must not be possible to leave it empty.

## Suggested fix

Create `app/Http/Requests/Admin/ForcePasswordResetRequest.php` with the same `reason` rules used by other admin actions:

```php
public function rules(): array
{
    return [
        'reason' => ['required', 'string', 'min:5', 'max:250'],
    ];
}
```

Then type-hint it in the controller and call `$validated = $request->validated();` to read the reason. Remove the hard-coded default string — the `required` rule will reject empty reasons with a 422 before the controller runs.


## Triage

- Decision: `valid`
- Notes: Confirmed. `UserController::forcePasswordReset` (`app/Http/Controllers/Admin/UserController.php:62-90`) reads `$request->input('reason', 'Force password reset by super-admin.')` — accepts a missing/empty reason and falls back to a hard-coded default. This is the only admin state-changing action that does not use a `FormRequest`; every other one (SuspendTenantRequest, ChangePlanRequest, ReactivateTenantRequest, ExtendTrialRequest, ChangeStatusRequest, ArchivePlanRequest, StorePlanRequest) enforces `required|string|min:5|max:250` for the reason. This breaks the LGPD audit-log integrity guarantee and is inconsistent with the codebase's pattern.
- Fix approach:
  1. Create `app/Http/Requests/Admin/ForcePasswordResetRequest.php` with the standard reason rules: `'reason' => ['required', 'string', 'min:5', 'max:250']`.
  2. Type-hint the new FormRequest in the controller, drop the hard-coded default, and call `$validated = $request->validated();` to read the reason.
  3. Add tests asserting:
     - 422 when `reason` is missing.
     - 422 when `reason` is shorter than 5 chars.
     - 200 + audit-log row when reason is in range.
     - The audit-log metadata `reason` is exactly the user-supplied string (no default fallback).
  - Existing tests `test_force_password_reset_sends_email_and_writes_audit_log` and `test_force_password_reset_does_not_write_audit_log_when_password_reset_fails` need to pass `reason: '…'` in the body.
