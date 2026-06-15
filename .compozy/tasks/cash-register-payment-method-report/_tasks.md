# Payment-Method Breakdown in Cash Register Reports — Task List

## Tasks

| # | Title | Status | Complexity | Dependencies |
|---|-------|--------|------------|--------------|
| 01 | Add `App\Support\PaymentMethod` PHP class | completed | low | — |
| 02 | Add TypeScript mirror `resources/js/lib/paymentMethod.ts` | completed | low | — |
| 03 | Refactor PHP validation call sites + add regression coverage | completed | medium | task_01 |
| 04 | Update factories to the new value set | completed | low | task_01 |
| 05 | Update Vue forms to the new 5-line set | completed | medium | task_02 |
| 06 | Add backfill migrations: `card` → `credit` | completed | low | task_01, task_04 |
| 07 | Add DDL migrations: change `ENUM` + composite index | completed | medium | task_06 |
| 08 | Extend `ReportsController` with `payment_methods` aggregation | completed | high | task_01, task_07 |
| 09 | Add "Pagamentos" tab on `Reports.vue` | completed | high | task_02, task_08 |
| 10 | Wire drill-down: `DailyEntries.vue` + `DailyServiceEntryController` filter | completed | medium | task_05, task_07 |
