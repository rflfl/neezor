---
status: completed
title: Update useNavigation.ts (add 2 sidebar entries)
type: frontend
complexity: low
dependencies:
  - task_12
---

# Task 13: Update useNavigation.ts (add 2 sidebar entries)

## Overview
Add two new sidebar entries under the "Cadastros" group in `useNavigation.ts` to link to the new category management pages. Use phosphor-icons (`PhTag` for service categories, `PhReceipt` for expense categories — or any appropriate icon from `@phosphor-icons/vue`).

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST modify `resources/js/composables/useNavigation.ts` to add two new entries under the "Cadastros" group
- The new entries MUST be `{ name: 'Categorias de Serviços', href: '/categorias-servicos', icon: <phosphor icon> }` and `{ name: 'Categorias de Despesas', href: '/categorias-despesas', icon: <phosphor icon> }`
- The icon imports MUST be added at the top of the file alongside the existing imports
- MUST NOT change the existing entries' order (insert the new entries at the END of the "Cadastros" group's `items` array to keep visual stability)
- MUST NOT modify any other group

</requirements>

## Subtasks
- [ ] 13.1 Read `resources/js/composables/useNavigation.ts` and identify the "Cadastros" group's `items` array
- [ ] 13.2 Add the appropriate phosphor-icon imports at the top of the file (e.g., `PhTag` and `PhReceipt` or `PhFolders` and `PhCoins`)
- [ ] 13.3 Append the two new entries at the end of the "Cadastros" group's `items` array
- [ ] 13.4 Run `npm run build` to confirm TypeScript compiles
- [ ] 13.5 Run `npm run check:imports` to confirm import casing
- [ ] 13.6 Manual smoke test: open the app in the browser, verify the two new sidebar entries appear and navigate to the correct pages

## Implementation Details
See TechSpec "User Experience" → "Sidebar navigation" section. The exact grouping (one "Categorias" entry with submenu vs. two flat entries) is a final implementation decision; this task uses the flat-entries approach for simplicity.

### Relevant Files
- `resources/js/composables/useNavigation.ts` — target file; the "Cadastros" group lives in the `groups` array

### Dependent Files
- `resources/js/Pages/ServiceCategories.vue` (task_12) — target of the new sidebar entry
- `resources/js/Pages/ExpenseCategories.vue` (task_12) — target of the new sidebar entry
- `routes/web.php` (task_12) — provides the route names and paths

### Related ADRs
- [ADR-001: Dedicated Category CRUDs](../adrs/adr-001.md) — Mandates the two new pages (and therefore the two new sidebar entries)

## Deliverables
- `useNavigation.ts` updated with the two new entries
- `npm run build` exits 0
- `npm run check:imports` exits 0
- Manual smoke test confirms the sidebar shows the new entries

## Tests
- Unit tests:
  - [ ] N/A — no Vitest setup
- Integration tests:
  - [ ] Manual smoke test (13.6)
- Test coverage target: >=80% (PHPUnit API coverage in task_16)
- All tests must pass

## Success Criteria
- Two new sidebar entries appear under "Cadastros"
- Clicking each navigates to the correct page
- Existing entries are unchanged
- `npm run build` and `npm run check:imports` exit 0
