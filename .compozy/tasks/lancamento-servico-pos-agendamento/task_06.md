---
status: completed
title: Extend DailyServiceEntryController store with appointment_id validation and atomic expected_amount
type: backend
complexity: medium
dependencies:
  - task_01
  - task_02
  - task_03
---

# Task 06: Extend DailyServiceEntryController store with appointment_id validation and atomic expected_amount

## Overview

Extends `DailyServiceEntryController::store` to (a) accept an optional `appointment_id` in the request body, validated by tenant-scoped `exists` rule and an additional `status=completed` check, (b) snapshot the appointment's `service_price` into `original_appointment_price`, (c) maintain the new `appointments.daily_service_entry_id` link after successful creation, and (d) wrap the `expected_amount` adjustment in a `DB::transaction` + `lockForUpdate` block to fix the pre-existing race condition (ADR-003). This is the core server-side logic of the feature.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add `'appointment_id' => ['nullable', 'integer', 'exists:appointments,id,organization_id,' . TenantManager::getTenantId()]` to the `$request->validate(...)` array in `store()`
- After `$validated = $request->validate(...)`, MUST look up the appointment (only if `appointment_id` is set) and verify `status === 'completed'`; if not, throw `ValidationException::withMessages(['appointment_id' => ['Apenas agendamentos concluídos podem gerar lançamento.']])`
- When `appointment_id` is valid, MUST set `$validated['original_appointment_price'] = $appointment->service_price`
- MUST add a private helper `adjustCashRegisterExpectedAmount(int $cashRegisterId, string $operation, float $amount): void` to the controller (used here AND in `destroy()` — see task_07)
- MUST wrap the `DailyServiceEntry::create(...)` and the `expected_amount` adjustment in a `DB::transaction` callback
- Inside the transaction, MUST acquire a row lock via `CashRegister::whereKey($cashRegisterId)->where('status', 'open')->lockForUpdate()->first()` before adjusting `expected_amount`
- After successful commit, MUST set `Appointment::where('id', $validated['appointment_id'])->update(['daily_service_entry_id' => $entry->id])` to maintain the link (or equivalent Eloquent)
- MUST NOT change the existing response shape (entry with `customer`, `professional`, `service`, `package_suggestion`); `appointment_id` and `original_appointment_price` are added fields, not breaking changes
- MUST NOT call `Appointment::findOrFail($id)` without the tenant scope — use the validated input (which is already tenant-scoped by the `exists` rule) and re-query with `where('id', ...)->where('organization_id', TenantManager::getTenantId())` for defense in depth
- The `adjustCashRegisterExpectedAmount` helper MUST silently no-op (no exception) if the cash register is not found or not in `status='open'` (e.g., closed mid-transaction)
</requirements>

## Subtasks

- [x] 6.1 Add `appointment_id` to the inline validation array
- [x] 6.2 Add post-validation block that looks up the appointment, checks `status='completed'`, and snapshots `original_appointment_price`
- [x] 6.3 Add private helper `adjustCashRegisterExpectedAmount(int $id, string $operation, float $amount): void` using `DB::transaction` + `lockForUpdate`
- [x] 6.4 Wrap the `create` + `expected_amount` adjustment in a `DB::transaction` block using the new helper
- [x] 6.5 After commit, persist `appointments.daily_service_entry_id` link
- [x] 6.6 (Optional) Add the same `appointment_id` support to `update()` for parity (Phase 2 — out of scope for MVP, leave a `// TODO: Phase 2` comment)
- [x] 6.7 Verify the existing 422 response for "caixa fechado" still works (no regression)
- [x] 6.8 Verify the existing `package_suggestion` logic still runs inside the transaction or after (no regression)

## Implementation Details

See TechSpec "API Endpoints > `POST /api/daily-service-entries` (extended)" and "Core Interfaces" sections. The current controller is at `app/Http/Controllers/Api/DailyServiceEntryController.php:51-120` for `store` and lines 179-194 for `destroy`. The `CashRegisterController::update` (lines 76-97) is the reference pattern for `DB::transaction` + `lockForUpdate`. The new helper is shared with task_07.

### Relevant Files

- `app/Http/Controllers/Api/DailyServiceEntryController.php` — file to modify
- `app/Http/Controllers/Api/CashRegisterController.php:76-97` — reference pattern for `DB::transaction` + `lockForUpdate`
- `app/Models/DailyServiceEntry.php` — model with `appointment()` relation (line 61-64) and updated `$fillable` (task_02)
- `app/Models/Appointment.php` — model with `service_price` field; new `dailyServiceEntry()` relation may be added in task_10
- `app/Services/TenantManager.php` — provides `getTenantId()` for the `exists` rule
- `app/Services/CashRegisterStatus.php` — provides `STATE_OPEN` constant and `current()` method

### Dependent Files

- `tests/Feature/Api/DailyEntryApiTest.php` — task_09 adds ~7 new tests covering the new behavior
- `resources/js/Components/Checkout/FinalizeAndChargeModal.vue` — task_11 consumes the extended endpoint
- `resources/js/Pages/Appointments.vue` — task_12 mounts the modal that calls the extended endpoint

### Related ADRs

- [ADR-002: Validação no endpoint existente (não novo endpoint de checkout)](adrs/adr-002.md) — Mandates the "extend existing endpoint" approach
- [ADR-003: Correção de race condition no ajuste de `expected_amount` via `DB::transaction` + `lockForUpdate`](adrs/adr-003.md) — Mandates the atomic adjustment pattern
- [ADR-006: Coluna `original_appointment_price` para auditoria de divergência](adrs/adr-006.md) — Defines the snapshot semantics

## Deliverables

- Extended `app/Http/Controllers/Api/DailyServiceEntryController.php` with:
  - `appointment_id` validation
  - `original_appointment_price` snapshot
  - `adjustCashRegisterExpectedAmount` private helper
  - `DB::transaction` wrapping create + adjustment
  - `appointments.daily_service_entry_id` link after commit
- All existing tests pass (regression)
- New behavior verified by task_09 tests

## Tests

- Unit tests (covered by task_09):
  - [ ] `POST /api/daily-service-entries` with valid `appointment_id` (status=completed) returns 201 with `appointment_id` and `original_appointment_price` set
  - [ ] `POST` with `appointment_id` where status != completed returns 422 with `errors.appointment_id`
  - [ ] `POST` with `appointment_id` from another tenant returns 422 (caught by `exists:` rule)
  - [ ] `POST` without `appointment_id` returns 201 with `appointment_id=null` and `original_appointment_price=null` (regression)
  - [ ] `POST` with paid + open cash register: `expected_amount` increments atomically (covered by the lockForUpdate test in task_09)
  - [ ] `original_appointment_price` equals `appointment.service_price` at the moment of the request, NOT the `service.price` (defends against drift)
- Integration tests (task_09):
  - [ ] End-to-end: complete an appointment, then `POST` with its `appointment_id`, verify 201 and link
  - [ ] Cross-tenant isolation
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- `POST /api/daily-service-entries` accepts optional `appointment_id` and persists the link
- `original_appointment_price` is snapshotted from the appointment
- `expected_amount` adjustment is atomic (lockForUpdate acquired)
- `appointments.daily_service_entry_id` is updated after commit
- No regression in any existing test
- 422 responses for caixa fechado and invalid appointment status both work
