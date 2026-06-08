---
provider: manual
pr:
round: 2
round_created_at: 2026-06-04T21:53:08Z
status: resolved
file: resources/js/Pages/Appointments.vue
line: 279
severity: low
author: claude-code
provider_ref:
---

# Issue 001: `declinePackageUse` does not clear `pendingCustomerId` (state leak)

## Review Comment

`Appointments.vue:declinePackageUse()` (line 279–284) clears `packageSuggestion.value` and `pendingAppointmentId.value` but **does not** clear `pendingCustomerId.value`:

```ts
function declinePackageUse() {
  packageSuggestion.value = null;
  pendingAppointmentId.value = null;
  fetchAppointments();
  fetchMonthAppointments();
}
```

The same state-leak exists in `DailyEntries.vue:194-199`:

```ts
function declinePackageUse() {
  packageSuggestion.value = null;
  pendingEntryId.value = null;
  fetchEntries();
  fetchCashRegister();
}
```

This was introduced by the round 1 fix 005 (which added `pendingCustomerId` to capture the customer_id at save time). The fix correctly cleared the ref in `confirmPackageUse` (the "Usar 1 sessão" path) but missed the `declinePackageUse` (the "Não, obrigado" path). The resulting state asymmetry is a hygiene issue:

- After `confirmPackageUse` success: all three refs cleared → ✅
- After `confirmPackageUse` failure: none cleared → ❌ (separate concern, pre-existing)
- After `declinePackageUse`: only two refs cleared → ❌ (this issue)

**User impact:** Low. The stale `pendingCustomerId` is never read after decline because the only consumer (`confirmPackageUse`) early-returns on `!packageSuggestion.value`. The practical risk is that a future developer who reads `pendingCustomerId` in a new code path would see stale data.

**Fix:** Add `pendingCustomerId.value = null;` to the `declinePackageUse` function in both files:

```ts
function declinePackageUse() {
  packageSuggestion.value = null;
  pendingAppointmentId.value = null;
  pendingCustomerId.value = null;  // <-- add this
  fetchAppointments();
  fetchMonthAppointments();
}
```

The same change applies to `DailyEntries.vue:194-199` (with `pendingEntryId` and `pendingCustomerId`).

## Triage

- Decision: `valid`
- Notes: `declinePackageUse()` in Appointments.vue (line 279) clears `packageSuggestion` and `pendingAppointmentId` but not `pendingCustomerId`. Same in DailyEntries.vue (line 194). Added `pendingCustomerId.value = null;` to both files. DailyEntries.vue was fixed as well since the issue file explicitly identified the same bug there — same root cause, same fix pattern. Full test suite passes: 353 passed, 4 skipped, 0 failures.
