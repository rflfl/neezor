---
status: completed
title: "MyData Page + Controller + API Routes"
type: frontend
complexity: medium
dependencies:
  - task_02
---

# Task 10: MyData Page + Controller + API Routes

## Overview

Creates the "Meus Dados" self-service page enabling users to view and correct their personal information (name, phone, document), export their data as JSON or CSV, and access account deletion. This fulfills LGPD Art. 18 data rights (access, correction, portability, erasure) through in-app self-service rather than email requests.

<critical>

- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>

- MUST create `MyDataController` with `show()` (GET /api/my-data), `export()` (POST /api/my-data/export), and `update()` (PUT /api/my-data) methods
- MUST create `MyData.vue` Inertia page with: view mode showing current data, edit form for name/phone/document, "Exportar dados" JSON button, "Exportar dados" CSV button, link to account deletion
- MUST follow existing page patterns (AppLayout, useForm, Tailwind styling, Phosphor icons)
- MUST register API routes in `routes/api.php` with auth middleware
- MUST export user profile data + organization membership as JSON and CSV (see ADR-008 for scope)
- MUST include sidebar navigation link to "Meus Dados" page

</requirements>

## Subtasks

- [ ] 10.1 Create `MyDataController` with show(), update(), export() methods
- [ ] 10.2 Register routes GET /api/my-data, PUT /api/my-data, POST /api/my-data/export in routes/api.php
- [ ] 10.3 Create `resources/js/Pages/MyData.vue` with data view, edit form, export buttons
- [ ] 10.4 Add "Meus Dados" navigation link in AppLayout sidebar
- [ ] 10.5 Write integration tests for all three API endpoints and the page

## Implementation Details

See TechSpec "API Endpoints" section and "ADR-008" for export scope (user profile + organization membership only). The CSV export should stream the response with proper headers.

### Relevant Files

- `app/Http/Controllers/Api/` — directory for API controllers
- `app/Http/Controllers/Api/CustomerController.php` — existing API controller pattern
- `routes/api.php` — where to register new routes
- `resources/js/Pages/Settings.vue` — existing page pattern with edit form
- `resources/js/Layouts/AppLayout.vue` — where to add navigation link
- `resources/js/composables/useApi.js` — existing API composable

### Dependent Files

- `app/Services/LegalService.php` — created in task_02

### Related ADRs

- [ADR-003: Self-service data rights](../adrs/adr-003.md) — defines the self-service approach
- [ADR-008: Data export scope](../adrs/adr-008.md) — defines what data to include in export

## Deliverables

- `app/Http/Controllers/MyDataController.php`
- Routes in `routes/api.php`
- `resources/js/Pages/MyData.vue`
- Modified `AppLayout.vue` with navigation link
- Integration tests for show, update, and export endpoints
- Integration tests for page rendering and form submission

## Tests

- Unit tests:
  - [ ] Export JSON contains user.id, user.name, user.email, user.phone, user.document, user.created_at
  - [ ] Export JSON contains organization_membership with organization_name, role, joined_at
  - [ ] Export CSV contains flat table with user fields as columns
- Integration tests:
  - [ ] GET /api/my-data returns user profile + organization membership as JSON
  - [ ] POST /api/my-data/export streams JSON file with correct Content-Disposition header
  - [ ] POST /api/my-data/export streams CSV file with correct Content-Disposition header
  - [ ] PUT /api/my-data with valid data updates user.name, user.phone, user.document
  - [ ] PUT /api/my-data with invalid data returns 422 with validation errors
  - [ ] MyData page renders current user data correctly
  - [ ] MyData page "Salvar alterações" button submits update form
  - [ ] MyData page "Exportar JSON" button triggers JSON download
  - [ ] MyData page "Exportar CSV" button triggers CSV download
  - [ ] MyData page "Excluir conta" link navigates to Jetstream deletion flow
  - [ ] Navigation link to "Meus Dados" appears in AppLayout sidebar
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All three API endpoints return correct data with proper HTTP status codes
- MyData page renders and allows data correction and export
- Navigation link appears in sidebar
- All tests passing
