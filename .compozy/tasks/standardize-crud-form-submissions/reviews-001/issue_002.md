---
provider: manual
pr:
round: 1
round_created_at: 2026-06-04T20:59:16Z
status: resolved
file: resources/js/Pages/Professionals.vue
line: 90
severity: medium
author: claude-code
provider_ref:
---

# Issue 002: Inconsistent `loading` ref management across delete handlers

## Review Comment

The deletion handlers in the 11 refactored pages use two different patterns. Some wrap the request in a `try/finally` that toggles the `loading` ref (so the user-facing UI can reflect the in-flight state). Others use a bare `try/catch` without touching `loading` at all.

Pages that DO use the `loading` ref for delete operations (correct pattern):

- `resources/js/Pages/Customers.vue:95-107` (`deleteCustomer`)
- `resources/js/Pages/Services.vue:97-109` (`deleteService`)
- `resources/js/Pages/Packages.vue:126-138` (`deleteTemplate`)

Pages that DO NOT use the `loading` ref for delete operations (inconsistent):

- `resources/js/Pages/Professionals.vue:90-99` (`deleteProfessional`) — bare try/catch, no `loading` toggle
- `resources/js/Pages/Appointments.vue:204-214` (`deleteAppointment`) — bare try/catch, no `loading` toggle
- `resources/js/Pages/CashTransactions.vue:118-128` (`deleteTransaction`) — bare try/catch, no `loading` toggle
- `resources/js/Pages/DailyEntries.vue:145-155` (`deleteEntry`) — bare try/catch, no `loading` toggle
- `resources/js/Pages/Reports.vue:110-120` (`deleteExpense`) — bare try/catch, no `loading` toggle

The refactor's stated goal (per ADR-002 and the TechSpec § "Implementation Notes" step 11) is to bind `:disabled="loading"` on the submit button while the request is in flight. Deletion currently has no UI affordance to prevent double-clicks on the trash icon, which can cause race conditions and stale UI states. This is a code quality and consistency issue, not a correctness bug — but it should be unified.

Fix: adopt the `loading` ref pattern from `deleteCustomer` in all 8 pages above. The diff for `deleteProfessional` would be:

```ts
async function deleteProfessional(professional: any) {
  if (confirm(`Tem certeza que deseja excluir ${professional.name}?`)) {
    loading.value = true;
    try {
      await api.delete(`/professionals/${professional.id}`);
      fetchProfessionals();
    } catch (e: any) {
      console.error('Erro ao excluir profissional:', e);
    } finally {
      loading.value = false;
    }
  }
}
```

The PRD's success criteria (line 95: "All four CRUD operations working without Inertia errors") only verifies the happy path. This issue is medium-severity because the inconsistency is real but does not cause data loss.

## Triage

- Decision: `VALID` — The 5 listed delete handlers (the issue text says "8 of 11" but the affected list contains 5 files) use a bare `try/catch` without `loading` ref management. This makes the delete operation non-idempotent in the UI (the user can double-click the trash icon and double-delete).
- Note on the count: the issue body says "8 of 11 pages" but only lists 5 files in the bullet list. Fixing the 5 files in the actionable list. (The 3 pages with proper `loading` ref management — Customers, Services, Packages — are not modified, which is correct.)
- Root cause: The 5 delete handlers were not updated to use the `loading` ref pattern that was established for the create/update handlers during the refactor.
- Fix applied: Added `loading.value = true; try { ... } finally { loading.value = false; }` to:
  - `resources/js/Pages/Professionals.vue:90-99` — `deleteProfessional`
  - `resources/js/Pages/Appointments.vue:204-214` — `deleteAppointment`
  - `resources/js/Pages/CashTransactions.vue:118-128` — `deleteTransaction`
  - `resources/js/Pages/DailyEntries.vue:145-155` — `deleteEntry`
  - `resources/js/Pages/Reports.vue:110-120` — `deleteExpense` (will be renamed to `expenseLoading` in Issue 003's split)
- Verified: `npm run build` exits 0 after the change.
