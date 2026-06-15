---
status: completed
title: Update Vue forms to the new 5-line set
type: frontend
complexity: medium
dependencies:
  - task_02
---

# Task 05: Update Vue forms to the new 5-line set

## Overview
Replaces the inline `paymentMethodLabels` maps and the hard-coded `<option>` lists in the four Vue forms that post a `payment_method` value with imports from the new TypeScript mirror `resources/js/lib/paymentMethod.ts`. Splits "Cartão" into "Cartão de Crédito" / "Cartão de Débito" everywhere the user picks a payment method, and aligns the typed string unions with the new 5-value set. This is the front-end half of ADR-002 and the prerequisite for the drill-down wiring in task 10.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST import `PAYMENT_METHODS` / `PAYMENT_METHOD_LABELS` from `@/lib/paymentMethod` in all four Vue files and remove the inline `paymentMethodLabels` maps
- MUST replace the `<option>` lists in each form's payment-method `<select>` with a `v-for` over `PAYMENT_METHODS`
- MUST update the typed string union `'cash' | 'pix' | 'card' | 'mixed'` (in `FinalizeAndChargeModal.vue:82`) to `'cash' | 'pix' | 'credit' | 'debit' | 'mixed'` (use the `PaymentMethod` type from the new module)
- MUST add `'credit'`, `'debit'`, and `'mixed'` to the `<select>` in `Packages.vue:489-497` (currently only has `pix`, `cash`, `card`)
- MUST keep the display rendering (`paymentMethodLabels[entry.payment_method]`) working — the labels are now sourced from the TS mirror
- MUST keep initial form state (`payment_method: 'cash'`) intact; that value is still in the new set
- MUST NOT introduce a new dependency
- MUST NOT add a front-end test runner (per TechSpec testing section; verification is via `npm run check:imports` and manual smoke)
- MUST pass `npm run check:imports` (per AGENTS.md) before the task is considered complete
</requirements>

## Subtasks
- [ ] 5.1 Update `resources/js/Pages/DailyEntries.vue` — replace `paymentMethodLabels` (L45–50) with import from `@/lib/paymentMethod`; rewrite the `<select>` (L446–454) using `v-for="m in PAYMENT_METHODS"`
- [ ] 5.2 Update `resources/js/Pages/CashTransactions.vue` — replace `paymentMethodLabels` (L41–46) with import; rewrite the `<select>` (L277–282) using `v-for`
- [ ] 5.3 Update `resources/js/Components/Checkout/FinalizeAndChargeModal.vue` — replace the typed string union on L82 and `paymentMethodLabels` on L92–97 with imports; rewrite the `<select>` on L397
- [ ] 5.4 Update `resources/js/Pages/Packages.vue` — add `credit`, `debit`, `mixed` options to the `<select>` on L489–497 (replace the hard-coded 3-option list with the same `v-for` pattern)
- [ ] 5.5 Run `npm run check:imports` and confirm the case-sensitive import paths resolve
- [ ] 5.6 Run `composer run test` to confirm the back-end integration tests from task 03 still pass (the Vue forms now post valid new-set values)

## Implementation Details
See TechSpec "Impact Analysis" rows for the four Vue files. The TechSpec build-order step 5 only lists the first two; `FinalizeAndChargeModal.vue` and `Packages.vue` are added here because they currently post `card` and would otherwise start receiving 422 responses once task 03 ships. The `CashRegister.vue:123` and `Appointments.vue:255` display-only references are intentionally out of scope (they do not post, and the data is still a string column).

### Relevant Files
- `resources/js/Pages/DailyEntries.vue` — modify L45–50 and L446–454
- `resources/js/Pages/CashTransactions.vue` — modify L41–46 and L277–282
- `resources/js/Components/Checkout/FinalizeAndChargeModal.vue` — modify L82, L92–97, L397
- `resources/js/Pages/Packages.vue` — modify L489–497 (expand the 3-option list to 5)
- `resources/js/lib/paymentMethod.ts` — imported (created in task 02)

### Dependent Files
- `resources/js/lib/paymentMethod.ts` — must exist (task 02 dependency)
- `tests/Feature/Api/CashTransactionTest.php`, `tests/Feature/Api/DailyEntryApiTest.php` — back-end regression tests from task 03 will exercise the new value set end-to-end through the Vue forms
- `resources/js/Pages/Reports.vue` (task 09) — will import the same TS mirror; no code dependency, but parity is required
- `resources/js/Pages/DailyEntries.vue` (task 10) — same page, additional change for query-param reading

### Related ADRs
- [ADR-002: Split payment_method.card into credit and debit](../adrs/adr-002.md) — drives the option list change
- [ADR-003: Add a shared `App\Support\PaymentMethod` class](../adrs/adr-003.md) — provides the TS mirror

## Deliverables
- 4 Vue files updated to import and use `PAYMENT_METHODS` / `PAYMENT_METHOD_LABELS` from the new TS mirror
- 0 hard-coded `paymentMethodLabels` objects remaining in the four files
- 0 hard-coded `<option value="card">` elements remaining in the four files
- Verification: `npm run check:imports` passes **(REQUIRED)**
- Verification: `composer run test` still green **(REQUIRED)**

## Tests
- Unit tests:
  - [ ] TypeScript compile passes — the typed `PaymentMethod` union covers all 5 values
  - [ ] `PAYMENT_METHODS` is imported and used in each of the 4 forms (visual code review; the project has no front-end test runner)
  - [ ] No `paymentMethodLabels` object literal remains in any of the 4 files (grep for `paymentMethodLabels:` returns 0 hits in the 4 files)
  - [ ] No `<option value="card">` remains in any of the 4 files (grep returns 0 hits)
- Integration tests:
  - [ ] `composer run test` (97 existing tests + the 4 regression tests from task 03) all pass
- Test coverage target: >=80% (front-end coverage is structural; back-end integration coverage is full)
- All tests must pass

## Success Criteria
- All four Vue forms render 5 options in the payment-method `<select>`: Dinheiro, PIX, Cartão de Crédito, Cartão de Débito, Misto
- `npm run check:imports` passes
- `composer run test` passes
- No new npm dependency
- No regression in the existing 97 back-end tests
