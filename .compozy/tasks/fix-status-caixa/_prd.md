# PRD: Cash Register Status Consistency Fix

## Overview

Neezor's cash register (caixa) has a status-consistency bug that blocks staff from doing their primary job. The "Lançamentos" and "Caixa > Visão Geral" pages show "Caixa aberto" (cash register open), but when the user records a paid service entry or a cash transaction, the system rejects the action with "Não há caixa aberto" (no open cash register). The UI says "go", the backend says "stop", and the staff member has no way to understand why.

This PRD defines the fix: make the cash register status a single, well-defined concept that the UI and the backend agree on, and give the user enough information to recover when the two views diverge. The fix is not a one-line patch; it is a deliberate tightening of the trust boundary between the UI's "current open register" indicator and the backend's write-time validation, with a clear escape hatch (admin "close stale" action) for the most common drift scenario: an open register left over from a previous business day.

The fix is valuable because:
- Staff lose minutes of productive time every time they hit the "Não há caixa aberto" error mid-service.
- Finance reporting depends on a correct open/closed tally; a hidden open register inflates today's "expected" amount and corrupts the day's report.
- Trust in the product erodes when a "green light" indicator leads to a write failure.

The fix is for staff of a single beauty salon (attendants and the owner/admin), not for end customers.

## Goals

