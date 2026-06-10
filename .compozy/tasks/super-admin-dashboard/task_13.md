---
status: completed
title: "Audit log page: AuditLogController (index + filters + CSV export) + Admin/AuditLog/Index.vue + self-audit on read"
type: backend
complexity: medium
dependencies:
  - task_06
---

# Task 13: Audit log page: AuditLogController (index + filters + CSV export) + Admin/AuditLog/Index.vue + self-audit on read

## Overview

Builds the audit log viewer: a paginated, filtered Inertia page and a CSV export endpoint, both backed by the `audit_logs` table. Filters include actor, action type, target type/id, date range, and free-text search on metadata. The endpoint that serves the page is itself self-audited (a `audit_log.view` row is written when the page is opened), so that access to the audit log is traceable too.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `app/Http/Controllers/Admin/AuditLogController.php` with `index` (Inertia page) and `exportCsv` (streamed response)
- MUST mount the JSON API route in `routes/api-admin.php` for the CSV export
- MUST mount the Inertia route in `routes/admin.php` for the index page
- MUST call `Gate::authorize('access-admin')` in both methods
- MUST support filters: `actor_id` (exact), `action` (exact or `LIKE 'tenant.%'`), `target_type` (exact), `target_id` (exact), `from` (date), `to` (date), `q` (free-text on metadata — `JSON_SEARCH` in MySQL or a custom scan in SQLite)
- MUST paginate the index at 50 per page
- MUST use a `StreamedResponse` for the CSV export with `Content-Type: text/csv; charset=UTF-8` and `Content-Disposition: attachment; filename="audit-log-YYYY-MM-DD.csv"`
- MUST write an `audit_logs` row with `action='audit_log.view'`, `actor_id=$currentUser->id`, metadata `{filters}` every time the index page is opened (not on CSV export)
- MUST create `resources/js/Pages/Admin/AuditLog/Index.vue` with a filter form (actor dropdown, action text input, target type input, date range pickers, free-text input), a results table (timestamp, actor, action, target type/id, metadata preview), pagination, and a "Export CSV" button
- MUST NOT include a way to edit or delete audit log rows from the UI (read-only)
</requirements>

## Subtasks

- [x] 13.1 Create `Admin\AuditLogController` with `index` and `exportCsv`
- [x] 13.2 Mount the JSON API route in `routes/api-admin.php` (`GET /api/admin/audit-log/export.csv`)
- [x] 13.3 Mount the Inertia route in `routes/admin.php` (`GET /admin/audit-log`)
- [x] 13.4 Create `resources/js/Pages/Admin/AuditLog/Index.vue`

## Implementation Details

See TechSpec "API Endpoints" (the audit-log routes) and TechSpec "Data Models" (the `audit_logs` table indexes).

The free-text search on `metadata` is implemented with `JSON_SEARCH(metadata, 'one', ?, NULL, '$[*]')` for MySQL and a `LIKE` scan on the JSON-casted string for SQLite (the test environment). A small abstraction in the controller picks the right query based on the DB driver (`DB::connection()->getDriverName()`).

The CSV export uses `fputcsv` inside a `StreamedResponse` callback so a million-row export does not exhaust memory. The same filters as the index page apply. The export endpoint does NOT write a self-audit row (avoid recursion — viewing the audit log is logged; exporting it is a side action of viewing, not a separate read).

The Inertia page renders the metadata column as a collapsed JSON preview (first 100 chars + "...", click to expand) so a long `metadata` payload does not blow up the table.

### Relevant Files
- `app/Http/Controllers/Admin/AuditLogController.php` — new file
- `routes/admin.php` — add the Inertia route
- `routes/api-admin.php` — add the JSON route
- `resources/js/Pages/Admin/AuditLog/Index.vue` — new file

### Dependent Files
- `app/Services/Admin/AuditLogger.php` (from task_06) — required for the self-audit call
- `app/Models/AuditLog.php` (from task_06) — read by the controller
- `app/Models/User.php` — for the actor dropdown (eager-loaded list of super-admins)

### Related ADRs
- [ADR-001: Pluggable Platform Console for Super-Admin](../adrs/adr-001.md) — defines F7 (audit log) and the self-audit requirement

## Deliverables

- `AuditLogController` with `index` and `exportCsv`
- 2 new routes (1 Inertia, 1 JSON)
- `Admin/AuditLog/Index.vue` with filters, table, pagination, CSV export button
- Unit tests for the filter logic **(REQUIRED)**
- Integration tests with 80%+ coverage **(REQUIRED)**

## Tests

- Unit tests:
  - [ ] (No new pure-PHP unit tests — controller logic is integration-tested)
- Integration tests (`tests/Feature/Admin/AuditLogTest.php`):
  - [ ] `GET /admin/audit-log` returns 200 for super-admin; paginates at 50 per page
  - [ ] `GET /admin/audit-log?action=tenant.suspend` filters to rows with that action
  - [ ] `GET /admin/audit-log?actor_id=1` filters to rows by that actor
  - [ ] `GET /admin/audit-log?target_type=App\Models\Organization&target_id=1` filters to that target
  - [ ] `GET /admin/audit-log?from=2026-06-01&to=2026-06-30` filters by date range
  - [ ] `GET /admin/audit-log?q=manual` finds rows whose `metadata` contains `'manual'`
  - [ ] Every `GET /admin/audit-log` request writes an `audit_logs` row with `action='audit_log.view'`
  - [ ] `GET /api/admin/audit-log/export.csv` returns a 200 with `Content-Type: text/csv` and at least 1 row
  - [ ] `GET /api/admin/audit-log/export.csv` does NOT write a self-audit row
  - [ ] Every endpoint returns 403 for a tenant user
  - [ ] Every endpoint returns 401 for a guest
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- The audit log page paginates and supports all 5 filter dimensions
- The free-text search on `metadata` works on both SQLite (test env) and MySQL (prod)
- The CSV export streams a valid CSV file
- The self-audit row is written on every page open
- A tenant user gets 403 on every endpoint
- Existing 97-test baseline still passes unchanged
