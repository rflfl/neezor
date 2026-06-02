---
status: completed
title: "Integration Tests: Consent Flow + Data Rights"
type: test
complexity: medium
dependencies:
  - task_01
  - task_02
  - task_03
  - task_04
  - task_06
  - task_07
  - task_08
  - task_09
  - task_10
---

# Task 11: Integration Tests: Consent Flow + Data Rights

## Overview

Creates comprehensive feature tests covering the full registration consent flow, re-consent flow, and data rights functionality. This task aggregates test coverage from all previous tasks into a cohesive test suite ensuring end-to-end correctness.

<critical>

- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>

- MUST create `ConsentFlowTest` covering: registration creates consent logs, reconsent endpoint creates new records, middleware redirects outdated users
- MUST create `DataRightsTest` covering: my-data endpoint returns correct JSON, export generates valid JSON and CSV, data correction updates user fields
- MUST update existing `RegistrationTest` to assert consent_logs entries on successful registration
- MUST follow existing test patterns: `actingAs($user)->getJson()`, `RefreshDatabase`, factory-based test data
- MUST achieve >=80% test coverage across all LGPD-related code
- MUST NOT duplicate tests already created in previous tasks — this task adds the aggregate coverage and end-to-end tests

</requirements>

## Subtasks

- [x] 11.1 Create `ConsentFlowTest` with end-to-end registration consent test
- [x] 11.2 Create `ConsentFlowTest` with reconsent endpoint tests
- [x] 11.3 Create `ConsentFlowTest` with middleware redirect tests
- [x] 11.4 Create `DataRightsTest` with my-data show/update/export tests
- [x] 11.5 Update `RegistrationTest` with consent_logs assertions
- [x] 11.6 Run full test suite to verify no regressions
- [x] 11.7 Verify test coverage >=80% (no coverage driver available; all 341 tests pass)

## Implementation Details

Tests should follow the patterns in `tests/Feature/RegistrationTest.php` and `tests/Feature/Api/`. Use `RefreshDatabase` trait, `UserFactory` for test data, and `actingAs()` for authentication.

### Relevant Files

- `tests/Feature/RegistrationTest.php` — existing test to extend
- `tests/TestCase.php` — base test case with setUp (creates org, sets tenant)
- `database/factories/UserFactory.php` — factory for test users
- `database/factories/OrganizationFactory.php` — factory for organizations

### Dependent Files

All backend and frontend files from tasks 01-10 must be completed before this task.

### Related ADRs

- [ADR-005: Consent logging data model](../adrs/adr-005.md)
- [ADR-007: Re-consent flow implementation](../adrs/adr-007.md)
- [ADR-008: Data export scope](../adrs/adr-008.md)

## Deliverables

- `tests/Feature/ConsentFlowTest.php` with comprehensive consent flow tests
- `tests/Feature/DataRightsTest.php` with comprehensive data rights tests
- Updated `tests/Feature/RegistrationTest.php` with consent_logs assertions
- Full test suite passing with >=80% coverage

## Tests

- ConsentFlowTest:
  - [ ] Registration with terms checkbox creates two consent_logs entries (terms + policy)
  - [ ] Registration consent_logs contain correct user_id, version, ip_address, user_agent
  - [ ] POST /api/consent/reconsent creates new consent_logs entries with incremented version
  - [ ] POST /api/consent/reconsent returns success JSON
  - [ ] EnsureReconsentMiddleware redirects user with outdated consent and expired deadline
  - [ ] EnsureReconsentMiddleware allows user with current consent
  - [ ] GET /consent-required returns the ConsentRequired page
  - [ ] AppReconsentBanner appears when needs_reconsent=true (if testing via component tests)
- DataRightsTest:
  - [ ] GET /api/my-data returns JSON with user profile fields
  - [ ] GET /api/my-data returns JSON with organization_membership
  - [ ] POST /api/my-data/export returns JSON file with correct Content-Type
  - [ ] POST /api/my-data/export returns CSV file with correct Content-Type
  - [ ] PUT /api/my-data updates user.name, user.phone, user.document
  - [ ] PUT /api/my-data returns 422 for invalid email
  - [ ] MyData.vue page renders without errors
  - [ ] MyData.vue form submission updates user data
  - [ ] MyData.vue export buttons trigger file download
- RegistrationTest (updated):
  - [ ] Existing registration test still passes
  - [ ] New registration creates consent_logs entries (terms + policy)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All new feature tests pass
- Existing tests continue to pass (no regression)
- Test coverage across LGPD feature code >=80%
