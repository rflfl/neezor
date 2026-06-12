---
status: completed
title: Update DailyServiceEntryFactory with original_appointment_price and paid/pending states
type: backend
complexity: low
dependencies:
  - task_02
---

# Task 03: Update DailyServiceEntryFactory with original_appointment_price and paid/pending states

## Overview

Extends the `DailyServiceEntryFactory` to (a) include `original_appointment_price` in its `definition()`, (b) add two new named states — `paid()` and `pending()` — that lock `payment_status` and the related dependent fields (`payment_method`, `cash_register_id`), and (c) add a `forCashRegister()` modifier. These additions unblock deterministic test fixtures required by task_09.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add `'original_appointment_price' => null` (or a random float) to `definition()`
- MUST add a `paid()` state that sets `payment_status = 'paid'`, `payment_method = 'pix'`, and `cash_register_id = CashRegister::factory()` (or null with a clear path for the caller to bind)
- MUST add a `pending()` state that sets `payment_status = 'pending'`, `payment_method = null`, and `cash_register_id = null`
- MUST add a `forCashRegister(CashRegister $cr)` modifier that sets `cash_register_id = $cr->id` and `payment_status = 'paid'` (so the test does not need to build the cash register by hand)
- MUST NOT remove the existing `definition()` semantics (random payment_status, etc.) — the new states are additive
- SHOULD follow the existing factory style (no `configure()` magic; the project pattern is plain `definition()` + states)
- The `paid()` and `pending()` states MUST be mutually exclusive in their effect (one is applied at a time, not stacked)
</requirements>

## Subtasks

- 3.1 Add `original_appointment_price` to `definition()` (nullable, random between 30 and 300 to mirror `gross_amount`)
- 3.2 Implement `paid()` state: sets `payment_status='paid'`, `payment_method='pix'`, `cash_register_id=CashRegister::factory()`
- 3.3 Implement `pending()` state: sets `payment_status='pending'`, `payment_method=null`, `cash_register_id=null`
- 3.4 Implement `forCashRegister(CashRegister $cr)` modifier
- 3.5 Verify the factory still produces valid rows (`DailyServiceEntry::factory()->create()` succeeds)
- 3.6 Verify state usage: `DailyServiceEntry::factory()->paid()->create()` has `payment_status='paid'` and a non-null `cash_register_id`
- 3.7 Verify `forCashRegister` works: `$entry = DailyServiceEntry::factory()->forCashRegister($cr)->create(); $entry->cash_register_id === $cr->id`

## Implementation Details

See TechSpec "Testing Approach > Test Data Requirements" section. The factory currently lives at `database/factories/DailyServiceEntryFactory.php` (41 lines). The project has 2 named-state patterns to mirror: `CashRegisterFactory` has `openToday()` and `openYesterday()` (lines 15-29). `ServiceFactory` has `withoutCategory()`.

### Relevant Files

- `database/factories/DailyServiceEntryFactory.php` — file to modify
- `database/factories/CashRegisterFactory.php` — reference for named-state pattern

### Dependent Files

- `tests/Feature/Api/DailyEntryApiTest.php` — task_09 uses the new states in fixtures

### Related ADRs

- [ADR-006: Coluna `original_appointment_price` para auditoria de divergência](adrs/adr-006.md) — Justifies including the field in factory defaults

## Deliverables

- Updated `database/factories/DailyServiceEntryFactory.php` with new field and states
- Existing test suite still passes (regression: default factory still produces valid rows)
- New fixture methods enable atomic, readable tests in task_09

## Tests

- Unit tests:
  - [ ] `DailyServiceEntry::factory()->create()` succeeds and has a `original_appointment_price` (nullable, may be null)
  - [ ] `DailyServiceEntry::factory()->paid()->create()` has `payment_status='paid'`, `payment_method='pix'`, `cash_register_id` non-null
  - [ ] `DailyServiceEntry::factory()->pending()->create()` has `payment_status='pending'`, `payment_method=null`, `cash_register_id=null`
  - [ ] `DailyServiceEntry::factory()->forCashRegister($cr)->create()` has `cash_register_id === $cr->id` and `payment_status='paid'`
- Integration tests:
  - [ ] Covered by task_09's full suite
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- Factory supports the 3 new ergonomic patterns (`paid()`, `pending()`, `forCashRegister()`)
- Default `definition()` is backward-compatible (existing tests using `DailyServiceEntry::factory()->create()` still pass)
- New field `original_appointment_price` is included in defaults
