---
provider: manual
pr:
round: 5
round_created_at: 2026-06-09T19:24:44Z
status: resolved
file: app/Console/Commands/MakeSuperAdmin.php
line: 14
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: `make:super-admin` does not write an audit log entry

## Review Comment

`app/Console/Commands/MakeSuperAdmin.php:14-36` is the only writer of `is_super_admin` (per the TechSpec §"Technical Considerations"):

> Mitigation: the `MakeSuperAdmin` CLI is the only writer.

Promoting a user to super-admin grants the most powerful permission in the system — the ability to see all tenants, suspend any tenant, read all PII across all tenants, and impersonate any user. Revoking it is the opposite. The LGPD-required accountability chain (`_prd.md` §"Risks and Mitigations": "the audit log records every PII access pattern, ready for future DPO review") explicitly relies on the audit log as the source of truth for "who has been a super-admin, and when did they get/revoke the role."

The current command:
```php
$user->is_super_admin = ! $revoke;
$user->save();
```

…does not write an `audit_logs` row. The CLI is run as a console process — there is no `request()` context, so `AuditLogger::log()` (which reads `request()?->ip()` and `request()?->userAgent()` for the dedicated columns) would need a console-friendly path.

**Fix:** Have the CLI write a system-level audit entry with a `metadata` payload that captures:
- The operator who ran the CLI (from `get_current_user()` / `posix_getpwuid(posix_geteuid())` or env var)
- The target user's id and email
- The new `is_super_admin` value
- The host the command was run from

Since the command has no super-admin "actor" in the auth sense, set `actor_id = null` and use a system-style marker in metadata:

```php
AuditLog::create([
    'actor_id' => null,
    'action' => $revoke ? 'super_admin.revoke' : 'super_admin.grant',
    'target_type' => User::class,
    'target_id' => $user->id,
    'ip' => null,
    'user_agent' => null,
    'metadata' => [
        'target_email' => $user->email,
        'new_value' => $user->is_super_admin,
        'cli_user' => get_current_user() ?: null,
        'hostname' => gethostname() ?: null,
        'argv' => $argv ?? null,
    ],
]);
```

Consider adding a `super_admin.*` namespace to the `BILLING_ACTIONS` constant's neighbour (the audit log filter) so the entries are easy to find.

## Triage

- Decision: `valid`
- Notes: Confirmed by reading `app/Console/Commands/MakeSuperAdmin.php:14-36`. The command flips `is_super_admin` (the most powerful permission in the system) and writes no audit log row. The LGPD-required accountability chain (`_prd.md` §"Risks and Mitigations") explicitly relies on the audit log as the source of truth for "who has been a super-admin, and when did they get/revoke the role." The existing test `test_does_not_write_to_audit_log` (line 65-73) explicitly codifies the current (broken) behaviour and must be inverted.
- Root cause: CLI process has no `request()` context, so the existing `AuditLogger::log()` cannot be called directly without providing `ip`/`user_agent` from `null`.
- Fix approach: Add a system-level audit entry via `AuditLog::create()` directly with `actor_id = null`, `action = 'super_admin.grant'` or `'super_admin.revoke'`, `target_type = User::class`, `target_id = $user->id`, and a `metadata` payload that captures:
  - `target_email`
  - `new_value` (the new `is_super_admin` boolean)
  - `cli_user` from `get_current_user()`
  - `hostname` from `gethostname()`
  - `argv` from `$_SERVER['argv']` (the command-line arguments)
  - `pid` from `getmypid()`
  Invert the existing test `test_does_not_write_to_audit_log` to instead assert the new audit log row is written.
- Tests: existing `test_does_not_write_to_audit_log` renamed to `test_writes_audit_log_on_grant`, and a new `test_writes_audit_log_on_revoke` and `test_audit_log_metadata_includes_cli_user_and_hostname` added.

## Resolution

- Updated `app/Console/Commands/MakeSuperAdmin.php` to write a system-level `audit_logs` row via `AuditLog::create()` after the user save:
  - `actor_id = null` (no in-app actor)
  - `action = 'super_admin.grant'` or `'super_admin.revoke'`
  - `target_type = User::class`, `target_id = $user->id`
  - `ip = null`, `user_agent = null`
  - `metadata = {target_email, new_value, cli_user, hostname, argv, pid}`
- Tests: replaced `test_does_not_write_to_audit_log` (which codified the old broken behaviour) with three tests in `tests/Feature/Console/MakeSuperAdminTest.php`:
  - `test_writes_audit_log_on_grant` — asserts `super_admin.grant` row exists with the right target and null actor.
  - `test_writes_audit_log_on_revoke` — same for `--revoke`.
  - `test_audit_log_metadata_includes_cli_user_and_hostname` — asserts all metadata keys are present.
