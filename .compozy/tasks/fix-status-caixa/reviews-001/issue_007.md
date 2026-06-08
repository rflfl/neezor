---
provider: manual
pr:
round: 1
round_created_at: 2026-06-05T16:36:26Z
status: resolved
file: app/Http/Controllers/Api/CashTransactionController.php
line: 45
severity: low
author: claude-code
provider_ref:
---

# Issue 007: 422 error key is inconsistent across controllers

## Review Comment

The new 422 `cash_register_state` responses use different `errors` keys
depending on the controller:

- `DailyServiceEntryController` and `ServicePackagePurchaseController` use
  `errors.cash_register` (e.g.,
  `app/Http/Controllers/Api/DailyServiceEntryController.php:59`).
- `CashTransactionController` uses `errors.cash_register_id`
  (e.g., `app/Http/Controllers/Api/CashTransactionController.php:45`).

The front-end `useApi` consumer maps `e.response.data.errors` into a single
`errors` ref and renders the first message keyed by `cash_register` or
`cash_register_id` (whichever the backend returns). When the UI is wired to
expect `cash_register` (as the page does), a 422 from `CashTransaction` will
not surface the message because the key is `cash_register_id`.

Pick one key and apply it consistently. The PRD's "Failure flow" says the UI
should display the error reason, so the front-end renders need a single
contract. Recommend `cash_register` across all four controllers — it matches
the field name on the model and is what the DailyServiceEntry flow already
uses.

## Triage

- Decision: `valid`
- Notes: `CashTransactionController` uses `cash_register_id` as error key (lines 45, 80) while `DailyServiceEntryController`, `ServicePackagePurchaseController`, and `CashRegisterController` all use `cash_register`. The front-end `useApi` consumer maps `errors` and is wired for `cash_register`, so this inconsistency breaks the UI error display. Fix: change both occurrences to `cash_register` and update test assertions.
