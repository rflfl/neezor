---
status: completed
title: Modify Services.vue form (replace free-text with MultiSelect)
type: frontend
complexity: medium
dependencies:
    - task_07
    - task_11
---

# Task 14: Modify Services.vue form (replace free-text with MultiSelect)

## Overview
Update the service create/edit modal in `resources/js/Pages/Services.vue` to replace the free-text `<input list="categories">` field with the new `<MultiSelect>` component. The form's `form` reactive object gains a `category_ids: number[]` field; the `saveService()` function sends `category_ids` instead of `category`; on mount, the page fetches the list of available categories from `GET /api/service-categories/list/all`.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST modify `resources/js/Pages/Services.vue` to:
  - Replace the `<input v-model="form.category" list="categories">` with `<MultiSelect v-model="form.category_ids" :options="serviceCategoryOptions" placeholder="Selecione categorias" />`
  - Remove the `<datalist id="categories">` block
  - Replace `category: ''` in the form initial state with `category_ids: []`
  - Replace `fetchCategories()` (which called `/api/services/categories`) with a new `fetchServiceCategoryOptions()` that calls `GET /api/service-categories/list/all` and stores the `{id, name}[]` result in `serviceCategoryOptions`
  - Update `saveService()` to send `category_ids` in the body (and not send `category`)
  - Add `import MultiSelect from '@/Components/MultiSelect.vue';` at the top of the file
- MUST NOT change the visual layout of the modal
- MUST NOT change any other field
- MUST NOT break the existing save flow for the other fields (name, duration, price, percentages, active)
- MUST run `npm run check:imports` to confirm `@/Components/` casing is correct (project convention)

</requirements>

## Subtasks
- [ ] 14.1 Open `resources/js/Pages/Services.vue` and identify the current category field, datalist, form initial state, fetch function, and save function
- [ ] 14.2 Add the `MultiSelect` import at the top of the file
- [ ] 14.3 Replace `category: ''` with `category_ids: []` in `initialState` and `form`
- [ ] 14.4 Add a new `const serviceCategoryOptions = ref<{id: number; name: string}[]>([])` declaration
- [ ] 14.5 Add a new `fetchServiceCategoryOptions()` function that calls `GET /api/service-categories/list/all` and populates `serviceCategoryOptions`
- [ ] 14.6 Call `fetchServiceCategoryOptions()` in `onMounted` (alongside the existing `fetchServices()`)
- [ ] 14.7 Remove the `fetchCategories()` function and the `categories` ref (or repurpose it)
- [ ] 14.8 Replace the `<input list="categories">` markup with `<MultiSelect v-model="form.category_ids" :options="serviceCategoryOptions" />`
- [ ] 14.9 Remove the `<datalist id="categories">` block
- [ ] 14.10 Update `saveService()` to send `category_ids` in the request body and not send `category`
- [ ] 14.11 Run `npm run build` to confirm TypeScript compiles
- [ ] 14.12 Run `npm run check:imports` to confirm casing
- [ ] 14.13 Manual smoke test in the browser: open `/servicos`, create a service with 2 categories, verify the list shows the categories; edit the service and verify the categories are pre-selected
- [ ] 14.14 Update or add a test in `tests/Feature/Api/ServiceApiTest.php` (or create one) that asserts the API now expects `category_ids`

## Implementation Details
See TechSpec "Impact Analysis" + "Development Sequencing" → step 15. The `MultiSelect` contract is documented in the "Core Interfaces" section.

### Relevant Files
- `resources/js/Pages/Services.vue` — target file (255 lines)
- `resources/js/Components/MultiSelect.vue` (task_11) — the new component
- `resources/js/composables/useApi.ts` — read-only; `api.get(url)` returns `response.data`
- `app/Http/Controllers/Api/ServiceController.php` (task_07) — backend that accepts `category_ids`
- `app/Http/Controllers/Api/ServiceCategoryController.php` (task_05) — provides `list/all` endpoint

### Dependent Files
- `resources/js/Components/MultiSelect.vue` (task_11) — required import
- `app/Http/Controllers/Api/ServiceController.php` (task_07) — required backend support

### Related ADRs
- [ADR-002: Custom Vue Multi-Select Component](../adrs/adr-002.md) — Justifies the bespoke component used here

## Deliverables
- `resources/js/Pages/Services.vue` updated per the spec
- `npm run build` exits 0
- `npm run check:imports` exits 0
- Manual smoke test confirms create/edit with categories works
- New API test added or updated

## Tests
- Unit tests:
  - [ ] N/A — no Vitest setup
- Integration tests:
  - [ ] Manual smoke test (14.13)
  - [ ] `POST /api/services` with `category_ids: [1, 2]` → 201 (PHPUnit, also in task_07)
  - [ ] `npm run build` exits 0
  - [ ] `npm run check:imports` exits 0
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- The free-text `<input list>` is gone
- The `<MultiSelect>` is rendered and bound correctly
- Creating and editing services with categories works end-to-end
- Existing fields are unchanged
- `npm run build` and `npm run check:imports` exit 0
- No existing tests break
