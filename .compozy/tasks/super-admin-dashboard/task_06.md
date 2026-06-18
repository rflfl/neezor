---
status: completed
title: audit_logs migration + AuditLog model + AuditLogger service
type: backend
complexity: low
dependencies: []
---

# Task 06: audit_logs migration + AuditLog model + AuditLogger service

## Overview

Creates the audit log data layer: the `audit_logs` migration (append-only, no `updated_at`), the `AuditLog` Eloquent model, and the `AuditLogger` service that is the single write path. The model is intentionally simple (no `BelongsToOrganization` trait, no soft deletes, no updates) — it is a security observability primitive, not a domain model. This task is independent of the auth/UI work and can be built in parallel with task_01 and task_03.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create the `audit_logs` migration with columns: `id`, `actor_id` (nullable FK to `users` with `nullOnDelete`), `action` (string 80, indexed), `target_type` (string 80, nullable, indexed), `target_id` (unsignedBigInteger, nullable, indexed), `metadata` (json, nullable), `ip` (string 45, nullable), `user_agent` (text, nullable), `created_at` (useCurrent); MUST NOT include `updated_at`; MUST NOT use soft deletes
- MUST add a composite index on `(target_type, target_id)` and an index on `created_at`
- MUST create `app/Models/AuditLog.php` with `$fillable`, `$casts` (`metadata` => `array`, `created_at` => `datetime`); MUST NOT use the `BelongsToOrganization` trait (global log); MUST NOT use `SoftDeletes`; MUST disable `updated_at` by setting `public $timestamps = false` and managing `created_at` only
- MUST add an `actor()` relation on `AuditLog` (belongsTo `User`)
- MUST create `app/Services/Admin/AuditLogger.php` with a single public method `log(?User $actor, string $action, ?Model $target = null, array $metadata = []): AuditLog` that creates the row with `ip` and `user_agent` sourced from `request()` (if available) merged into metadata
- MUST ensure `AuditLogger::log` is safe to call from a `DB::transaction` (it does not open its own transaction)
- MUST ensure no other code path writes to `audit_logs` directly (controllers, services, console commands all go through `AuditLogger`)
- MUST NOT add `SoftDeletes` to `AuditLog` (per the append-only design)
</requirements>

## Subtasks

- [ ] 6.1 Create the `audit_logs` migration with the exact column list
- [ ] 6.2 Create the `AuditLog` model with `$fillable`, `$casts`, `$timestamps = false`, the `actor()` relation
- [ ] 6.3 Create `database/factories/AuditLogFactory.php`
- [ ] 6.4 Create `app/Services/Admin/AuditLogger.php` with the `log` method

## Implementation Details

See TechSpec "Data Models" (the `audit_logs` table definition) and "Core Interfaces" (the `AuditLogger` method signature).

The `AuditLogger` lives under `app/Services/Admin/` (a new namespace for admin-specific services). The `$metadata` array is merged with `ip` and `user_agent` before being cast to JSON. If `request()` returns `null` (e.g., in a console command), the `ip` and `user_agent` are not added.

The `AuditLog` model deliberately disables `timestamps` (`$timestamps = false`) and only sets `created_at` via the migration's `useCurrent()`. The model is not soft-deletable.

### Relevant Files
- `database/migrations/2026_06_08_130300_create_audit_logs_table.php` — new file
- `app/Models/AuditLog.php` — new file
- `database/factories/AuditLogFactory.php` — new file
- `app/Services/Admin/AuditLogger.php` — new file

### Dependent Files
- `app/Models/User.php` — the `actor_id` FK target (the table exists; the model just gains a relation)
- No other files are modified by this task

### Related ADRs
- [ADR-001: Pluggable Platform Console for Super-Admin](../adrs/adr-001.md) — establishes the audit log requirement as a non-negotiable cross-cutting concern

## Deliverables

- New `audit_logs` migration
- `AuditLog` model with the `actor()` relation
- `AuditLogFactory`
- `AuditLogger` service
- Unit tests for `AuditLogger` with 80%+ coverage **(REQUIRED)**
- Integration test for the append-only behavior **(REQUIRED)**

## Tests

- Unit tests (`tests/Unit/Services/Admin/AuditLoggerTest.php`):
  - [ ] `log($actor, 'tenant.suspend', $org, ['reason' => 'x'])` creates a row with `actor_id=$actor->id`, `action='tenant.suspend'`, `target_type=Organization::class`, `target_id=$org->id`, `metadata` containing `reason='x'`
  - [ ] `log(null, 'system.event', null, [])` creates a row with `actor_id=null` and `target_type=null`
  - [ ] `log($actor, 'x', $target, [])` adds `ip` and `user_agent` to `metadata` when `request()` returns a Request with those attrs
  - [ ] `log(...)` from a console command (no `request()`) does NOT add `ip`/`user_agent`
  - [ ] `AuditLog::create(...)` works (the model is not in `$guarded` mode)
  - [ ] `AuditLog` instance does not have an `updated_at` attribute (timestamps disabled)
- Integration tests:
  - [ ] `php artisan migrate` creates the `audit_logs` table
  - [ ] `AuditLog::find($id)->update(['action' => 'x'])` is allowed by the DB (no DB-level append-only) but the model layer never calls update — assert by code review checklist (the test does not exercise this; it is a code-review concern)
  - [ ] Deleting an `AuditLog::actor` (a User) sets `actor_id` to `null` (the FK is `nullOnDelete`, not cascade)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- `AuditLogger::log()` is the only entry point for writing audit log rows (verified by a `grep` style check or by code review checklist documented in the task)
- The `audit_logs` table is append-only at the model layer (no `update` method called, no `delete` method called)
- The `actor_id` FK is `nullOnDelete` so user deletion does not cascade-delete audit rows
- Existing 97-test baseline still passes unchanged
