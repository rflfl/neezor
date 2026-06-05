# Task Memory: task_09.md

## Objective Snapshot
Wire CashRegisterStatusBanner + useCashRegisterStatus composable into CashRegister.vue, DailyEntries.vue, and CashTransactions.vue.

## Important Decisions
- Kept local `cashRegister` ref in all 3 pages as backwards-compat mirror of composable state (instead of replacing all template references).
- For DailyEntries/CashTransactions, `fetchCashRegister()` calls `refresh()` then maps composable state to local ref.
- For CashRegister.vue, `fetchOpenCashRegister()` calls `refresh()` then fetches full register data (entries/transactions) from `/cash-registers/{id}` only when state is 'open'.
- Used `v-if`/`v-else` + `disabled` pattern for create buttons (wrapped in `<span :title>` for tooltip) instead of `:disabled` binding, for cleaner disabled styling with the existing templates.
- Did NOT add `applyOpenChange` calls in DailyEntries/CashTransactions success paths; kept existing `fetchCashRegister()` calls which now call `refresh()` to get state from backend.

## Learnings
- `refresh()` updates the module-level state ref in the composable, so calling it in `fetchCashRegister()`/`fetchOpenCashRegister()` propagates state to all pages in the same tab.
- The `state` from `useCashRegisterStatus()` is a `readonly(ref(...))` — reactive in templates, works with `v-if`, `computed`, etc.
- CashRegister.vue needs the full register data (with dailyServiceEntries + cashTransactions) which comes from `GET /cash-registers/{id}`, not from the composable.

## Files / Surfaces
- resources/js/Pages/CashRegister.vue (modified)
- resources/js/Pages/DailyEntries.vue (modified)
- resources/js/Pages/CashTransactions.vue (modified)

## Errors / Corrections
- None

## Ready for Next Run
- Verify the three PRD flows manually (open+record+close, stale recovery, write-failure banner)