- The cash register status indicator in the UI is always consistent with the backend's view of the open register at the moment of any write.
- Stale open registers (opened on a previous business day) are surfaced explicitly to admins, not hidden behind a "Caixa aberto" banner.
- Staff can self-recover from the most common drift scenarios without a developer intervention.
- Finance reports remain correct: a register that is technically "open" in the database is either legitimately current (and therefore included in today's "expected") or it is flagged for admin review.
- The behavior is auditable: every status transition (open, close, force-close) records who, when, and why.

## User Stories

- As an attendant, I want to see a status indicator that matches the reality of the cash register so that I can trust the system when I record a paid service.
- As an attendant, I want to be told exactly why a write was blocked (with which register the backend actually saw as open) so that I can explain the situation to the customer or escalate to the admin.
- As an owner, I want to be notified when a cash register was left open from a previous business day so that I can close it (with a reason) and restore accurate financial reporting.
- As an owner, I want a single-click "close stale register" action with a required reason so that I can clean up drift in seconds, not minutes.
- As an attendant, I want the "Novo Lançamento" button to be disabled when the cash register is closed, so that I do not fill a form I cannot submit.
- As an attendant, when I open the cash register, I want the UI to immediately reflect the new state on every relevant page (Lançamentos, Caixa, Entradas, Saídas, Sangrias, Suprimentos) so that I do not have to refresh each page manually.

## Core Features

### F1. Single Source of Truth for "the current open cash register"

The product defines "the current open cash register" as a single, deterministic value: the register with `status = open` for the current organization, whose `open_date` is the current business day. If more than one such register exists, the system surfaces the situation to an admin rather than silently picking one.

The product treats any other "open" register (from a previous business day, or from a different organization) as a "stale open" and surfaces it to admins separately. Stale opens are not part of "the current open".

This is a product invariant, not a query. Every UI surface and every write operation must respect it. A single product-level service is the only legitimate way to ask "what is the current open register?".

### F2. Status Indicator Mirrors Backend on Every Relevant Interaction

The status indicator on the Lançamentos, Caixa > Visão Geral, Entradas, Saídas, Sangrias, and Suprimentos pages is re-fetched from the backend on every page mount and on every successful or failed write. The indicator is a non-stale reflection of the backend's current view, not a cached value from page load.

The indicator has three visible states:
- **Open**: a register is open today. The page is fully enabled.
- **Closed**: no register is open today. The "create" actions that require an open register are disabled.
- **Stale**: a register is open from a previous business day. A dedicated banner explains the situation. The "create" actions that require a current open register are disabled. The admin sees a "close stale" action.

### F3. Status Indicator Reflects the Real Reason on Write Failure

When a write (paid service entry, cash transaction, package purchase) is blocked because the backend's view of "open" differs from the UI's, the error response includes the backend's actual current state and the offending register's data. The UI surfaces this in a non-modal banner that names the register (e.g., "Caixa de ontem (15/06) ainda está aberto. Peça ao administrador para fechá-lo.") rather than a generic "No open cash register" toast.

The error banner persists until the user dismisses it or until the underlying state changes. It does not block the page; it sits at the top of the form.

### F4. Admin "Close Stale" Action with Required Reason

An admin can close a stale open register from a dedicated banner on any cash-related page or from the Caixa > Visão Geral page. The action requires a reason (free text, minimum 5 characters). On confirmation, the register is closed with the same audit fields as a normal close (closing time, closing amount snapshot, closing note), plus the admin's reason and the actor's user id.

The action is restricted to users with the `admin` role in the current organization. Attendants see the banner but not the action.

### F5. Disabled "Create" Actions When No Current Open Register Exists

On the Lançamentos, Entradas, Saídas, Sangrias, and Suprimentos pages, the "create" action buttons are disabled (not hidden) when no current open register exists. The buttons have a tooltip that explains why they are disabled and links to the Caixa > Visão Geral page.

This applies only to writes that require an open register (paid service entries, cash transactions, package purchases). Writes that do not require an open register (pending service entries) are unaffected.

### F6. Cross-Page Status Refresh

When the user opens or closes the cash register on the Caixa > Visão Geral page, every other open page in the same browser tab refreshes its status indicator on next interaction. This is achieved by a shared in-memory status store keyed on the current user and organization, updated by every successful open/close call, and read by every page that displays the indicator.

The refresh is in-memory only; it does not require a real-time channel. A full page navigation re-fetches from the backend as the source of truth.

### F7. Data Cleanup for Existing Stale Opens

On the first login of an admin after the release, any register with `status = open` and `open_date < today` is surfaced in a one-time banner that lists each stale register and offers a one-click "close all stale registers" action with a single shared reason. The banner disappears once the admin dismisses it or after the action is taken.

The cleanup is presented, not auto-executed. The admin must confirm.

## User Experience

### Personas

- **Maria, attendant** (primary): opens the cash register in the morning, records 10-30 paid service entries through the day, closes the register at night. Needs the UI to never lie about whether she can record a payment.
- **Joana, owner/admin** (secondary): reviews reports at end of day, occasionally closes the cash register on Maria's behalf if Maria forgot, and reacts to stale-open alerts.

### Primary user flow: open cash register, record paid service, close

1. Maria arrives at the salon. She navigates to "Caixa" and sees "Caixa fechado" with a prominent "Abrir Caixa" button.
2. She clicks "Abrir Caixa", enters the opening amount, and submits. The modal closes; the page now shows the "Caixa aberto" banner with the opening time and amount.
3. Maria navigates to "Lançamentos" to record a paid service. The "Novo Lançamento" button is enabled. The status indicator at the top of the page shows "Caixa aberto".
4. She opens the form, fills it in, selects "Pago", and submits. The entry is saved. The form closes. The list refreshes. The status indicator still shows "Caixa aberto".
5. At the end of the day, Maria returns to "Caixa" and clicks "Fechar Caixa". The closing modal shows the totals. She enters the counted amount and submits. The page now shows "Caixa fechado".

### Recovery flow: stale open from yesterday

1. Maria arrives at the salon. She navigates to "Lançamentos". The status indicator shows "Caixa fechado" (not "Caixa aberto"), and the "Novo Lançamento" button is disabled with a tooltip.
2. A persistent banner at the top of the page reads: "Existe um caixa em aberto de 04/06/2026, aberto às 08:12. Peça ao administrador para fechá-lo." The banner has a "Fechar Caixa" button visible only to admins.
3. Joana (the admin) sees the same banner. She clicks "Fechar Caixa", is prompted to enter a reason ("Esqueci de fechar ontem"), confirms, and the stale register is closed. The banner disappears. The status indicator updates to "Caixa fechado" on the next interaction.
4. Maria can now open a new cash register for today.

### Write-failure flow: backend says "no open" but UI said "open"

1. Maria is on "Lançamentos" with "Caixa aberto" shown.
2. She submits a paid service entry.
3. The write is blocked because the backend, queried at write time, sees no current open register (e.g., a network or cache edge case resolved by the time of the write, or a stale value from a previous tab).
4. The error response includes the backend's actual state. The UI shows a non-modal banner at the top of the form: "Não foi possível salvar: não há caixa aberto hoje. Atualize a página e abra o caixa antes de registrar pagamentos."
5. The status indicator refreshes to "Caixa fechado" (or "Stale", depending on the backend state). The "Novo Lançamento" button is disabled.
6. Maria dismisses the banner, opens the cash register, and retries the entry. The form re-opens with the values she already entered (no data loss).

### UI considerations and accessibility

- The status indicator uses three distinct, color-blind safe colors (green = open, gray = closed, amber = stale) and always pairs color with an icon and a text label.
- The disabled-state tooltip is keyboard-focusable and screen-reader-friendly.
- The "close stale" action's reason field has a visible label, a `minlength` of 5, and an inline error message if the field is empty.
- The error banner is announced to screen readers via `role="status"` and `aria-live="polite"`.

### Onboarding and discoverability

- On the first login of a new attendant, the Caixa > Visão Geral page shows a brief one-paragraph explainer: "O caixa precisa estar aberto para registrar pagamentos. Abra-o no início do dia e feche-o no final." The explainer is dismissible and never reappears.
- The "close stale" action is discoverable from the stale banner, which is the only place it appears. There is no separate admin menu entry for it; the banner is the entry point.

## High-Level Technical Constraints

- The product runs on a multi-tenant architecture where every business table is scoped to the current organization. The cash register status must respect this scope. A "current open" register is unique per organization, not globally.
- The cash register data model uses soft delete; a closed register is preserved for reporting. The product must not treat soft-deleted registers as candidates for the "current open" status.
- The fix must not require a database migration that changes the existing data shape; an additive migration is acceptable. Existing data with multiple "open" registers across days must be handled by the data-cleanup banner, not by an automatic close.
- The fix must be auditable: every status transition (open, close, force-close-stale) must record the actor, timestamp, and reason. This aligns with the security-hardening baseline already in place.
- The fix must not introduce a real-time channel (Laravel Reverb) or any new infrastructure. The status refresh is driven by page interactions and a shared in-memory client store.

## Non-Goals (Out of Scope)

- A real-time (WebSocket / push) status indicator that updates without user interaction. Deferred to a future phase.
- Email or push notifications to admins when a stale open is detected. Deferred.
- A "force close" action for registers that are open today. Only stale opens are in scope for the admin action; today's register is closed through the normal close flow.
- A configurable "business day boundary" per organization (e.g., salons open past midnight). The MVP uses the user's local time zone and a fixed 03:00 boundary; per-organization configuration is a future enhancement.
- A bulk data migration that automatically closes existing stale opens. The data cleanup is a user-confirmed one-time banner, not an automatic action.
- Multi-device or multi-user concurrent open/close. The product assumes a single attendant opens and closes the register per day per organization.
- A new "cash register session" or "shift" abstraction layered on top of the existing `CashRegister` model. The MVP works within the existing model.
- Backwards-incompatible API changes. The existing `GET /api/cash-registers/open` endpoint's response shape evolves (adds a `state` field) but does not break.

## Phased Rollout Plan

### MVP (Phase 1) — Status consistency and write-time truth

- F1: Single source of truth for "the current open cash register" defined and enforced at the data-access layer.
- F2: Status indicator on the relevant pages always mirrors the backend's view on every page mount and every write.
- F3: Write-failure responses include the backend's current state; the UI surfaces a non-modal banner with the actual reason.
- F5: "Create" actions that require an open register are disabled when no current open register exists, with a tooltip.

Success criteria to proceed to Phase 2:
- 100% of integration tests pass for the "open register -> record paid service -> close register" flow.
- 100% of integration tests pass for the "no open register -> attempt to record paid service -> see disabled button and helpful error" flow.
- Zero reports of "Caixa aberto shown but write blocked" for at least 7 consecutive days in production telemetry.
- The new error banner is dismissed within 2 clicks by 80% of users in usability testing.

### Phase 2 — Stale-open surfacing and admin recovery

- F4: Admin "close stale" action with a required reason.
- F6: Cross-page status refresh via a shared in-memory client store.
- F7: One-time data cleanup banner for existing stale opens on first admin login.

Success criteria to proceed to Phase 3:
- 100% of stale opens are reconciled within 24 hours of being detected.
- 90% of admin users can complete the "close stale" action without reading documentation.
- The data cleanup banner is dismissed within one session for 100% of existing admin users.
- Zero data loss incidents related to the "close stale" action in production.

### Phase 3 — Polish and observability

- A small "last refreshed at" timestamp on the status indicator so the user knows how fresh the data is.
- A usage metric that counts how often the error banner appears, broken down by reason, to detect regressions.
- An optional "business day boundary" configuration per organization (default 03:00 local).

Long-term success criteria:
- The cash register status indicator is trusted by 95% of attendants (survey).
- The number of "stale open" registers detected per organization per month trends down toward zero.
- The mean time to recover from a stale-open state is under 60 seconds for an admin.

## Success Metrics

- **Reliability**: zero "Caixa aberto shown but write blocked" incidents in production, measured by the new error banner's appearance count. Target: 0 per week.
- **Recovery time**: mean time from a stale-open alert to a clean state, measured by the audit log. Target: under 60 seconds for admins, under 5 minutes for attendants (escalation to admin).
- **Adoption of admin action**: 100% of detected stale opens are reconciled within 24 hours.
- **Trust signal**: in a quarterly user survey, 95% of attendants answer "I trust the cash register status indicator" with "agree" or "strongly agree".
- **Financial accuracy**: the end-of-day report's "expected" amount matches the actual counted amount (within an acceptable tolerance defined by the salon) for 100% of days in a 30-day window.
- **Data quality**: the number of registers with `status = open` and `open_date < today` in the database, measured at midnight each day, trends to zero within 30 days of release and stays at zero.

## Risks and Mitigations

- **Adoption risk**: attendants may not notice the new disabled-state tooltips and may try to click anyway. Mitigation: the tooltip is shown on hover and on focus, and the disabled button still shows a clear "Open the cash register first" hint.
- **Adoption risk (admin)**: owners may dismiss the data-cleanup banner without acting. Mitigation: the banner persists on every cash-related page until all stale opens are reconciled; it cannot be permanently dismissed while stale opens exist.
- **Competitive risk**: competing POS systems already have well-designed shift/stale-open workflows. Neezor must ship a UX that is at least as good, or risk being seen as unreliable. Mitigation: follow the industry pattern (Square, Toast) for the banner and admin action.
- **Time and resource risk**: the MVP is a meaningful refactor of the status query and a UI refresh on 5 pages. Mitigation: the data-access layer change is the only non-trivial code change; the UI changes are localized to the status indicator and the error banner.
- **Dependency risk on the multi-tenant layer**: the fix depends on the `BelongsToOrganization` global scope working correctly. If a future change bypasses the scope, the status invariant breaks silently. Mitigation: add a regression test that any new query path for "open registers" must go through the central helper; the test fails if a query returns a register from a different organization.
- **Time-zone risk**: the "stale" definition uses the user's local time zone. A register opened at 23:00 may be flagged as stale at 01:00. Mitigation: the MVP uses a 03:00 boundary by default; the Phase 3 enhancement makes the boundary configurable per organization.

## Architecture Decision Records

- [ADR-001: Single Source of Truth for Cash Register Status](adrs/adr-001.md) — Adopt a single product-level definition of "the current open cash register" (status = open, current business day, current organization) and enforce it at the data-access layer; surface stale opens to admins; show the backend's actual state on every write failure.

## Open Questions

- The exact data state of the production database is not yet confirmed. A `SELECT id, status, organization_id, open_date, deleted_at, created_at FROM cash_registers ORDER BY open_date DESC;` against the affected environment is needed to confirm whether the bug is caused by (a) multiple stale opens, (b) a `NULL organization_id` from a pre-v0.3.0 record, (c) a soft-deleted register being incorrectly surfaced, or (d) a session/tenant-scope issue. The MVP design works regardless of which (a-d) is the root cause, but the one-time data migration's cleanup script may need a branch per case.
- Should the "close stale" admin action be available only when the stale register is the ONLY one for that organization, or also when there is a current open register (i.e., the admin wants to close the stale one without touching today's)? The MVP assumes the former for simplicity; the latter is a future enhancement.
- The "current business day" definition uses a 03:00 boundary by default. Is 03:00 the right boundary for the salon's typical operating hours, or should it be configurable from day one? Deferred to Phase 3.
- The audit log of the "close stale" action is a new requirement. Should it reuse the existing `closing_note` field on `CashRegister`, or a new dedicated `force_close_reason` field with a separate audit log? Deferred to TechSpec.
- The disabled-state tooltip on the "create" actions links to the Caixa > Visão Geral page. Is there a case where the user should be deep-linked directly to the "open cash register" modal instead? Deferred to TechSpec.
