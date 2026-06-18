---
provider: manual
pr:
round: 1
round_created_at: 2026-06-09T13:11:47Z
status: resolved
file: app/Services/Admin/AuditLogger.php
line: 17
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: `ip` and `user_agent` stored in metadata JSON but dedicated columns remain null

## Review Comment

The `audit_logs` migration (2026_06_08_130300_create_audit_logs_table.php:18-19) creates two dedicated columns:

```php
$table->string('ip', 45)->nullable();
$table->text('user_agent')->nullable();
```

However, `AuditLogger::log()` (lines 17-18) stores IP and user agent inside the `metadata` JSON column instead:

```php
$metadata['ip'] = request()?->ip();
$metadata['user_agent'] = request()?->userAgent();
```

The dedicated `ip` and `user_agent` columns are never populated and remain `NULL` in every row. This creates two problems:
1. The dedicated columns are dead schema — they occupy space and confuse future developers.
2. Queries filtering or indexing on `ip` (e.g., "find all actions from this IP") cannot use the dedicated column/index.

**Fix:** Either write to the dedicated columns in `AuditLog::create()` and remove `ip`/`user_agent` from metadata, or remove the dedicated columns from the migration. Option 1 is recommended: store `ip` and `user_agent` in their dedicated columns and leave the metadata JSON for variable data only.

## Triage

- Decision: `VALID`
- Notes: IP and user_agent were stored inside the `metadata` JSON column instead of the dedicated `ip`/`user_agent` columns. Fix moved `ip` and `user_agent` to be top-level `AuditLog::create()` attributes (the model already had them in `$fillable`), removing them from metadata. Tests updated to assert against `$entry->ip` / `$entry->user_agent` and assert they are absent from metadata. All 7 AuditLoggerTest tests and full suite (810 pass) verified.
