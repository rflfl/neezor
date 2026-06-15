---
provider: manual
pr:
round: 2
round_created_at: 2026-06-15T17:11:18Z
status: resolved
file: app/Http/Controllers/Api/CashRegisterController.php
line: 100
severity: low
author: claude-code
provider_ref:
---

# Issue 002: 422 `errors.status` key collides with the model's `status` column

## Review Comment

`CashRegisterController.php:100` returns a 422 envelope for "already closed" with an error key named `status`:
```php
return response()->json([
    'message' => 'Caixa já está fechado',
    'errors' => ['status' => ['Caixa já está fechado']],
    'cash_register_state' => CashRegisterStatus::current(),
], 422);
```

`status` is also the name of the column on the `cash_registers` table (and is returned in the response body for every register). A client that reads the 422 response and uses the `errors` keys to decide which field to highlight will treat `status` as a validation error on the request — but `status` is a server-side state field, not a client input. The Vue modal's 422 handler at `CloseCashRegisterModal.vue:77` reads `data?.errors?.closing_note` and `data?.message` but ignores `data?.errors?.status`, so the field key is currently dead weight in the SPA. A future client (e.g., a CLI script, a future Vue iteration, a retry-on-error middleware) that iterates `errors.*` would render the message under the wrong field.

Suggested fix: rename the error key to a more semantic value, e.g. `cash_register` or `state`:
```php
'errors' => ['cash_register' => ['Caixa já está fechado']],
```
Or, since the message is already in `message` and the SPA does not consume this specific key, drop the `errors` key from the 422 envelope and rely on `message` + `cash_register_state`. Either fix is low-risk and removes the future-confusion surface.

## Triage

- Decision: `VALID`
- Root cause: The 422 envelope at `CashRegisterController.php:100` uses the error key `status`, which collides with the `cash_registers.status` column. A future client that iterates `errors.*` to highlight invalid fields will mis-render this server-side state error as a request field error. The current SPA does not consume this specific key, so there is no immediate user-facing bug — only a future-confusion surface.
- Fix approach: Rename the error key from `status` to `cash_register` for semantic clarity. This is a single-line change. The existing tests in `CashRegisterApiTest.php` (e.g., `test_prevents_closing_already_closed_cash_register` at L149-163, `test_prevents_race_condition_double_close` at L186-206) assert on the `message` field, not the `errors` key, so no test updates are required.
