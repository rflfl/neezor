---
provider: manual
pr:
round: 1
round_created_at: 2026-06-12T00:55:08Z
status: valid
file: resources/js/Components/Checkout/FinalizeAndChargeModal.vue
line: 144
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: Modal does not refresh cash register state on open

## Review Comment

The PRD F3 specifies the "Jornada alternativa (Caixa fechado)": admin opens the modal, sees the closed-cash banner, clicks "Abrir Caixa" (which opens `/caixa` in a new tab), opens the caixa, then **returns to the Agenda tab and the modal reloads the cash state**. The TechSpec (Open Question 2) acknowledges this is a UX concern but defers full cache invalidation to Phase 2.

The current implementation falls short even of the MVP expectation:

- The modal is mounted with `:cashRegisterState="cashRegisterState"` from `Appointments.vue`, which is `readonly(state)` from the `useCashRegisterStatus` singleton.
- The modal does **not** call `refresh()` (from `useCashRegisterStatus`) in `onMounted` — so the modal's view of the cash state is the parent's snapshot at the time the parent last refreshed.
- `Appointments.vue` only calls `refreshCashRegister()` once, in its own `onMounted`. There is no `window.addEventListener('focus', ...)` or `visibilitychange` listener.

Concrete scenario:
1. Admin opens Agenda at 09:00 (cash closed). `useCashRegisterStatus.state = { state: 'closed' }`.
2. Admin clicks "Finalizar e Cobrar" on a completed appointment. Modal opens showing the closed-cash banner.
3. Admin clicks "Abrir Caixa" → opens `/caixa` in a new tab, opens the caixa, closes the new tab.
4. Admin clicks "Confirmar e Lançar" in the still-open modal → POST 422 (cash is now open but the modal still believes it is closed) → `recordFailure` updates the singleton → modal re-renders with the new state. **Only after the failed submit does the modal reflect reality.**

The user-visible bug: clicking "Confirmar e Lançar" is silently blocked (button is disabled while `isPaidBlockedByCash`) and the user must click "Salvar como Pendente" first, then change to "Pago" — but the status select still shows "Pago" and the form is deadlocked. Actually, re-reading: the submit button is disabled, so the user can't even attempt submit. They have to manually click "Salvar como Pendente" to clear the banner, which is wrong because the caixa is now open.

Fix: in `FinalizeAndChargeModal.vue::onMounted`, call `refresh()` from `useCashRegisterStatus` before focusing the first field, so the modal opens with the latest state. The `useCashRegisterStatus` composable already exposes `refresh()`; the modal just needs to import and call it. Expected 30s cache hit is acceptable for the typical admin flow.

## Triage

- Decision: `VALID`
- Notes: The issue accurately describes a real UX bug: the modal opens with a stale snapshot of the cash register state. The user opens the cash register in a new tab, returns, but the modal still shows the old state (caixa fechado). The fix is to call `refresh()` from `useCashRegisterStatus` in `onMounted`, which fetches `/cash-registers/open` and updates the singleton reactive state. Since the parent (`Appointments.vue`) passes `readonly(state)` as the prop, Vue's reactivity will propagate the update to the modal automatically.

### Fix applied
- Added `refresh` to the import from `@/composables/useCashRegisterStatus`
- Made `onMounted` async and calls `await refresh()` in a try/catch before `nextTick`, matching the pattern used by other pages (e.g., `DailyEntries.vue`)
- If the API call fails, the existing state is kept (silent fallback)
