---
provider: manual
pr:
round: 2
round_created_at: 2026-06-04T21:53:08Z
status: resolved
file: resources/js/Pages/Customers.vue
line: 186
severity: medium
author: claude-code
provider_ref:
---

# Issue 002: Delete buttons lack `:disabled` binding to `loading` ref (UX)

## Review Comment

Round 1 issue 002 added `loading.value = true/false` to the 11 delete handlers, but the trash icon buttons that trigger the delete operations are **not** bound to `:disabled="loading"`. The user can double-click the trash icon and trigger two concurrent delete requests, even though the loading ref is set during the first one.

The 8 affected files and their trash-button line numbers:

- `resources/js/Pages/Customers.vue:186-188` — `<button @click="deleteCustomer(customer)" ...>`
- `resources/js/Pages/Services.vue:177-179` — `<button @click="deleteService(service)" ...>`
- `resources/js/Pages/Packages.vue:288-290` — `<button @click="deleteTemplate(template)" ...>`
- `resources/js/Pages/Professionals.vue:175-177` — `<button @click="deleteProfessional(professional)" ...>`
- `resources/js/Pages/Appointments.vue:409-411` — `<button @click="deleteAppointment(appointment)" ...>`
- `resources/js/Pages/CashTransactions.vue:212-214` — `<button @click="deleteTransaction(transaction)" ...>`
- `resources/js/Pages/DailyEntries.vue:301-303` — `<button @click="deleteEntry(entry)" ...>`
- `resources/js/Pages/Reports.vue:343-345` — `<button @click="deleteExpense(expense)" ...>`

**Note:** `CashRegister.vue` is excluded — it has no delete buttons (only open/close).

**Root cause:** The round 1 fix added the `loading` ref toggle to the handlers but did not wire the UI to consume it for the delete buttons. The submit buttons (for create/update) are correctly bound to `:disabled="loading"` (e.g. Customers.vue:253).

**User impact:** Double-clicking a trash icon triggers two `confirm()` dialogs (the user has to confirm twice), and if both are accepted, two `api.delete()` calls fire concurrently. The backend soft-deletes the record on the first call and returns 404 on the second, which the catch block logs as an error. The user sees one extra confirmation dialog and one error in the console, but no data loss. This is a UX issue, not a correctness bug.

**Fix:** For each of the 8 pages, bind `:disabled="loading"` to the trash button and add a disabled style. The simplest pattern:

```vue
<button
  @click="deleteCustomer(customer)"
  :disabled="loading"
  class="p-2 text-muted hover:text-red-600 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
>
  <PhTrash class="w-5 h-5" />
</button>
```

**Note on alternative patterns:** A more targeted approach would be to use a per-customer `deletingId` ref (or a Set) to track which row is being deleted, and only disable that specific row. But this is more code for a low-severity UX issue. The simpler page-level disable is acceptable for now.

## Triage

- Decision: `VALID` — Round 1 added `loading` ref toggle to delete handlers but did not bind `:disabled="loading"` to the trash buttons, allowing double-click to trigger concurrent delete requests.
- Fix applied (complete): Added `:disabled="loading"` (or `:disabled="expenseLoading"` in Reports.vue, which has the split loading ref per round 1 fix 003) and `disabled:opacity-50 disabled:cursor-not-allowed` classes to the delete button in all 8 files:
  - `resources/js/Pages/Customers.vue:186` (Customers)
  - `resources/js/Pages/Services.vue:177` (Services)
  - `resources/js/Pages/Packages.vue:288` (Packages)
  - `resources/js/Pages/Professionals.vue:175` (Professionals)
  - `resources/js/Pages/Appointments.vue:409` (Appointments)
  - `resources/js/Pages/CashTransactions.vue:212` (CashTransactions)
  - `resources/js/Pages/DailyEntries.vue:301` (DailyEntries)
  - `resources/js/Pages/Reports.vue:343` (Reports — uses `expenseLoading` per round 1 fix 003)
- Note on partial application: the initial automated fix only applied the binding to Customers.vue. The remaining 7 files were then updated manually in the same change set to complete the issue.
- Verified: `npm run build` exits 0.
