---
provider: manual
pr:
round: 1
round_created_at: 2026-06-04T20:59:16Z
status: resolved
file: resources/js/Pages/MyData.vue
line: 84
severity: low
author: claude-code
provider_ref:
---

# Issue 006: `MyData.vue` error handling only catches 422, inconsistent with other pages

## Review Comment

`MyData.vue:saveChanges()` (line 76–93) has stricter error handling than the other 10 refactored pages:

```ts
} catch (e: any) {
  if (e.response?.status === 422) {
    errors.value = e.response?.data?.errors || {};
  } else {
    console.error('Failed to save user data:', e);
  }
}
```

All other pages use:

```ts
} catch (e: any) {
  if (e.response?.data?.errors) {
    errors.value = e.response.data.errors;
  } else {
    console.error(/* ... */);
  }
}
```

The difference: `MyData` checks `e.response?.status === 422` (only Laravel validation errors), while the others check `e.response?.data?.errors` (any response that contains an `errors` field). In practice both behave the same for normal Laravel validation errors (which always return 422 with `errors`), but the inconsistency makes the codebase harder to reason about.

Additionally, `MyData.vue` does not use the Portuguese error messages that the other pages use (e.g., "Erro ao salvar cliente:" in `Customers.vue:88`). The English-language message ("Failed to save user data:") is inconsistent with the rest of the codebase, which is entirely in Portuguese.

Fix: align with the standard pattern used across the other 10 pages:

```ts
} catch (e: any) {
  if (e.response?.data?.errors) {
    errors.value = e.response.data.errors;
  } else {
    console.error('Erro ao salvar dados do usuário:', e);
  }
}
```

This is a low-severity code quality issue, not a correctness bug.

## Triage

- Decision: `VALID` — Minor consistency issue. `MyData.vue` had a stricter 422-only check and an English-language error message, inconsistent with the rest of the codebase.
- Root cause: The `MyData.vue` refactor preserved the original error pattern from the previous `useForm`-based implementation rather than aligning with the standard `if (e.response?.data?.errors)` pattern used by the other 10 pages.
- Fix applied: Aligned the error check with the standard pattern and translated the error message to Portuguese.
- File changed: `resources/js/Pages/MyData.vue:84-89`
- Verified: `npm run build` exits 0.
