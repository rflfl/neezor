---
status: completed
title: Database Migration for Service Package Tables
type: backend
complexity: medium
dependencies: []
---

# Database Migration for Service Package Tables

## Overview

Create the database migration that establishes the three core tables for the service package feature (`service_package_templates`, `service_package_purchases`, `service_package_usages`) and adds two columns to the existing `daily_service_entries` and `appointments` tables for package session tracking.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TechSpec "Data Models" section for schema definitions
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- Migration MUST create `service_package_templates` table with `organization_id`, `name`, `sessions_quantity`, `price`, `is_active`, soft deletes, and composite index `[organization_id, is_active]`
- Migration MUST create `service_package_purchases` table with `organization_id`, `customer_id`, `package_template_id`, `sessions_total`, `sessions_remaining`, `purchase_date`, and composite index `[customer_id, sessions_remaining]`
- Migration MUST create `service_package_usages` table with `package_purchase_id`, `appointment_id` (nullable), `daily_entry_id` (nullable), `used_at`
- Migration MUST add `package_purchase_id` (nullable) and `package_session_used` (boolean, default false) to `daily_service_entries` and `appointments`
- All foreign keys MUST use `constrained()->cascadeOnDelete()` pattern from existing migrations
- Migration MUST be multi-tenant aware (organization_id on all business tables)
</requirements>

## Subtasks
- [x] 1.1 Create migration file with timestamp for `service_package_templates` table
- [x] 1.2 Create migration file with timestamp for `service_package_purchases` table
- [x] 1.3 Create migration file with timestamp for `service_package_usages` table
- [x] 1.4 Create migration to add columns to `daily_service_entries`
- [x] 1.5 Create migration to add columns to `appointments`
- [x] 1.6 Verify all foreign keys use correct constraint pattern
- [x] 1.7 Write unit tests that apply migrations and verify schema

## Implementation Details

Create a single migration file that handles all 3 tables + 2 column additions to avoid multi-file complexity. See TechSpec "Data Models" section for column definitions.

### Relevant Files
- `database/migrations/` — existing migration patterns to follow
- `app/Models/Customer.php` — to understand FK naming conventions

### Dependent Files
- `app/Models/ServicePackageTemplate.php` — will be created in task 02
- `app/Models/ServicePackagePurchase.php` — will be created in task 02
- `app/Models/ServicePackageUsage.php` — will be created in task 02

### Related ADRs
- [ADR-002: Service Package Data Model](../adrs/adr-002.md) — defines the 3-table structure

## Deliverables
- Migration file in `database/migrations/` creating all 5 database changes
- Unit test verifying migration runs and schema matches definition
- All foreign keys properly named and constrained

## Tests
- Unit tests:
  - [ ] Migration runs without errors on fresh SQLite in-memory database
  - [ ] All 5 tables/columns are created with correct types
  - [ ] Foreign key constraints are enforced (CASCADE on delete)
  - [ ] Indexes are created on `[organization_id, is_active]` and `[customer_id, sessions_remaining]`
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- Migration creates all required tables and columns
- Schema matches TechSpec definition exactly