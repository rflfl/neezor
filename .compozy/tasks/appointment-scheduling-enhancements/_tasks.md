# Appointment Scheduling Enhancements — Task List

## Tasks

| # | Title | Status | Complexity | Dependencies |
|---|-------|--------|------------|--------------|
| 01 | Add Appointment model relationships, session-number accessors, and `loadSessionNumbers` collection macro | completed | medium | — |
| 02 | Wire `loadSessionNumbers` macro into `AppointmentController::index` and `::show` | completed | low | task_01 |
| 03 | Add `?customer_id=...&active=true` filter to `ServicePackagePurchaseController::index` | completed | low | — |
| 04 | Create `StoreAppointmentSeriesRequest` Form Request and add series-creation branch to `AppointmentController::store` | completed | high | task_03 |
| 05 | Create shared `AppointmentCard.vue` component with `isCompact` prop | completed | medium | — |
| 06 | Use `AppointmentCard` in `Appointments.vue` day view and add `xl:grid-cols-2` layout | completed | medium | task_05 |
| 07 | Replace flat service picker in new-appointment form with category-grouped picker | completed | medium | — |
| 08 | Add "Use a package session" toggle and auto-schedule preview to new-appointment form | completed | high | task_03, task_04, task_07 |
| 09 | Add session-number badge and conflict badge to `AppointmentCard` component | completed | medium | task_02, task_04, task_06 |
| 10 | Run full test suite, Vue import check, and verify no regressions | completed | low | task_01..09 |
