---
status: completed
title: "Backend Models and Services"
type: backend
complexity: medium
dependencies:
  - task_01
---

# Task 02: Backend Models and Services

## Overview

Creates the Eloquent models (`ConsentLog`, `Config`), service classes (`ConfigService`, `LegalService`), and the `ConsentSeeder` required for consent tracking and version management. These classes encapsulate all business logic and are the foundation for the registration hook, middleware, and API controllers.

<critical>

- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>

- MUST create `ConsentLog` model using `BelongsToOrganization` trait, with fillable fields matching the migration, datetime cast on accepted_at, and relationship to User
- MUST create `Config` model with key-value fillable, unique key validation, static `get()` and `set()` methods
- MUST create `ConfigService` with typed `currentTermsVersion()` and `currentPolicyVersion()` methods that read from the Config model
- MUST create `LegalService` with `recordConsent()`, `latestConsent()`, `userNeedsReconsent()`, `currentTermsVersion()`, and `currentPolicyVersion()` methods
- MUST create `ConsentSeeder` that seeds `terms_version = '1.0.0'` and `policy_version = '1.0.0'` via Config model (uses `firstOrCreate` pattern)
- MUST follow existing project patterns: static methods in services, use of existing traits
- MUST use existing `HasFactory` trait on models

</requirements>

## Subtasks

- [x] 02.1 Create `ConsentLog` model with BelongsToOrganization trait, fillable, casts, and User relationship
- [x] 02.2 Create `Config` model with key-value fillable and unique key constraint
- [x] 02.3 Create `ConfigService` with `get()`, `set()`, `currentTermsVersion()`, `currentPolicyVersion()`
- [x] 02.4 Create `LegalService` with `recordConsent()`, `latestConsent()`, `userNeedsReconsent()`
- [x] 02.5 Create `ConsentSeeder` seeding initial version values
- [x] 02.6 Register `ConsentSeeder` in `DatabaseSeeder.php`
- [x] 02.7 Write unit tests for all service methods

## Implementation Details

See TechSpec "Core Interfaces" section for service method signatures and "Data Models" section for model definitions.

### Relevant Files

- `app/Models/Concerns/BelongsToOrganization.php` — existing trait to use on ConsentLog
- `app/Services/TenantManager.php` — existing singleton pattern to follow for ConfigService
- `app/Services/PackageService.php` — existing service pattern to follow
- `database/seeders/ProductionSeeder.php` — `firstOrCreate` pattern for seeder

### Dependent Files

- `database/migrations/YYYY_MM_DD_HHMMSS_create_consent_logs_table.php` — depends on task_01
- `database/migrations/YYYY_MM_DD_HHMMSS_create_config_table.php` — depends on task_01
- `app/Actions/Fortify/CreateNewUser.php` — will call LegalService::recordConsent() in task_04
- `app/Http/Middleware/HandleInertiaRequests.php` — will call LegalService::userNeedsReconsent() in task_06
- `app/Http/Controllers/ReconsentController.php` — will use LegalService in task_09
- `app/Http/Controllers/MyDataController.php` — will use LegalService in task_10

### Related ADRs

- [ADR-005: Consent logging data model](../adrs/adr-005.md) — defines ConsentLog model
- [ADR-006: Terms version storage](../adrs/adr-006.md) — defines Config model and ConfigService

## Deliverables

- `app/Models/ConsentLog.php` with BelongsToOrganization trait
- `app/Models/Config.php` with key-value methods
- `app/Services/ConfigService.php` with typed version access
- `app/Services/LegalService.php` with consent logic
- `database/seeders/ConsentSeeder.php` with initial version seeding
- Updated `database/seeders/DatabaseSeeder.php` registering ConsentSeeder
- Unit tests for ConfigService and LegalService methods

## Tests

- Unit tests:
  - [x] ConfigService::get() returns stored value for existing key
  - [x] ConfigService::get() returns null for non-existing key
  - [x] ConfigService::set() stores value and persists to database
  - [x] ConfigService::currentTermsVersion() returns '1.0.0' after seeding
  - [x] ConfigService::currentPolicyVersion() returns '1.0.0' after seeding
  - [x] LegalService::latestConsent() returns most recent consent for a user and type
  - [x] LegalService::latestConsent() returns null when no consent exists
  - [x] LegalService::userNeedsReconsent() returns false when user has current version consent
  - [x] LegalService::userNeedsReconsent() returns true when user has no consent record
  - [x] LegalService::userNeedsReconsent() returns true when user has outdated version consent
  - [x] LegalService::recordConsent() creates two ConsentLog entries (terms + policy)
  - [x] ConsentSeeder seeds terms_version and policy_version via firstOrCreate
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All models and services exist and are loadable by Laravel
- ConsentSeeder runs without errors via `php artisan db:seed --class=ConsentSeeder`
- Unit tests pass for all service methods
- Test coverage >=80%
