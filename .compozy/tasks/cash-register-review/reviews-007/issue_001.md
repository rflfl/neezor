---
provider: manual
pr:
round: 7
round_created_at: 2026-06-15T17:58:35Z
status: resolved
file: resources/js/Pages/CashRegister.vue
line: 116
severity: low
author: claude-code
provider_ref:
---

# Issue 001: `formatDate` wrapper in `CashRegister.vue` is dead code

## Review Comment

`resources/js/Pages/CashRegister.vue:116-118` defines a local `formatDate` wrapper around `formatDateBR`:

```ts
function formatDate(dateStr: string) {
  return formatDateBR(dateStr, { withYear: false, withTime: true });
}
```

The wrapper is never called anywhere in the file. The template (`L237-289`) uses `formatCurrency` 6 times (L239, 243, 247, 263, 277, 288) but `formatDate` 0 times. A grep for `formatDate` in this file returns only the definition.

The wrapper was originally used to render `entry.service_date` in the entries list (L242-253), but the entries list was simplified in earlier rounds (the date and time fields were removed) and the wrapper became orphaned. The function definition is now 3 lines of dead code.

This is a real but minor LOW-severity issue:
1. **Clutter**: the dead function adds visual noise to a 318-line file.
2. **Maintenance hazard**: a future contributor will see `formatDate` defined and may assume it's used somewhere they haven't searched, leading to redundant calls or "fixing" the dead function.
3. **Consistency**: the file's `formatCurrency` wrapper (L112-114) is used; `formatDate` is not. The asymmetry is confusing.

The fix is trivial — delete the 3-line wrapper. If a future iteration needs to render dates in the entries list, the `formatDateBR` helper from `@/lib/format` is directly available (already imported at L8). No need for a local wrapper.

Suggested fix: delete `resources/js/Pages/CashRegister.vue:116-118`. The `formatDateBR` import at L8 stays (other code in the file does not use it, but the import is harmless and the helper is part of the lib/format surface that the file already pulls in).

This is a code-cleanup issue, not a behavioral defect. The codebase works correctly today. The fix is a 3-line deletion.

## Triage

- Decision: `VALID`
- Root cause: `CashRegister.vue:116-118` defines `function formatDate(dateStr) { return formatDateBR(dateStr, { withYear: false, withTime: true }); }`. A grep of the file shows zero call sites. The wrapper was originally used to render `entry.service_date` in the entries list, but the entries list was simplified in earlier rounds and the wrapper became orphaned.
- Fix approach: Delete the 3-line wrapper. The `formatDateBR` import at L8 stays (the lib/format surface is shared with the other files; the import is harmless and a future iteration may need it).
