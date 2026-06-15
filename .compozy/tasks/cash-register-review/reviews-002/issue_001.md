---
provider: manual
pr:
round: 2
round_created_at: 2026-06-15T17:11:18Z
status: resolved
file: resources/js/Components/CashRegisterStaleCleanupBanner.vue
line: 101
severity: high
author: claude-code
provider_ref:
---

# Issue 001: Bulk banner sets global state to `closed` after every successful iteration

## Review Comment

`CashRegisterStaleCleanupBanner.vue:101` calls `applyOpenChange({ state: 'closed' })` inside the per-register for-loop after every successful close. The bulk banner is admin-only and is used when there are N stale registers (typically 2–10, e.g., the salon was closed for a long weekend). When the loop processes 3 registers:

1. After the first close, `applyOpenChange({ state: 'closed' })` fires. The global `CashRegisterStatusBanner` (mounted in `AppLayout.vue:146`) re-renders to the gray "Caixa fechado" state, even though 2 more registers are still pending in the bulk modal.
2. The user sees the green/amber/gray state on the global banner switch to "closed" while the bulk modal still says "Fechando 1 de 3…".
3. If the user has another tab open or is reading the global banner, the state shown is wrong — it claims the cash register is closed when it is not.
4. When the loop finally finishes and the 3rd register is closed, the call still fires (no harm, but redundant).

The bug was specified in `task_08.md` ("MUST call `applyOpenChange({ state: 'closed' })` after each successful call (matches today's behavior)"). The task plan preserved the original `confirmCloseAll` behavior without considering the side effect on the global banner. The fix is in the implementation: only push the global state to `closed` once, after the last register is processed. The local `staleRegisters` ref in the banner remains the source of truth for the loop; the global composable is the source of truth for OTHER parts of the SPA (the global banner, the `/caixa` page, the dashboards).

Suggested fix: move `applyOpenChange({ state: 'closed' })` out of the for-loop, to the line after the loop completes (around L124, where `fetchStale()` is called). On 422 / 403 / generic errors that abort the loop, do NOT call `applyOpenChange` (the state is genuinely "stale" still, with at least one unclosed register). Optionally, add a guard: if the loop completed all registers, call `applyOpenChange({ state: 'closed' })`; if it was aborted, call `refresh()` from the composable to re-sync the global state with the server.

The corresponding `task_08.md` requirement should be amended to "MUST call `applyOpenChange({ state: 'closed' })` only after the LAST register in the loop closes successfully".

## Triage

- Decision: `VALID`
- Root cause: The per-iteration `applyOpenChange({ state: 'closed' })` call (inside the for-loop, L101) updates the global composable on every successful close, even though the bulk operation has not finished. The global `CashRegisterStatusBanner` in `AppLayout.vue:146` re-renders to the gray "closed" state mid-loop, contradicting the bulk modal's "Fechando 1 de 3…" progress text. The task plan asked for this exact behavior (preserved from the original `confirmCloseAll`), but the side effect on the global banner is a real correctness bug.
- Fix approach: Move `applyOpenChange({ state: 'closed' })` out of the for-loop, to the line after the loop completes successfully. On 422/403/cancel/timeout that aborts the loop, do NOT call `applyOpenChange` (the `recordFailure` call at L107 already pushes the server's `cash_register_state` envelope to the composable on 422; the other abort paths leave stale registers unclosed, so the state remains stale until a manual refresh). Also update `task_08.md` requirement to match. No automated Vue test is added (no Vue test runner); the change is verified by code review and manual smoke test in dev.
