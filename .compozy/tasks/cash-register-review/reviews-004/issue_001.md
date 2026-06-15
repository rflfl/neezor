---
provider: manual
pr:
round: 4
round_created_at: 2026-06-15T17:31:08Z
status: resolved
file: resources/js/Components/CashRegisterStaleCleanupBanner.vue
line: 92
severity: medium
author: claude-code
provider_ref:
---

# Issue 001: Bulk banner's local `staleRegisters` not refreshed after a 422 in the loop

## Review Comment

`CashRegisterStaleCleanupBanner.vue:92` calls `recordFailure(data.cash_register_state)` on a 422, which syncs the GLOBAL composable state (the `useCashRegisterStatus` ref shared by the rest of the SPA). The local `staleRegisters` ref in this component, however, is NOT refreshed. The result is a UX inconsistency:

1. Admin opens the bulk banner with 3 stale registers.
2. Admin submits the bulk close with a shared reason.
3. The loop processes register 1: closes successfully (`completedCount.value++`).
4. The loop processes register 2: 422 (already closed by another admin in another tab, or by an attendant using the stale card on `/caixa`).
5. `recordFailure` updates the global composable to `{ state: 'closed' }` (or to a still-stale register if one remains).
6. The catch block sets the `apiError` / `reasonError` and returns, aborting the loop.
7. The user dismisses the modal.
8. The local `staleRegisters` array STILL contains the already-closed register.
9. The local `hasStale` computed is still `true` (because `staleRegisters.value.length > 0`).
10. The red `CashRegisterStaleCleanupBanner` STILL renders, asking the admin to close a register that is already closed.
11. Meanwhile, the global `CashRegisterStatusBanner` in `AppLayout.vue:146` shows the gray "Caixa fechado" state (because the composable says so).

The two banners are now telling the admin different things about the same register. The admin clicks "Fechar todos" again, the loop re-processes the same already-closed register, and the same 422 happens. The local list never refreshes until the loop completes successfully (line 110) or the component is re-mounted.

Suggested fix: in the 422 catch block at L90-97, after `recordFailure`, call `await fetchStale()` to refresh the local list. The fetch is already a method on the component and uses the same `/cash-registers/stale` endpoint. The user sees the list shrink underneath the modal, which is good UX (the work is being done). On the next loop iteration (or on the next user click), the local list is in sync with the server.

No automated Vue test is added (no Vue test runner); the change is verified by manual smoke test.

## Triage

- Decision: `VALID`
- Root cause: On a 422 in the bulk-close loop, `recordFailure` (L92) syncs the global composable but the local `staleRegisters` ref is not refreshed. After the loop aborts and the user dismisses the modal, the local list still contains the already-closed register, so the red `CashRegisterStaleCleanupBanner` keeps rendering while the global `CashRegisterStatusBanner` shows the opposite state. Two banners disagree about the same register until the next `fetchStale()` is called (component re-mount or successful loop).
- Fix approach: In the 422 catch block, after `recordFailure`, call `await fetchStale()` to refresh the local list. The user sees the list shrink underneath the modal, which is good UX (the work is being done). The next loop iteration (if the user retries) or the next user click (after dismissing) sees an accurate list.
