---
provider: manual
pr:
round: 3
round_created_at: 2026-06-08T13:36:19Z
status: resolved
file: resources/js/Pages/Services.vue
line: 218
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: MultiSelect never surfaces `error` prop — invalid `category_ids` is silent

## Review Comment

`MultiSelect.vue` exposes an `error?: string` prop that controls the red-border visual state and renders the error message below the trigger:

```vue
<!-- MultiSelect.vue:172 -->
<p v-if="error" class="mt-1 text-sm text-red-500">{{ error }}</p>
```

Neither consumer binds the prop. When the API returns a 422 with `errors.category_ids`, the form's generic error block displays the message, but the MultiSelect itself stays in the normal teal-bordered state — the user cannot tell which field is at fault.

Affected call sites:

- `resources/js/Pages/Services.vue:216-219`:
  ```vue
  <MultiSelect v-model="form.category_ids" :options="serviceCategoryOptions"
               placeholder="Selecione categorias"
               aria-labelledby="service-category-label" />
  ```
- `resources/js/Pages/Reports.vue:394-396`:
  ```vue
  <MultiSelect v-model="expenseForm.category_ids" :options="expenseCategoryOptions"
               placeholder="Selecione categorias"
               aria-labelledby="expense-category-label" />
  ```

The other text inputs in the same forms (e.g. `form.name` in `Services.vue:213-214`) declare the input but leave the field-level error binding to the generic `errors` block at the bottom of the form, which is the project convention. **The MultiSelect is a special case**: it is a custom component with its own visual error affordance (red border + `aria-invalid="true"`), and the prop exists precisely to drive that affordance. The omission breaks the round 1 issue 005 a11y commitment that the component "matches the existing inline-CRUD aesthetic" — the rest of the inline-CRUD style uses inline field-level errors.

**Suggested fix:** bind `:error` to the first array element of `errors.category_ids` in both consumers. If the API returns string errors instead of arrays, fall back to the raw string. A small helper handles both shapes:

```vue
<!-- Services.vue:218 -->
<MultiSelect
  v-model="form.category_ids"
  :options="serviceCategoryOptions"
  placeholder="Selecione categorias"
  aria-labelledby="service-category-label"
  :error="Array.isArray(errors.category_ids) ? errors.category_ids[0] : errors.category_ids"
/>
```

```vue
<!-- Reports.vue:395 — same pattern with expenseForm/errors -->
```

Or expose a shared helper `firstError(errors, key)` in `resources/js/lib/utils.ts` and use it consistently across all form pages. Either way, the prop is wired and `aria-invalid` flips on validation failure.

## Triage

- Decision: `VALID`
- Root cause: `Services.vue:218` uses `<MultiSelect>` without binding `:error`. The component's `error` prop (line 26 of MultiSelect.vue) drives `aria-invalid`, red border styling, and error message display (line 172), but it defaults to empty string and never receives validation feedback.
- Fix approach: Add a shared helper `firstError(errors, key)` to `resources/js/lib/utils.ts` and bind `:error="firstError(errors, 'category_ids')"` on the MultiSelect in Services.vue. This keeps the pattern reusable and consistent.
