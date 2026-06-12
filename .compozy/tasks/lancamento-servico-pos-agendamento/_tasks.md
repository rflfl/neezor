# Lançamento de Serviço a partir de Agendamento Concluído — Task List

> **Slug:** `lancamento-servico-pos-agendamento`
> **PRD:** `_prd.md`
> **TechSpec:** `_techspec.md`

## Tasks

| # | Title | Status | Complexity | Dependencies |
|---|-------|--------|------------|--------------|
| 01 | Migration: add `original_appointment_price` to daily_service_entries | completed | low | — |
| 02 | Update DailyServiceEntry model $fillable + casts | completed | low | task_01 |
| 03 | Update DailyServiceEntryFactory (definition + paid/pending states) | completed | low | task_02 |
| 04 | Add AppointmentFactory::completed() state | completed | low | — |
| 05 | Migration: add `daily_service_entry_id` FK to appointments | completed | low | — |
| 06 | Extend DailyServiceEntryController::store: validate appointment_id, persist original_appointment_price, atomic expected_amount | completed | medium | task_01, task_02, task_03 |
| 07 | Wrap DailyServiceEntryController::destroy in DB::transaction + lockForUpdate | completed | medium | task_02 |
| 08 | Add structured log `daily_service_entry.created_from_appointment` | completed | low | task_06 |
| 09 | Backend feature tests (appointment_id validation, original_appointment_price, atomic adjustment, cross-tenant, regression) | completed | medium | task_03, task_04, task_05, task_06, task_07, task_08, task_10 |
| 10 | Eager-load `daily_service_entry_id` in AppointmentController::index | completed | low | task_05 |
| 11 | Create `FinalizeAndChargeModal.vue` standalone component | completed | medium | task_09 |
| 12 | Integrate FinalizeAndChargeModal in Appointments.vue (button, badge, handler, mount) | completed | medium | task_11 |
| 13 | Run full test suite + lint + manual smoke in browser | completed | low | task_12 |
