---
provider: manual
pr:
round: 1
round_created_at: 2026-06-12T00:55:08Z
status: resolved
file: app/Http/Controllers/Api/DailyServiceEntryController.php
line: 132
severity: high
author: claude-code
provider_ref:
---

# Issue 002: Appointment FK update happens outside the DB transaction

## Review Comment

In `DailyServiceEntryController::store`, the entry creation and cash-register adjustment are wrapped in `DB::transaction(...)` (lines 115-130), but the subsequent `Appointment::where('id', $entry->appointment_id)->update(['daily_service_entry_id' => $entry->id])` (lines 132-134) is **outside** that transaction. If the transaction commits but the appointment update fails (DB connection blip, lock timeout, unique-constraint race on the appointment's FK, etc.), the system ends up in an inconsistent state:

- `daily_service_entries` row exists with `appointment_id` set.
- The linked `appointments.daily_service_entry_id` is still `null`.
- The "Lançamento gerado" badge never shows; the "Finalizar e Cobrar" button stays available.
- A second POST for the same appointment would silently overwrite the FK on the appointment (last-write-wins) and produce a second entry with the same `appointment_id`.

This breaks the F5/F6 invariants of the feature (PRD: "cada lançamento passa a ter `appointment_id` preenchido, criando uma trilha de auditoria entre agenda e caixa").

Fix: move the appointment update inside the same `DB::transaction` so the appointment FK and the entry are committed atomically. Pattern:

```php
$entry = DB::transaction(function () use ($validated, $professionalAmount, $salonAmount) {
    $entry = DailyServiceEntry::create([...]);
    if ($entry->payment_status === 'paid' && $entry->cash_register_id) {
        $this->adjustCashRegisterExpectedAmount(...);
    }
    if ($entry->appointment_id) {
        Appointment::where('id', $entry->appointment_id)
            ->update(['daily_service_entry_id' => $entry->id]);
    }
    return $entry;
});
```

The structured `Log::info` call can stay outside the transaction (idempotent log emission is fine after commit).

## Triage

- Decision: `VALID`
- Notes: The appointment FK update (`Appointment::where(...)->update(['daily_service_entry_id' => $entry->id])`) at lines 132-134 runs outside the `DB::transaction` closure. If the transaction commits but the subsequent write fails (connection blip, lock timeout, unique constraint race), `daily_service_entries.appointment_id` is set but `appointments.daily_service_entry_id` remains null — breaking the bidirectional link invariant. Fix applied: moved the update inside the `DB::transaction` closure (before `return $entry`). The `Log::info` call stays outside (idempotent, no state mutation). The `$request` closure dependency was not needed — the Appointment query only references `$entry` fields available inside the transaction.
