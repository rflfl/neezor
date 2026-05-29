---
status: completed
title: Packages.vue Admin Page
type: frontend
complexity: high
dependencies:
  - task_06
  - task_07
  - task_08
---

# Packages.vue Admin Page

## Overview

Create the dedicated Vue page for package management in the admin sidebar. The page includes: (1) template CRUD panel (create, edit, activate/inactivate, delete), (2) purchase list showing all sales, (3) sell package modal with customer selection, payment method, and cash register status. Follow the existing page patterns from `Services.vue`.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for API endpoints — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- Page MUST use `AppLayout` with title "Pacotes de Serviços"
- Page MUST include section "Modelos de Pacote" with grid/list of templates showing: name, sessions_quantity, price, price_per_session (computed), is_active badge, edit/delete buttons
- Page MUST include "Vender Pacote" button that opens modal
- Sell modal MUST include: customer selector (search by name/phone), template selector, payment method (cash/card/pix), sell button disabled if no open cash register
- Page MUST include section "Pacotes Vendidos" with table showing: customer name, template name, sessions_total, sessions_used, sessions_remaining, purchase_date, status badge
- Page MUST use `useApi` composable for all API calls
- Page MUST use `useForm` from @inertiajs/vue3 for form handling
- All API responses MUST match the backend response formats defined in TechSpec
</requirements>

## Subtasks
- [x] 13.1 Create `resources/js/Pages/Packages.vue` with AppLayout
- [x] 13.2 Implement template list section with grid layout
- [x] 13.3 Implement template create/edit modal
- [x] 13.4 Implement sell package modal with customer selector
- [x] 13.5 Implement purchase list section
- [x] 13.6 Add package suggestion modals to `resources/js/Pages/Appointments.vue`
- [x] 13.7 Add package suggestion modals to `resources/js/Pages/DailyEntries.vue`
- [x] 13.8 Write component tests

## Implementation Details

Follow the Vue patterns from `Services.vue`. Use the `useApi` composable. For customer search, follow the existing pattern in `Customer.vue` or `Appointments.vue`. See TechSpec "System Architecture" for page structure.

### Relevant Files
- `resources/js/Pages/Services.vue` — Vue page pattern to follow
- `resources/js/composables/useApi.ts` — API composable
- `resources/js/Layouts/AppLayout.vue` — layout being used
- `resources/js/Pages/Appointments.vue` — to add package suggestion modal
- `resources/js/Pages/DailyEntries.vue` — to add package suggestion modal

### Dependent Files
- `app/Http/Controllers/Api/ServicePackageTemplateController.php` — backend being consumed (task 06)
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php` — backend being consumed (task 07)

## Deliverables
- Packages.vue with full template and purchase management
- Package suggestion modal in Appointments.vue and DailyEntries.vue
- Component tests for package functionality

## Tests
- Unit tests:
  - [ ] Package template modal opens with correct initial state
  - [ ] Template form validates required fields
  - [ ] Sell package modal validates customer and template selection
  - [ ] Sell button is disabled when no open cash register
  - [ ] Price per session is computed correctly and displayed
- Integration tests:
  - [ ] Create template via modal creates record in API
  - [ ] Edit template via modal updates record
  - [ ] Soft delete template removes from list
  - [ ] Sell package creates purchase and shows in list
  - [ ] Package suggestion appears in appointment response when customer has active package
  - [ ] Confirm package use calls use-package endpoint
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- All CRUD operations work correctly in UI
- Package suggestion integration works in Appointments and DailyEntries