# ADR-001: Permit attendants to close stale cash registers

## Status

Accepted

## Date

2026-06-12

## Context

Neezor enforces a multi-tenancy rule that an open cash register is required to record paid transactions and to open a new business day. The `CashRegisterStatus` service already models three states (`open`, `closed`, `stale`) where `stale` is any open register whose `open_date` is before the current business day (with a 03:00 rollover).

Today, the only API path to close a stale register is the admin-only `PUT /cash-registers/{id}/close-stale` endpoint, and the only UI affordance is the `CashRegisterStatusBanner`'s "Fechar Caixa" button, which is rendered only when the current user has the `admin` role in their tenant. The main "Fechar Caixa" button on `/caixa` is disabled for stale state, and the global `CashRegisterStaleCleanupBanner` is admin-only.

This creates a daily operational problem: an attendant arriving for the next business day cannot start work. The salon is effectively blocked until an admin opens the app. Admins are not always on-site.

## Decision

Any active member of the tenant (admin or attendant) may close a stale cash register from the UI. The `closeStale` capability is no longer gated by the `admin` role.

The business rules for closing a stale register are identical to closing a register of the current business day, with one additional requirement: a free-text justification is mandatory for any close performed on a stale register, regardless of whether the counted amount matches the expected amount.

## Alternatives Considered

### Alternative 1: Keep admin-only force-close, attendants file a request

- **Description**: Attendants click "Solicitar fechamento" on the stale banner, creating a request record. Admins receive an in-app notification and execute the close.
- **Pros**: Preserves clear accountability. Avoids giving attendants authority over reconciliation.
- **Cons**: Adds latency to a critical start-of-day flow. Requires a new `CashRegisterCloseRequest` model, request/approval endpoints, and a notification surface. Depends on an admin being online, which the original complaint shows is not always the case.
- **Why rejected**: Friction outweighs the accountability gain for a small salon. The audit trail (who closed, when, what was counted, what was the difference, what was the justification) is already sufficient to investigate any dispute.

### Alternative 2: Auto-close stale registers on a schedule

- **Description**: A scheduled job closes any register open for more than N hours, recording `expected_amount` as the closing amount with a system-generated reason.
- **Pros**: Hands-off. Removes the human in the loop entirely.
- **Cons**: Destroys the audit trail of "what was actually in the drawer". The marketplace research (Shopify, Square) treats this as an anti-pattern: the closing count is the most important financial data point of a session, and erasing it loses the reconciliation record.
- **Why rejected**: Loses financial data. Will be considered only after the manual flow is proven.

## Consequences

### Positive

- Attendants can resume work on the next business day without waiting for an admin.
- The existing audit trail (security channel, `closed_by`, `closing_note`, `difference_amount`) is preserved and now applies uniformly.
- Removes a single point of failure (admin availability) from a daily operational flow.

### Negative

- The salon owner must trust attendants to perform an accurate physical count. If an attendant closes with a wrong count, the discrepancy is recorded and visible in the report, but the cash drawer is already "closed" with that number.
- The admin loses exclusive control over reconciliation. The audit log mitigates but does not eliminate this.

### Risks

- **Risk**: Attendant may close stale register with a fabricated or insufficient count to hide shrinkage.
  - **Mitigation**: `closing_note` is mandatory for stale closes and visible in the close-out report. The `difference_amount` is highlighted. A future iteration can add a review screen for admins showing all stale closes performed in the last N days.

- **Risk**: Attendant closes a stale register that should not have been closed (e.g., late transactions still being reconciled by the previous operator).
  - **Mitigation**: The closing is irreversible as before. The justification text creates accountability and is the surface for explaining such cases. The existing `CashRegisterClosed` event fires and is logged, including the actor.

## Implementation Notes

- `CashRegisterPolicy` should be updated so that `close` and `forceClose` allow any tenant member (today only admins).
- The justification requirement lives in the form request validation, conditional on the register's `open_date` being before the current business day.
- The audit log on the security channel must include the actor's user id, the register id, the counted amount, the expected amount, the difference, and the justification text.
- The `CashRegisterStaleCleanupBanner` (global, admin-only) is preserved for the bulk-close workflow, but its close action must work for non-admin users too (the permission check on the endpoint, not the banner, is the source of truth).

## References

- `app/Services/CashRegisterStatus.php` — state machine definition
- `app/Policies/CashRegisterPolicy.php` — current admin-only close authorization
- `app/Http/Controllers/Api/CashRegisterController.php` — `closeStale()` at lines 129-188
- `resources/js/Components/CashRegisterStatusBanner.vue` — current admin-only stale CTA at line 144
