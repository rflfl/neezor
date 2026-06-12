---
provider: manual
pr:
round: 1
round_created_at: 2026-06-12T00:55:08Z
status: resolved
file: database/migrations/2026_04_24_023822_create_daily_service_entries_table.php
line: 0
severity: high
author: claude-code
provider_ref:
---

# Issue 003: No DB-level uniqueness on `daily_service_entries.appointment_id`

## Review Comment

The 1:1 invariant between `Appointment` and `DailyServiceEntry` (PRD F6) is enforced only on the `appointments.daily_service_entry_id` side via `appointments_daily_service_entry_id_unique` (migration `2026_06_11_212158`). The inverse column `daily_service_entries.appointment_id` has no unique index — it is just a regular FK.

This means two concurrent `POST /api/daily-service-entries` calls with the same `appointment_id` will both succeed:

1. First request creates entry #1, transaction commits, FK on `appointments` is set to #1.
2. Second request creates entry #2, transaction commits, FK on `appointments` is updated to #2.
3. Both entries have `appointment_id` pointing to the same appointment. The unique constraint on the appointment side does not fire because `appointments` is being updated to a different value, not duplicated.

Net result: an appointment can have **multiple** linked launches, and the badge in the Agenda only points to the latest one. The audit trail is corrupted: the original launch is still associated with the appointment, but the appointment's `daily_service_entry_id` points elsewhere. Reconciliation reports that use `count(appointments where status=completed and daily_service_entry_id is not null) / count(appointments where status=completed)` will under-count, since one appointment with two entries is counted as 100% but the second entry is "phantom" in the audit sense.

The existing test `test_unique_constraint_on_appointments_daily_service_entry_id_blocks_duplicate_link` only exercises direct `Appointment::factory()->create()` collisions, not the controller race.

Fix: add a unique index on `daily_service_entries.appointment_id` (nullable to allow avulso entries). Either via the original migration that created `appointment_id` or as an additional migration. Suggested SQL (additive, safe):

```php
Schema::table('daily_service_entries', function (Blueprint $table) {
    $table->unique('appointment_id', 'daily_service_entries_appointment_id_unique');
});
```

In MySQL, unique indexes accept multiple NULLs, so existing avulso rows with `appointment_id IS NULL` are not affected. In SQLite, the same applies (NULL ≠ NULL for unique). Then update the controller to catch `QueryException` and return a friendly 422 ("Já existe um lançamento para este agendamento") instead of a 500.

## Triage

- Decision: `VALID`
- Notes: The `appointment_id` column in `daily_service_entries` has no unique index, so two entries can reference the same appointment. The unique on `appointments.daily_service_entry_id` alone does not prevent this inversion race. Fix: add a unique index on `daily_service_entries.appointment_id` (nullable, so avulso rows are unaffected) and catch `QueryException` in the controller to return a clean 422 instead of 500. Also add a proactive application-level check for duplicate appointment_id before the transaction.
