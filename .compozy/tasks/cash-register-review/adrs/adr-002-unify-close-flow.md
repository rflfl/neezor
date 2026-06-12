# ADR-002: Unify the normal and stale close flows

## Status

Accepted

## Date

2026-06-12

## Context

The current API exposes two distinct close paths:
- `PUT /cash-registers/{id}` — the regular close, requires `closing_amount`, accepts any open register regardless of `open_date`.
- `PUT /cash-registers/{id}/close-stale` — the admin-only force-close, requires a `reason` (min 5, max 500 chars), ignores `closing_amount` and records `expected_amount` as the closing amount with `difference_amount = 0`.

The frontend surfaces two different UIs:
- The "Fechar Caixa" modal on `CashRegister.vue` for the current day.
- A separate "Fechar Caixa" modal in `CashRegisterStatusBanner.vue` for the stale case (admin only).

The two paths produce records with different data shapes: normal close records the real `counted_amount` and any `difference_amount`; the stale close assumes the count matches expected and stores a `reason` in a dedicated field. This makes the historical register list inconsistent (some rows have a real difference, some do not) and forces a UI choice the operator did not ask to make.

Combined with ADR-001 (any tenant member may close a stale register), keeping the two paths doubles the code surface and the policy tests, with no user benefit.

## Decision

Collapse the two paths into a single close flow:

- A single `PUT /cash-registers/{id}` endpoint handles all closes, current-day or stale.
- A single modal in the UI handles both cases. When the target register's `open_date` matches the current business day, the modal behaves exactly as today (counted amount, optional note). When the register is stale, the modal adds a visible warning and makes the free-text justification mandatory.
- The dedicated `PUT /cash-registers/{id}/close-stale` endpoint is removed.
- The `close_stale` permission key is removed from the policy; only the regular `close` permission remains.
- The audit log line previously emitted by `closeStale()` is moved into the unified `update()` method and always fires (regardless of stale state) with a `force_close` boolean derived from the register's `open_date` at the time of the request.

## Alternatives Considered

### Alternative 1: Keep two endpoints, just open the second one to attendants

- **Description**: Leave `close-stale` and `close` as separate endpoints. Change the policy so any tenant member can call either. Keep two modals in the UI.
- **Pros**: Clear API semantics (normal close vs force close). Easier to evolve the two flows independently.
- **Cons**: Duplicates UI, policy, and audit code. The audit records end up with different data shapes for what is morally the same action. Operators must choose between two CTAs that are not actually different in user intent (close the drawer).
- **Why rejected**: The semantic distinction is internal bookkeeping, not a user-facing difference. The user's intent in both cases is "I counted the drawer and recorded the result."

### Alternative 2: Two-step approval for non-admin closes

- **Description**: An attendant closing a stale register files a request. An admin approves. The actual close happens at approval time, with the admin's data.
- **Pros**: Keeps admin as the accountability anchor for stale closes specifically.
- **Cons**: Latency, requires a new model, and the previous ADR already decided this is the wrong trade-off for the salon segment.
- **Why rejected**: Superseded by ADR-001's decision to allow any tenant member to close stale directly.

## Consequences

### Positive

- One endpoint, one policy rule, one modal, one audit log line. Code surface is halved.
- All closes produce a uniform record: real `counted_amount`, real `difference_amount`, free-text note.
- The historical register list shows the same fields for every row, simplifying the reports work and the reconciliation workflow.

### Negative

- The endpoint signature does not change, but its behavior becomes more context-dependent (stale = justification required). The validation rules must read the target register to decide. This is a small implementation cost.
- The `force_close` boolean in the audit log is derived state, not a parameter. If the business day rolls over while a close request is in flight, the resulting audit record may differ from what the user was shown in the modal. The audit log captures the truth at close time, which is the correct semantic.

### Risks

- **Risk**: Existing integrations or scripts calling `PUT /cash-registers/{id}/close-stale` will break.
  - **Mitigation**: At MVP scope, the only caller is the in-app `CashRegisterStatusBanner`. A deprecation notice in the API response (handled at the route layer, not in this PRD) can preserve the path for one release. If there are no external consumers, the endpoint is deleted with the new release.

- **Risk**: Removing the `closeStale` policy key changes the authorization surface and could leak old test fixtures.
  - **Mitigation**: Update `tests/Feature/Api/CashRegisterApiTest.php` to exercise the unified endpoint for both fresh and stale cases.

## Implementation Notes

- The close policy becomes `update` only; `closeStale` is removed.
- Validation: `closing_amount` numeric, min 0, required; `closing_note` string, max 500, required when `cashRegister->open_date < businessDay`, optional otherwise.
- The close modal receives the target register as a prop (or fetches it) and toggles the mandatory flag on the note field based on `open_date`.
- The audit log is emitted unconditionally, with `force_close = $register->open_date < businessDay`.
- The `SendCashRegisterClosedSummary` listener is reused unchanged.

## References

- `app/Http/Controllers/Api/CashRegisterController.php` — `update()` (lines 66-113) and `closeStale()` (lines 129-188)
- `app/Policies/CashRegisterPolicy.php`
- `resources/js/Components/CashRegisterStatusBanner.vue` — second close modal (lines 154-192)
- `resources/js/Pages/CashRegister.vue` — primary close modal (lines 270-325)
- `tests/Feature/Api/CashRegisterApiTest.php`
