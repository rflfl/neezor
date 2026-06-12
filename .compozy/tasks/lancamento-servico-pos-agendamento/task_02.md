---
status: completed
title: Update DailyServiceEntry model fillable and casts
type: backend
complexity: low
dependencies:
  - task_01
---

# Task 02: Update DailyServiceEntry model fillable and casts

## Overview

Whitelists the new `original_appointment_price` column on the `DailyServiceEntry` Eloquent model by adding it to the `$fillable` array and `$casts` (so values are returned as strings with 2 decimals, consistent with the existing `gross_amount`, `professional_amount`, and `salon_amount` columns). Without this update, `DailyServiceEntry::create([...])` would silently drop the new field and `original_appointment_price` would never persist.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add `'original_appointment_price'` to the `$fillable` array in `app/Models/DailyServiceEntry.php`
- MUST add a cast entry for `original_appointment_price` to the `$casts` array using `'decimal:2'` (matches the existing `gross_amount` pattern)
- MUST NOT modify any other field of the model (no changes to relations, scopes, or `$dates`)
- MUST NOT introduce new traits or new relations
- The order of entries in `$fillable` and `$casts` SHOULD match the table column order to reduce cognitive friction (place `original_appointment_price` near `gross_amount`)
</requirements>

## Subtasks

- 2.1 Add `'original_appointment_price'` to `$fillable` array (positioned after `'gross_amount'`)
- 2.2 Add `'original_appointment_price' => 'decimal:2'` to `$casts` array
- 2.3 Verify `DailyServiceEntry::create(['original_appointment_price' => 100.00, ...])` persists the value
- 2.4 Verify `$entry->original_appointment_price` returns a formatted string (e.g., `"100.00"`)

## Implementation Details

See TechSpec "Data Models > `DailyServiceEntry` model (updated `$fillable`)" section. The model currently lives at `app/Models/DailyServiceEntry.php` and has 5 existing casts (lines 33-39).

### Relevant Files

- `app/Models/DailyServiceEntry.php` — file to modify

### Dependent Files

- `app/Http/Controllers/Api/DailyServiceEntryController.php` — task_06 persists via `DailyServiceEntry::create([...])`; depends on the field being fillable
- `database/factories/DailyServiceEntryFactory.php` — task_03 adds the field to factory definition; depends on the field existing in `$fillable`

### Related ADRs

- [ADR-006: Coluna `original_appointment_price` para auditoria de divergência](adrs/adr-006.md) — Defines the snapshot semantics; the model must persist and cast the value correctly

## Deliverables

- Updated `app/Models/DailyServiceEntry.php` with new fillable + cast entry
- Unit/smoke test (covered in task_09): `DailyServiceEntry::factory()->create(['original_appointment_price' => 99.99])` persists and round-trips correctly
- No regression in any existing test (regression covered by task_09)

## Tests

- Unit tests:
  - [ ] `DailyServiceEntry::factory()->create(['original_appointment_price' => 99.99])` persists the value in DB
  - [ ] `$entry->original_appointment_price` returns `"99.99"` (formatted by `decimal:2` cast)
  - [ ] `DailyServiceEntry::factory()->create()` without setting `original_appointment_price` produces a row with `null` (nullable column)
  - [ ] `DailyServiceEntry::create(['original_appointment_price' => 100.0, ...other required])` (direct Eloquent, bypassing factory) works (verifies fillable allows the key)
- Integration tests:
  - [ ] Covered by task_09's regression suite
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- `original_appointment_price` is whitelisted in `$fillable` and cast to `decimal:2`
- Eloquent `create` and `update` operations can set/read the field
- No regression in any existing test
