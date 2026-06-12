---
status: completed
title: "Add App\\Support\\PaymentMethod PHP class"
type: backend
complexity: low
dependencies: []
---

# Task 01: Add App\Support\PaymentMethod PHP class

## Overview
Introduces the single source of truth for the payment-method enum set and PT-BR labels, eliminating the duplicated `Rule::in([...])` literals and label maps scattered across form requests, controllers, and Vue files. Implements ADR-003 and unblocks every downstream change that needs to know the allowed set.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST live in `App\Support\PaymentMethod` namespace and be declared `final class`
- MUST expose `ALL` as `['cash','pix','credit','debit','mixed']` and `LABELS` as the matching PT-BR map (`Dinheiro` / `PIX` / `Cartão de Crédito` / `Cartão de Débito` / `Misto`)
- MUST expose `isValid(string $method): bool` and `label(string $method): ?string` static helpers
- MUST be consumed by `Rule::in(PaymentMethod::ALL)` call sites in later tasks (no callers in this task)
- MUST ship with a `PaymentMethodTest` that asserts constants are unique, labels match keys, and both helpers behave as specified
- MUST NOT introduce a native PHP backed enum (rejected per ADR-003)
</requirements>

## Subtasks
- [ ] 1.1 Create `app/Support/PaymentMethod.php` with `final const ALL`, `final const LABELS`, `isValid()`, `label()`
- [ ] 1.2 Write `tests/Unit/Support/PaymentMethodTest.php` (or `tests/Feature/...` per project convention) covering all 6 TechSpec test cases
- [ ] 1.3 Verify the new class is autoloaded (no `composer.json` changes expected — `App\Support\` follows PSR-4)
- [ ] 1.4 Run `php artisan test --filter=PaymentMethodTest` and confirm green

## Implementation Details
See TechSpec "Core Interfaces" section for the exact contract. The class is the PHP-level single source of truth; the SQL enums in `database/migrations/2026_04_24_023822_create_daily_service_entries_table.php:25` and `database/migrations/2026_04_29_203909_create_cash_transactions_table.php:17` remain the storage-level contract and are updated in a later task.

### Relevant Files
- `app/Support/PaymentMethod.php` — new file; the class itself

### Dependent Files
- None in this task. Downstream tasks (03, 04, 06, 08) will depend on this file existing.

### Related ADRs
- [ADR-003: Add a shared `App\Support\PaymentMethod` class as the single source of truth for the payment-method set](../adrs/adr-003.md) — direct implementation
- [ADR-002: Split payment_method.card into credit and debit](../adrs/adr-002.md) — defines the new 5-value set this class encodes

## Deliverables
- `app/Support/PaymentMethod.php` (new)
- `tests/Unit/Support/PaymentMethodTest.php` (new)
- Unit tests with 80%+ coverage **(REQUIRED)**

## Tests
- Unit tests:
  - [ ] `test_all_values_are_unique` — `array_unique(PaymentMethod::ALL)` equals the original array
  - [ ] `test_labels_match_all_keys` — every key in `LABELS` is in `ALL` and vice versa
  - [ ] `test_is_valid_accepts_known_values` — `isValid('cash'|'pix'|'credit'|'debit'|'mixed')` returns `true`
  - [ ] `test_is_valid_rejects_unknown` — `isValid('card'|'bitcoin'|'')` returns `false`
  - [ ] `test_label_returns_pt_br_for_known_values` — `label('credit')` returns `'Cartão de Crédito'`
  - [ ] `test_label_returns_null_for_unknown` — `label('bitcoin')` returns `null`
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- Test coverage >=80% on `App\Support\PaymentMethod`
- Class is autoloaded without `composer dump-autoload` failures
- No other code is changed in this task
