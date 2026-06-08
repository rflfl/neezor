---
provider: manual
pr:
round: 4
round_created_at: 2026-06-08T14:07:50Z
status: resolved
file: resources/js/Pages/Reports.vue
line: 395
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: Reports.vue modal MultiSelect doesn't bind :error prop

## Review Comment

Commit `c1d89138` (`fix(services): bind :error prop on MultiSelect for field-level validation feedback`) added a `firstError()` helper to `resources/js/lib/utils.ts` (lines 8-12) and bound `:error="firstError(errors, 'category_ids')"` to the modal MultiSelect in `resources/js/Pages/Services.vue:241`:

```vue
<MultiSelect v-model="form.category_ids" :options="serviceCategoryOptions"
             placeholder="Selecione categorias" aria-labelledby="service-category-label"
             :error="firstError(errors, 'category_ids')" />
```

The matching change was NOT applied to `resources/js/Pages/Reports.vue:395`, which renders the expense-modal MultiSelect:

```vue
<MultiSelect v-model="expenseForm.category_ids" :options="expenseCategoryOptions"
             placeholder="Selecione categorias" aria-labelledby="expense-category-label" />
```

The `:error` prop is absent. When the API returns a 422 with `errors.category_ids` (e.g., a cross-tenant category_id), the MultiSelect stays in the normal teal-bordered state — the user has no visual indication that the category field is at fault. The generic error block (lines 405-407) does display the message text, but the MultiSelect's red-border + `aria-invalid="true"` affordance is bypassed.

This is the exact same gap that round 3 issue 004 identified and fixed for Services.vue. The fix should be symmetrical.

**Suggested fix:** add the import and bind the prop in Reports.vue:

```ts
// In <script setup> at line 6, alongside the existing imports
import { firstError } from '@/lib/utils';
```

```vue
<!-- Reports.vue:395 -->
<MultiSelect
  v-model="expenseForm.category_ids"
  :options="expenseCategoryOptions"
  placeholder="Selecione categorias"
  aria-labelledby="expense-category-label"
  :error="firstError(errors, 'category_ids')"
/>
```

The `firstError()` helper already handles both array (`string[]`) and scalar (`string`) error shapes (lines 8-12 of `utils.ts`), matching the existing `errors: ref<Record<string, string[]>>` type. No type changes are needed. This brings Reports.vue in line with the round 3 fix and restores the field-level error affordance on the expense form.

## Triage

- Decision: `VALID`
- Notes: The issue is exactly as described. The `:error` prop was missing from the expense-modal MultiSelect in Reports.vue, while the identical fix was already applied to Services.vue in round 3. The `firstError()` helper already exists in `@/lib/utils`. Fix applied: imported `firstError` and bound `:error="firstError(errors, 'category_ids')"` to the MultiSelect on line 396.
- Pre-existing: `tests/Feature/Api/ExpenseCategoryApiTest.php` has a duplicate `use App\Policies\ExpenseCategoryPolicy;` on lines 11-12 causing PHP fatal error — unrelated to this issue (Vue-only change).
