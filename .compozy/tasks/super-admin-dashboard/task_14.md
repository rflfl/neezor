---
status: completed
title: "make:super-admin artisan command + top-bar Admin Console link in AppLayout.vue for super-admins"
type: backend
complexity: low
dependencies:
  - task_01
---

# Task 14: make:super-admin artisan command + top-bar Admin Console link in AppLayout.vue for super-admins

## Overview

The bootstrap mechanism and the visible UI affordance: a `php artisan make:super-admin {email}` command (with a `--revoke` flag for demotion) that promotes a user to super-admin via the CLI (the only path), and the conditional "Admin Console" link in the top bar of the tenant `AppLayout.vue` that is only rendered for super-admins. This task ties the role to both the bootstrap path and the user-visible UI.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `app/Console/Commands/MakeSuperAdmin.php` with `protected $signature = 'make:super-admin {email} {--revoke}';` and `protected $description = 'Promote (or demote) a user to super-admin';`
- MUST look up the user by email; MUST error with a clear message and exit code 1 if the user does not exist
- MUST set `is_super_admin = true` when the `--revoke` flag is absent
- MUST set `is_super_admin = false` when the `--revoke` flag is present
- MUST print a success line confirming the new state
- MUST NOT use `User::firstOrCreate` or auto-create the user; only existing users are promoted (registration is via Fortify, not this command)
- MUST NOT log the operation (the audit log is for state-changing actions in the admin UI, not for CLI bootstrap)
- MUST update `resources/js/Layouts/AppLayout.vue` to add a top-bar link to `/admin` that is only rendered when `page.props.auth.user?.is_super_admin` is true (the conditional already exists from task_02; this task is the final polish — making the link visually a "Console" pill, adding an icon, and verifying the gate)
- MUST NOT introduce new env vars or new config keys
</requirements>

## Subtasks

- [x] 14.1 Create `app/Console/Commands/MakeSuperAdmin.php`
- [x] 14.2 Update the top-bar link in `AppLayout.vue` to use a "Console" pill style with an icon

## Implementation Details

See TechSpec "Impact Analysis" (`MakeSuperAdmin` command) and "API Endpoints" (none — this is a CLI command).

The command is modeled on `app/Console/Commands/SendMonthlyReport.php` (constructor with `protected $signature` and `protected $description`, `handle()` returns `self::SUCCESS` or `self::FAILURE`).

The visual treatment of the top-bar link is a small pill (`bg-amber-100 text-amber-900` or similar) with a shield icon from `@phosphor-icons/vue` to make it visually obvious that the link goes to a different context (the admin console).

### Relevant Files
- `app/Console/Commands/MakeSuperAdmin.php` — new file
- `resources/js/Layouts/AppLayout.vue` — small visual polish on the existing conditional link

### Dependent Files
- `app/Models/User.php` (from task_01) — `is_super_admin` is mass-assigned and cast
- `database/factories/UserFactory.php` (from task_01) — the `superAdmin()` state exists for tests
- `resources/js/Layouts/AppLayout.vue` (from task_02) — the conditional link is already there; this task polishes the visual

### Related ADRs
- [ADR-001: Pluggable Platform Console for Super-Admin](../adrs/adr-001.md) — establishes the `make:super-admin` CLI as the only promotion path (security: explicit, auditable bootstrap)

## Deliverables

- `MakeSuperAdmin` artisan command
- Polished top-bar link in `AppLayout.vue`
- Unit tests for the command **(REQUIRED)**
- Integration test for the UI conditional **(REQUIRED)**

## Tests

- Unit tests:
  - [x] `MakeSuperAdmin` has the correct signature (`make:super-admin {email} {--revoke}`)
- Integration tests (`tests/Feature/Console/MakeSuperAdminTest.php`):
  - [x] `php artisan make:super-admin founder@example.com` sets `is_super_admin=true` on that user
  - [x] `php artisan make:super-admin founder@example.com --revoke` sets `is_super_admin=false`
  - [x] `php artisan make:super-admin nobody@example.com` exits with code 1 and prints a clear error
  - [x] `php artisan make:super-admin` (no email) exits with code 1 (Laravel's built-in missing-argument error)
  - [x] Running the command does NOT write to the audit log (CLI bootstrap is not audited)
- Integration test (Vue / feature test):
  - [x] `GET /dashboard` (tenant page) for a super-admin contains the "Admin Console" link in the HTML
  - [x] `GET /dashboard` for a tenant user does NOT contain the "Admin Console" link in the HTML
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- The CLI command promotes and demotes users correctly
- The CLI command fails clearly when the user does not exist
- The top-bar link is visible only to super-admins
- Existing 97-test baseline still passes unchanged
