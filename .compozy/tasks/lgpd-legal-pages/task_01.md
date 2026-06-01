---
status: completed
title: "Database Migrations: consent_logs + config"
type: backend
complexity: low
dependencies: []
---

# Task 01: Database Migrations: consent_logs + config

## Overview

Creates the two database tables required by the LGPD consent tracking system: `consent_logs` for the permanent audit trail of every terms acceptance event, and `config` as a key-value store for document version tracking. These tables are the foundation for all subsequent tasks.

<critical>

- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>

- MUST create migration for `consent_logs` table with fields: id, user_id (FK), organization_id (FK nullable), consent_type (enum: terms/policy), version (string), ip_address, user_agent, accepted_at, timestamps, softDeletes
- MUST create migration for `config` table with fields: id, key (unique), value, timestamps
- MUST use Laravel naming convention `YYYY_MM_DD_HHMMSS_create_table_table.php`
- MUST add composite indexes on user_id+consent_type and user_id+accepted_at
- MUST set cascadeOnDelete on user_id foreign key and nullOnDelete on organization_id
- MUST NOT add any business logic or service code

</requirements>

## Subtasks

- [x] 01.1 Create migration for `consent_logs` table following TechSpec schema
- [x] 01.2 Create migration for `config` table as key-value store
- [x] 01.3 Run migrations and verify tables exist with correct schema
- [x] 01.4 Write unit tests for migration integrity (foreign key constraints, indexes)

## Implementation Details

See TechSpec "Data Models" section for exact column definitions.

### Relevant Files

- `database/migrations/` — directory where migrations live; follow existing naming pattern

### Dependent Files

- `app/Models/ConsentLog.php` — will be created in task_02 and depends on this migration
- `app/Models/Config.php` — will be created in task_02 and depends on this migration

### Related ADRs

- [ADR-005: Consent logging data model](../adrs/adr-005.md) — defines the consent_logs schema
- [ADR-006: Terms version storage](../adrs/adr-006.md) — defines the config schema

## Deliverables

- Migration file `YYYY_MM_DD_HHMMSS_create_consent_logs_table.php`
- Migration file `YYYY_MM_DD_HHMMSS_create_config_table.php`
- Both tables verified via `php artisan migrate:status`
- Unit tests verifying migration columns, indexes, and foreign key constraints

## Tests

- Unit tests:
  - [x] `consent_logs` migration creates all required columns
  - [x] `consent_logs` migration creates composite indexes on user_id+consent_type and user_id+accepted_at
  - [x] `consent_logs` migration sets cascadeOnDelete on user_id foreign key
  - [x] `consent_logs` migration sets nullOnDelete on organization_id foreign key
  - [x] `consent_logs` migration creates softDeletes column
  - [x] `config` migration creates unique index on key column
  - [x] `config` migration creates value column as string
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All migrations run successfully with no errors
- Both tables exist with correct schema verified via database inspection
- All tests passing
