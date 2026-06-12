---
provider: manual
pr:
round: 1
round_created_at: 2026-06-12T00:55:08Z
status: resolved
file: resources/js/Components/Checkout/FinalizeAndChargeModal.vue
line: 186
severity: medium
author: claude-code
provider_ref:
---

# Issue 005: Modal swallows non-validation API errors silently

## Review Comment

In `FinalizeAndChargeModal.vue::submit` (line 186), the catch block only handles two error shapes:

```ts
} catch (e: any) {
  savingAsPending.value = false;
  if (e?.response?.data?.errors) {
    errors.value = e.response.data.errors;
  }
  if (e?.response?.data?.cash_register_state) {
    recordFailure(e.response.data.cash_register_state);
  }
}
```

A 500 (DB error, unhandled exception), network failure (no `response`), 403 (authorization), or 409 (unique-constraint violation if/when added) would land in the catch but produce no user feedback: `loading.value` is reset in `finally`, `errors.value` stays empty, and the modal silently returns to its initial state. The user clicks "Confirmar e Lançar", nothing visible happens, and the launch was never created.

This is a real risk for the F3 case (cash closed 422 is handled, but other 422 cases from the appointment validation — e.g., "Agendamento não está mais concluído" because someone else marked it `cancelled` between modal open and submit — are also generic validation errors that should surface, and they do via `errors.appointment_id`, but the `key` `appointment_id` is not a field on the form, so the inline-error display block at line 405-409 shows it as a raw key, not a user-friendly message).

Fixes (both worth doing):

1. Add a generic error banner above the form when the catch block can't classify the error. E.g.:

   ```ts
   } catch (e: any) {
     savingAsPending.value = false;
     if (e?.response?.data?.errors) {
       errors.value = e.response.data.errors;
     } else if (e?.response?.data?.message) {
       errors.value = { _global: [e.response.data.message] };
     } else {
       errors.value = { _global: ['Não foi possível registrar o lançamento. Tente novamente.'] };
     }
     if (e?.response?.data?.cash_register_state) {
       recordFailure(e.response.data.cash_register_state);
     }
   }
   ```

2. Map `appointment_id` errors to the banner area (since there's no form field for it) instead of rendering `appointment_id: [...]` as a raw key.

The error display block at line 405-409 already iterates `errors.value` and renders the first message per key, so wiring `_global` as a key works with minimal template change.

## Triage

- Decision: `valid`
- Notes: Both issues confirmed. (1) Catch block silently swallows 500, network, 403, 409 errors with no user feedback. (2) `appointment_id` validation errors render as raw key since there's no form field.

## Fix

Updated catch block in `submit()` to:
1. Map `appointment_id` errors to `_global` key so they display in the error banner instead of as a raw key.
2. Handle `e.response.data.message` from API as `{ _global: [...] }`.
3. Fallback with generic Portuguese message `'Não foi possível registrar o lançamento. Tente novamente.'` for unclassified errors.
4. Template already iterates `errors` object and renders `error[0]` per key, so `_global` renders cleanly with no template changes.
