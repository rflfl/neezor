---
provider: manual
pr:
round: 3
round_created_at: 2026-06-09T16:29:32Z
status: resolved
file: resources/js/Pages/Admin/Tenants/Show.vue
line: 80
severity: medium
author: claude-code
provider_ref:
---

# Issue 007: `Tenants/Show.vue` uses `prompt()` and `alert()` for state-changing actions instead of the imported `ConfirmDestructiveModal`

## Review Comment

`Tenants/Show.vue` imports `ConfirmDestructiveModal` (line 6) and uses it for suspend/reactivate, but uses native `prompt()` and `alert()` for the other four actions:

```ts
// openChangePlanModal (lines 80-89)
function openChangePlanModal() {
  const planId = prompt('Enter plan ID (see Plans page):');
  if (!planId) return;
  const reason = prompt('Enter reason:');
  if (!reason || reason.length < 5) {
    alert('Reason must be at least 5 characters.');
    return;
  }
  performAction('change-plan', { plan_id: parseInt(planId), reason });
}
// openChangeStatusModal (lines 91-103) — same pattern
// openExtendTrialModal (lines 105-117) — same pattern
// handleConfirm (lines 119-127) — uses prompt() for suspend/reactivate reason
```

Problems:

1. **UX inconsistency.** The page already has a `ConfirmDestructiveModal` with proper styling, focus traps, ARIA labels, and dark-mode support. Four out of five actions bypass it.
2. **Native `prompt()` and `alert()` block the JavaScript event loop** and look out of place inside a styled Vue admin console. They are also disabled by default in some browser configurations (Chrome's "block dialogs from this site" feature), which silently breaks the action with no error path.
3. **No validation feedback inline.** Errors are surfaced via `alert('Reason must be at least 5 characters.')` which is jarring and does not highlight the field. The backend's 422 errors are also surfaced via `alert()` in `performAction` (line 140), which loses the per-field error structure that FormRequest returns.
4. **Localization.** All hard-coded strings in `prompt()` / `alert()` are English. The rest of the Neezor UI is pt-BR per the PRD §"UX and accessibility considerations" — "The admin area is in Portuguese (pt-BR)".

The component already shows it is possible to do better: `ConfirmDestructiveModal` provides a styled modal with proper form inputs, and the new `ChangePlanRequest`/`ChangeStatusRequest`/`ExtendTrialRequest` FormRequests have a `min:5|max:250` reason rule that the modal can use for inline validation.

## Suggested fix

Refactor the four modal flows to use a real modal (either extend `ConfirmDestructiveModal` with named slots for custom forms, or create a sibling `TenantActionModal.vue` that captures plan_id/status/days and reason). The modal should:

- Display the action's name and target tenant name.
- Provide a labeled `reason` field with a length counter and inline validation (`min:5`, `max:250`).
- For `changePlan`: provide a `<select>` of available plans, not a numeric `plan_id` textbox. The current prompt forces the operator to look up plan IDs out-of-band, which is poor UX and easy to typo.
- For `changeStatus`: provide a `<select>` of `active`, `trial`, `suspended`.
- For `extendTrial`: provide a `<input type="number" min=1 max=365>` for days.
- On server error (422): display the field-level error in the modal, not via `alert()`.
- Use pt-BR strings (or pass them as Inertia props for translation).

The current `prompt()`/`alert()` shortcuts should be removed entirely.


## Triage

- Decision: `valid`
- Notes: Confirmed. `Tenants/Show.vue` (`resources/js/Pages/Admin/Tenants/Show.vue`) uses native `prompt()` and `alert()` in `openChangePlanModal` (lines 80-89), `openChangeStatusModal` (lines 91-103), `openExtendTrialModal` (lines 105-117), `handleConfirm` (lines 119-127), and the error path of `performAction` (line 140). The page already imports and uses `ConfirmDestructiveModal` for suspend/reactivate (line 6).
- Issues (all accurate):
  1. UX inconsistency — five out of six actions bypass the styled modal.
  2. `prompt()`/`alert()` are blocking, sometimes disabled by the browser, and break dark-mode styling.
  3. No inline validation; errors are surfaced via `alert()`.
  4. Strings are hard-coded English while the rest of the admin UI is pt-BR (per PRD).
- Fix approach: Create a sibling `TenantActionModal.vue` that captures all the per-action fields (plan select, status select, days input, reason textarea) and the reason length validation (`min:5`, `max:250`). The `Show.vue` component opens it with the appropriate `action` enum and field schema, displays field-level errors from 422 responses inline, and uses pt-BR strings. The existing `ConfirmDestructiveModal` continues to be used for suspend/reactivate (its destructive-only semantics match). All native `prompt()`/`alert()` calls are removed. The controller's FormRequests already enforce validation, so the existing 422 contract is preserved.
