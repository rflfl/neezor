---
provider: manual
pr:
round: 2
round_created_at: 2026-06-05T17:17:39Z
status: resolved
file: app/Http/Requests/StoreCashTransactionRequest.php
line: 14
severity: low
author: claude-code
provider_ref:
---

# Issue 005: StoreCashTransactionRequest requires cash_register_id that the controller overrides

## Review Comment

`app/Http/Requests/StoreCashTransactionRequest.php:14` requires the request
to include a valid `cash_register_id`:

```php
'cash_register_id' => ['required', 'integer', 'exists:cash_registers,id'],
```

But `app/Http/Controllers/Api/CashTransactionController.php:54` overwrites
the value with the authoritative current register:

```php
$validated['cash_register_id'] = $cashRegister->id;
```

The client must send a syntactically valid `cash_register_id` (it must exist
in the `cash_registers` table), but the value is ignored. This is
wasteful and confusing:

1. **Validation cost** — the `exists` rule runs a SELECT on every POST for a
   field whose value is discarded. Cheap, but unnecessary.
2. **Contract confusion** — a client that reads the form request and decides
   to send `cash_register_id: 42` (where 42 is a stale register they own)
   will get a successful response that targets a different register than they
   asked for. The contract says "you posted 42", the response says
   "registered to <current register>". Silent mismatch.
3. **Form contract drift** — the form request, the controller, and the
   service disagree on whose job it is to choose the cash register.

Two clean fixes:

Option A — remove the field from the form request and let the controller
own the choice. The client sends only `type`, `payment_method`, `amount`,
`description`. The controller's `validated()` returns just those fields; the
controller adds `cash_register_id` after the service check. This is the
simpler and more honest contract.

Option B — keep the field but validate that the request's value matches the
service's current register. This makes the client responsible for the
choice but rejects mismatches early. More friction for the client; safer
against a future API consumer that wants explicit control.

The TechSpec says the controller is the single source of truth for the cash
register, so Option A is the right fit. The other form requests that still
require `cash_register_id` (if any) should be updated similarly.

## Triage

- Decision: `VALID`
- Root cause: `StoreCashTransactionRequest` requires `cash_register_id` with `exists` validation, but `CashTransactionController::store()` overrides it with the current open register's ID (line 54).
- Fix approach: Option A — remove `cash_register_id` from the form request validation rules. The controller already determines the correct register. Update all test store payloads to stop sending `cash_register_id`.
