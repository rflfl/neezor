---
status: completed
title: Refactor PHP validation call sites + add regression coverage
type: backend
complexity: medium
dependencies:
    - task_01
---

# Task 03: Refactor PHP validation call sites + add regression coverage

## Overview
Replaces the four duplicated `Rule::in([...])` literals (and the two `'sometimes|in:...'` string forms) across the Form Requests and the `DailyServiceEntryController` with `Rule::in(PaymentMethod::ALL)`, and updates the one existing test that still uses the legacy `'card'` value. Adds regression coverage asserting the new enum is accepted and the legacy `card` is rejected at the API layer on all four endpoints.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST replace the four PHP validation call sites with `Rule::in(PaymentMethod::ALL)`:
  - `app/Http/Requests/StoreCashTransactionRequest.php` (L19)
  - `app/Http/Requests/UpdateCashTransactionRequest.php` (L19)
  - `app/Http/Requests/StoreServicePackagePurchaseRequest.php` (L20)
  - `app/Http/Controllers/Api/DailyServiceEntryController.php` (L72 and L210 — string form)
- MUST update the one existing test literal `'card'` at `tests/Feature/Api/ServicePackageFormRequestTest.php:167` to `'credit'`
- MUST add regression tests asserting `card` is rejected (HTTP 422) and `credit` / `debit` are accepted on at least the two cash-transaction and the two daily-service-entry paths
- MUST NOT change `app/Http/Controllers/Api/CashTransactionController.php` L28–29 (the index-side filter) — it does not validate the value, it only forwards it; the existing Form Request already gates input
- MUST keep validation messages compatible with the existing PT-BR strings in the Form Requests
- MUST NOT add a new column to the database (the column still allows the old value at this stage; the rejection in the API layer is enforced by `Rule::in` only)
</requirements>

## Subtasks
- [ ] 3.1 Update `StoreCashTransactionRequest.php:19` to use `Rule::in(PaymentMethod::ALL)`
- [ ] 3.2 Update `UpdateCashTransactionRequest.php:19` to use `Rule::in(PaymentMethod::ALL)`
- [ ] 3.3 Update `StoreServicePackagePurchaseRequest.php:20` to use `Rule::in(PaymentMethod::ALL)` and expand the set to include `credit`, `debit`, `mixed` (it currently lacks `mixed`)
- [ ] 3.4 Update `DailyServiceEntryController.php:72` and L210 to use `Rule::in(PaymentMethod::ALL)` (replacing the string `'sometimes|in:cash,pix,card,mixed'`)
- [ ] 3.5 Update `ServicePackageFormRequestTest.php:167` from `'card'` to `'credit'`
- [ ] 3.6 Add regression tests: `test_create_with_payment_method_card_returns_422` and `test_create_with_payment_method_credit_succeeds` for `CashTransactionTest` and `DailyEntryApiTest`
- [ ] 3.7 Run `composer run test` (97 existing + new) and confirm all green

## Implementation Details
See TechSpec "Impact Analysis" and "Build Order" step 3. The validation change is independent of the DB migration (task 07) — the API will reject `'card'` as soon as this task ships, even if the DB column still allows it. This is the intended behaviour: the API is the source of truth, the column change follows. Note that `DailyEntries.vue`, `CashTransactions.vue`, `FinalizeAndChargeModal.vue`, and `Packages.vue` all currently send `'card'` — those are refactored in task 05, not this one. This task ships the API lock-down first; the Vue side follows.

### Relevant Files
- `app/Http/Requests/StoreCashTransactionRequest.php` — modify L19
- `app/Http/Requests/UpdateCashTransactionRequest.php` — modify L19
- `app/Http/Requests/StoreServicePackagePurchaseRequest.php` — modify L20; expand the set (current set is `['cash','card','pix']` — drop `card`, add `credit`/`debit`/`mixed`)
- `app/Http/Controllers/Api/DailyServiceEntryController.php` — modify L72 and L210
- `tests/Feature/Api/ServicePackageFormRequestTest.php` — modify L167
- `tests/Feature/Api/CashTransactionTest.php` — add 2 regression tests
- `tests/Feature/Api/DailyEntryApiTest.php` — add 2 regression tests

### Dependent Files
- `app/Http/Controllers/Api/ReportsController.php` — unchanged; benefits from the constant in a later task (08)
- `database/factories/*` — unchanged; refactored in task 04
- Vue files that currently post `card` (`DailyEntries.vue`, `CashTransactions.vue`, `FinalizeAndChargeModal.vue`, `Packages.vue`) — will start receiving 422 responses once this task ships; task 05 must follow immediately

### Related ADRs
- [ADR-002: Split payment_method.card into credit and debit](../adrs/adr-002.md) — defines the new value set
- [ADR-003: Add a shared `App\Support\PaymentMethod` class](../adrs/adr-003.md) — provides the constant this task consumes

## Deliverables
- 4 PHP source files updated to use `Rule::in(PaymentMethod::ALL)`
- 1 existing test file updated (`ServicePackageFormRequestTest.php:167`)
- 2 new regression tests added in `CashTransactionTest`
- 2 new regression tests added in `DailyEntryApiTest`
- Unit + integration tests with 80%+ coverage **(REQUIRED)**

## Tests
- Unit tests:
  - [ ] `PaymentMethodTest` from task 01 continues to pass
  - [ ] `ServicePackageFormRequestTest::test_store_purchase_request_accepts_valid_data` updated to use `credit` instead of `card` and passes
  - [ ] `ServicePackageFormRequestTest::test_store_purchase_request_rejects_invalid_payment_method` continues to reject `bitcoin`
- Integration tests:
  - [ ] `CashTransactionTest::test_create_with_payment_method_credit_succeeds` — POST with `payment_method: 'credit'` returns 201/200
  - [ ] `CashTransactionTest::test_create_with_payment_method_card_returns_422` — POST with `payment_method: 'card'` returns 422 with a validation error
  - [ ] `DailyEntryApiTest::test_create_with_payment_method_debit_succeeds` — POST with `payment_method: 'debit'` returns 201/200
  - [ ] `DailyEntryApiTest::test_create_with_payment_method_card_returns_422` — POST with `payment_method: 'card'` returns 422
  - [ ] `ServicePackageApiTest` (existing): all 47 literals that use `pix`/`cash` continue to pass; none use `card` after task 03 ships
- Test coverage target: >=80%
- All tests must pass (`composer run test`)

## Success Criteria
- All 97 existing tests + 4 new regression tests pass
- API rejects `card` on all 4 endpoints with HTTP 422
- API accepts `credit`, `debit`, `mixed`, `cash`, `pix` on all 4 endpoints
- No database migration is applied in this task
