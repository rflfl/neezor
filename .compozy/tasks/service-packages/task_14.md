---
status: completed
title: Extend Customer.vue with Package Ledger Section
type: frontend
complexity: medium
dependencies:
  - task_09
---

# Extend Customer.vue with Package Ledger Section

## Overview

Add a "Pacotes" section to the existing customer detail page. This section displays the customer's package ledger: all purchases with sessions used/remaining and status. Follow the existing section pattern used for appointments and daily entries in `Customer.vue`.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- Section MUST display only when customer has at least one purchase
- Section MUST show: package name, purchase date, sessions progress bar (used/total), sessions remaining count, status badge (ativo/concluido)
- Progress bar MUST visually show usage: `sessions_used / sessions_total`
- Section MUST be placed in a logical position within the existing Customer.vue layout (e.g., after appointments or before notes)
- Use existing component patterns for badges, progress bars, and section headers
- The ledger data comes from the existing `GET /api/customers/{id}` response extended in task 09 — no new API calls needed
</requirements>

## Subtasks
- [x] 14.1 Read `resources/js/Pages/Customer.vue` to understand existing structure
- [x] 14.2 Identify correct placement for package ledger section
- [x] 14.3 Create package ledger section with progress bars and badges
- [x] 14.4 Handle empty state (no packages)
- [x] 14.5 Write component tests

## Implementation Details

Follow existing section patterns in Customer.vue for layout, styling, and component usage.

### Relevant Files
- `resources/js/Pages/Customer.vue` — page to modify
- `resources/js/Pages/Dashboard.vue` — for progress bar component usage

### Dependent Files
- `app/Http/Controllers/Api/CustomerController.php` — backend extended in task 09

## Deliverables
- Package ledger section added to Customer.vue
- Component tests for ledger display

## Tests
- Unit tests:
  - [ ] Section appears only when customer has purchases
  - [ ] Each purchase shows correct name, date, sessions count
  - [ ] Progress bar shows correct percentage (sessions_used / sessions_total)
  - [ ] Status badge shows "ativo" when sessions_remaining > 0
  - [ ] Status badge shows "concluido" when sessions_remaining = 0
  - [ ] Empty state is handled correctly
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- Package ledger section displays correctly on customer detail page