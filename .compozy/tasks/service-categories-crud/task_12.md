---
status: completed
title: ServiceCategories.vue + ExpenseCategories.vue + Inertia web routes
type: frontend
complexity: medium
dependencies:
  - task_02
  - task_05
---

# Task 12: ServiceCategories.vue + ExpenseCategories.vue + Inertia web routes

## Overview
Create the two Inertia pages that list and manage categories, and the corresponding web routes that render them. The pages follow the existing inline-CRUD pattern: a header with a "New" button, a card grid, an inline modal for create/edit, and a delete confirmation that calls the API and refreshes. The legacy "delete when in use" guard surfaces a 422 error inline in the modal.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `resources/js/Pages/ServiceCategories.vue` with a list, a "New" button, a create/edit modal, and a delete handler
- MUST create `resources/js/Pages/ExpenseCategories.vue` with the same shape
- Both pages MUST wrap content in `<AppLayout title="...">` matching the existing app convention
- Both pages MUST use `useApi()` for HTTP calls and follow the `reactive()` + `errors` + `loading` state pattern
- Both pages MUST render the `categories` array as cards (matching the Services/Customers grid style)
- The create/edit modal MUST be an inline `<div v-if="showModal" class="fixed inset-0 z-50 ...">` (matches existing CRUD pages — no Jetstream `DialogModal`)
- The create/edit modal MUST contain a single `<input>` for the name with validation error display
- The delete handler MUST use a `confirm()` dialog that displays the in-use count when present (the API returns 422 with `errors.name[0]` including the count)
- MUST add two new routes in `routes/web.php` inside the auth group:
  - `GET /categorias-servicos` → `name('service-categories')` → `Inertia::render('ServiceCategories')`
  - `GET /categorias-despesas` → `name('expense-categories')` → `Inertia::render('ExpenseCategories')`
- MUST NOT modify any existing route in `routes/web.php`
- MUST follow the import casing convention: `@/Pages/`, `@/Components/`, `@/Layouts/`

</requirements>

## Subtasks
- [ ] 12.1 Create `resources/js/Pages/ServiceCategories.vue` with the script setup, state, fetch, save, and delete functions
- [ ] 12.2 Add the AppLayout-wrapped template with header, grid, and modal
- [ ] 12.3 Add the inline-modal markup with name input and validation error display
- [ ] 12.4 Add the delete confirmation that surfaces the API's 422 message
- [ ] 12.5 Mirror 12.1-12.4 for `resources/js/Pages/ExpenseCategories.vue`
- [ ] 12.6 Add the two new routes in `routes/web.php`
- [ ] 12.7 Run `npm run build` to confirm TypeScript compiles
- [ ] 12.8 Run `npm run check:imports` to confirm import casing
- [ ] 12.9 Manual smoke test in the browser: open `/categorias-servicos`, create a category, edit it, attempt to delete it (verify 422 if linked to a service, 204 otherwise)
- [ ] 12.10 Repeat 12.9 for `/categorias-despesas`

## Implementation Details
See TechSpec "Component Overview" + "User Experience" + "Data Models" sections. The page pattern matches `resources/js/Pages/Services.vue` (255 lines).

### Relevant Files
- `resources/js/Pages/Services.vue` — primary reference; full CRUD page with inline modal
- `resources/js/Pages/Customers.vue` — secondary reference; same pattern, includes a search/filter bar
- `resources/js/Pages/Professionals.vue` — tertiary reference; same pattern
- `resources/js/composables/useApi.ts` — HTTP layer (read-only)
- `resources/js/composables/useNavigation.ts` (task_13) — receives the new entries
- `routes/web.php` — target file; existing route style is `Route::get('/path', fn () => Inertia::render('ComponentName'))->name('english.name')`

### Dependent Files
- `resources/js/composables/useNavigation.ts` (task_13) — receives new entries that link to these pages
- `app/Http/Controllers/Api/ServiceCategoryController.php` (task_05) — backend consumed by the page
- `app/Http/Controllers/Api/ExpenseCategoryController.php` (task_05) — same

### Related ADRs
- [ADR-001: Dedicated Category CRUDs](../adrs/adr-001.md) — Mandates separate pages for each category type

## Deliverables
- `resources/js/Pages/ServiceCategories.vue` (new file)
- `resources/js/Pages/ExpenseCategories.vue` (new file)
- `routes/web.php` updated with the two new routes
- `npm run build` exits 0
- `npm run check:imports` exits 0
- Manual smoke test confirms CRUD flows work in the browser

## Tests
- Unit tests:
  - [ ] N/A — no Vitest setup
- Integration tests:
  - [ ] Manual smoke test (described in 12.9-12.10)
  - [ ] `php artisan route:list --path=categorias` shows the two new routes
- Test coverage target: >=80% (PHPUnit API coverage in task_16)
- All tests must pass

## Success Criteria
- Both pages render correctly with the AppLayout
- CRUD operations work in the browser
- 422 errors surface in the modal
- Routes are registered and accessible
- `npm run build` and `npm run check:imports` exit 0
- No new dependencies
