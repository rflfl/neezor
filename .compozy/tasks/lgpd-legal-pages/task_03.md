---
status: completed
title: "Enable Jetstream Terms Feature + Markdown Placeholders"
type: backend
complexity: low
dependencies:
  - task_02
---

# Task 03: Enable Jetstream Terms Feature + Markdown Placeholders

## Overview

Uncomments the `Features::termsAndPrivacyPolicy()` line in `config/jetstream.php`, replacing the placeholder markdown files with working stubs (pt-BR localized versions via Jetstream's directory convention), and seeds the initial document versions. This activates the registration checkbox, the terms/policy pages, and the Jetstream routes automatically.

<critical>

- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>

- MUST uncomment `Features::termsAndPrivacyPolicy()` in `config/jetstream.php`
- MUST create `resources/markdown/pt-BR/` directory
- MUST create `resources/markdown/pt-BR/terms.md` with a temporary placeholder (to be replaced with actual legal text by legal team)
- MUST create `resources/markdown/pt-BR/policy.md` with a temporary placeholder
- MUST keep the root `resources/markdown/terms.md` and `policy.md` as English fallbacks with the same placeholder content
- MUST run `ConsentSeeder` to seed initial `terms_version = '1.0.0'` and `policy_version = '1.0.0'`
- MUST verify routes `/terms-of-service` and `/privacy-policy` are registered after enabling the feature

</requirements>

## Subtasks

- [x] 03.1 Uncomment `Features::termsAndPrivacyPolicy()` in `config/jetstream.php`
- [x] 03.2 Create `resources/markdown/pt-BR/` directory
- [x] 03.3 Create `resources/markdown/pt-BR/terms.md` with temporary placeholder content
- [x] 03.4 Create `resources/markdown/pt-BR/policy.md` with temporary placeholder content
- [x] 03.5 Update root `resources/markdown/terms.md` and `policy.md` as English fallbacks
- [x] 03.6 Run `php artisan db:seed --class=ConsentSeeder` to seed initial versions
- [x] 03.7 Verify `/terms-of-service` and `/privacy-policy` routes exist via `php artisan route:list`
- [x] 03.8 Verify the registration form shows the terms checkbox (visit `/register` as unauthenticated user)
- [x] 03.9 Write integration test verifying the routes render correctly

## Implementation Details

Jetstream's `localizedMarkdownPath()` searches `resources/markdown/{locale}/` first, then falls back to the root. No controller changes needed — Jetstream handles rendering automatically.

### Relevant Files

- `config/jetstream.php` — feature flags configuration
- `resources/markdown/terms.md` — existing placeholder
- `resources/markdown/policy.md` — existing placeholder
- `vendor/laravel/jetstream/src/JetstreamServiceProvider.php` — shows how localizedMarkdownPath works

### Dependent Files

- `database/seeders/ConsentSeeder.php` — created in task_02, seeds initial versions

### Related ADRs

- [ADR-006: Terms version storage](../adrs/adr-006.md) — initial version seeding

## Deliverables

- [x] `config/jetstream.php` with `Features::termsAndPrivacyPolicy()` uncommented
- [x] `resources/markdown/pt-BR/terms.md` with placeholder content
- [x] `resources/markdown/pt-BR/policy.md` with placeholder content
- [x] Updated root `terms.md` and `policy.md` as English fallbacks
- [x] Initial versions seeded in `config` table
- [x] Integration test verifying routes and markdown rendering

## Tests

- Unit tests:
  - [x] `terms_version = '1.0.0'` exists in config table after seeding
  - [x] `policy_version = '1.0.0'` exists in config table after seeding
- Integration tests:
  - [x] GET `/terms-of-service` returns 200 and renders markdown as HTML
  - [x] GET `/privacy-policy` returns 200 and renders markdown as HTML
  - [x] Registration page shows the terms acceptance checkbox when feature is enabled
  - [x] Clicking terms link opens `/terms-of-service` page
  - [x] Clicking privacy link opens `/privacy-policy` page
- Test coverage target: >=80%
- [x] All tests passing

## Success Criteria

- [x] Routes `/terms-of-service` and `/privacy-policy` are registered and accessible
- [x] Registration form shows mandatory terms checkbox
- [x] Initial version values exist in `config` table
- [x] All tests passing
