---
provider: manual
pr:
round: 1
round_created_at: 2026-06-12T00:55:08Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 18
severity: critical
author: claude-code
provider_ref:
---

# Issue 001: `dailyServiceEntry` eager-load missing in `index` and `show`

## Review Comment

The `Appointment` model (line 59) defines a `dailyServiceEntry(): HasOne` relation, and the Appointments.vue template (lines 451, 485) gates the "Lançamento gerado" badge and the "Finalizar e Cobrar" button on `appointment.dailyServiceEntry`. However, the controller at `index()` (line 18) and `show()` (line 94) only eager-loads `['customer', 'professional', 'service']` — `dailyServiceEntry` is **not** in the `with()` list.

As a result, in the rendered Agenda the badge will never appear (because `appointment.dailyServiceEntry` is `undefined` rather than `null`/the relation), and after a launch is created the "Finalizar e Cobrar" button will keep showing because the condition `!appointment.dailyServiceEntry` is always truthy. The feature is non-functional end-to-end despite the backend writing the FK on the appointment.

This is tracked as task 10 in `_tasks.md` (status: completed) but the controller change is not committed. The supporting tests in `AppointmentApiTest` (`test_index_includes_daily_service_entry_id_field`, `test_index_does_not_n_plus_1_dailyServiceEntry_queries`, etc.) and the eager-load in the controller are missing from the working tree.

Fix:

```php
// index()
$query = Appointment::with(['customer', 'professional', 'service', 'dailyServiceEntry']);

// show()
return $appointment->load(['customer', 'professional', 'service', 'dailyServiceEntry']);
```

Verify with the uncommitted tests in `AppointmentApiTest.php` (which need to be committed alongside).

## Triage

- Decision: `VALID`
- Notes: Controller index() at line 18 and show() at line 94 omit 'dailyServiceEntry' from their with()/load() calls. This causes N+1 queries when the frontend accesses appointment.dailyServiceEntry and makes badge/button gating unreliable compared to eager-loaded data. The Appointment model already defines the dailyServiceEntry HasOne relationship (pending commit). Fix requires adding 'dailyServiceEntry' to both load lists and adding corresponding tests.
