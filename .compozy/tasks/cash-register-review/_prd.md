# PRD: Cash Register Lifecycle Review

## Overview

Neezor's cash register ("caixa") is the gate for every paid transaction, daily service entry, and cash movement. The product already models three states for the register — `open` (active for today's business day), `stale` (open from a previous business day), and `closed` — and exposes admin-only tooling for force-closing stale registers. In practice, the salon operator runs into two specific pains:

1. **A stale register is operationally dead.** When the previous day's cash register is still open at the start of a new business day, an attendant cannot start work, and the only path to close it requires an admin to be present and to use a UI affordance that lives behind an admin-only banner. The salon is blocked on a person, not on a process.
2. **The status of the register is reported differently on every page.** The dashboard, the entradas-diárias page, the transações page, and the dedicated `/caixa` page each read the state from a different source and present a different message. A user can see "Caixa aberto" on the dashboard and "Caixa fechado" on the entradas page for the very same register.

This PRD ships a focused fix: any tenant member can close a stale register from the UI with a counted amount and a mandatory justification, and the status of the register is reported consistently across the app from a single source of truth.

The scope is intentionally narrow. Aging-based alerts, blind close, scheduled force-close, manager passcode flow, per-employee accountability, and PDF close-out reports are deferred.

## Goals

- Eliminate the operational block on stale cash registers. Any active tenant member (admin or attendant) can close a stale register from the app, on demand, with the same UX as closing a current-day register.
- Eliminate the status divergence across pages. A single component, a single state model, and a single API endpoint drive the cash register status everywhere in the SPA.
- Preserve the audit trail. Every close — current-day or stale, by an admin or an attendant — produces a uniform record with the real counted amount, the expected amount, the difference, the actor, and a free-text note.
- Ship in a single, well-bounded release with no behavior change for the current-day close flow and no new business rules introduced for the next phase.

## User Stories

### As an attendant arriving for the new business day

- I want to see, on every page, that yesterday's register is still open and from when, so that I know exactly what is blocking me.
- I want a single, prominent action to close yesterday's register with the cash I counted, so that I do not have to wait for an admin to log in.
- I want to record why the register was not closed on time, so that the owner can investigate the gap later if it matters.
- I want to confirm the difference between what the system expected and what I counted, so that I can flag a real shortage or surplus immediately.

### As the salon owner or admin

- I want a single banner telling me the state of the register on every page, so that I stop seeing "Caixa aberto" on the dashboard and "Caixa fechado" on the entradas page at the same time.
- I want every close, by anyone in the team, to be recorded with the counted amount, the difference, the actor, and the justification, so that I can audit the day in one place.
- I want a focused stale-resolution card on the dedicated `/caixa` page when a stale register exists, so that closing it is the only thing in my way, not a side task in a cluttered screen.
- I want the bulk-close tooling for stale registers to remain available to me, so that I can clean up multiple stale registers in one go if needed.

### As a developer or QA engineer

- I want one endpoint to test, one policy rule to assert, and one modal to exercise, so that regressions in this flow are caught by a small, well-targeted test surface.

## Core Features

### F1. Stale close available to any tenant member

Any active member of the tenant can close a cash register that belongs to a previous business day. The close action is the same modal the user already knows from the current-day close, with one additional mandatory field: a free-text justification (5–500 characters).

- The justification is always required when the target register's `open_date` is before the current business day, regardless of whether the counted amount matches the expected amount.
- The justification is recorded as `closing_note` on the cash register and emitted to the security audit channel alongside the actor, the counted amount, the expected amount, the difference, and the `open_date`.
- The salon owner or admin can review the full set of closes in the existing reports surface; no new report is introduced in this release.

### F2. Unified close endpoint and modal

The two existing close paths — `PUT /cash-registers/{id}` and `PUT /cash-registers/{id}/close-stale` — are collapsed into a single endpoint and a single modal.

- The close endpoint accepts a `closing_amount` (numeric, min 0, required) and an optional `closing_note` (string, max 500). The endpoint enforces that the note is required when the target register is stale.
- The close modal in the UI detects whether the target register is stale and shows a visible warning ("Caixa de DD/MM — justificativa obrigatória") when it is. The user enters the counted amount and, for stale registers, a note before submitting.
- The dedicated `close-stale` endpoint is removed. Any client still calling it receives a clear "endpoint not found" response. (The Neezor app is the only known client today.)
- A single audit log line is emitted on every close. The line carries a `force_close` boolean derived from the register's `open_date` at the time of the request, so historical reporting can distinguish the two cases without splitting the data model.

### F3. Global status banner as the single source of truth

The cash register status is rendered by a single component, mounted globally in the app layout, for every authenticated user on every page.

- The banner has three states, identical in copy and color across the app:
  - **Open** (green): "Caixa aberto. Transações serão vinculadas automaticamente."
  - **Stale** (amber): "Existe um caixa em aberto de DD/MM de AAAA às HH:MM. Feche-o para iniciar um novo dia."
  - **Closed** (gray): "Caixa fechado. Abra o caixa para registrar pagamentos."
- The stale banner shows a "Fechar Caixa" call to action for every user (admin and attendant) that opens the unified close modal.
- The bulk-close banner (admin-only) remains a separate global component, providing the multi-register cleanup workflow.
- The inline status indicators previously rendered on `Dashboard.vue`, `DailyEntries.vue`, `CashTransactions.vue`, and `CashRegister.vue` are removed.

### F4. Stale-resolution card on the `/caixa` page

When the global state is `stale` and the user is on the dedicated `/caixa` page, the page shows a focused stale-resolution card directly below the global banner.

- The card displays: the `open_date` and `open_time` of the stale register, the operator who opened it, the `opening_amount`, the current `expected_amount`, and a prominent "Fechar Caixa" button.
- The button opens the unified close modal with the stale register pre-selected. After a successful close, the page transitions to the standard "Nenhum caixa aberto" state, and a new register can be opened.
- The card is the only content rendered on `/caixa` while stale. The full "caixa aberto" view (totals cards, transactions, entries, payment-method summary) is reserved for registers of the current business day.

### F5. Consistent status from the API

The cash register status returned by the API is consistent with the composable used by the frontend.

- `GET /api/dashboard` and `GET /api/reports` use the same state machine that `GET /api/cash-registers/open` already uses, including the business-day boundary at 03:00.
- The dashboard's `open_cash_register` field carries the canonical state (open, stale, or absent) and is consumed by the global banner — pages no longer render their own derived status from this field.

## User Experience

### Onboarding and first contact

No onboarding is required: the global banner appears on the first page the user opens after login. The user reads the state and acts (or not) accordingly.

### Primary flow — attendant closes a stale register

1. The attendant opens Neezor in the morning. The global banner at the top of the dashboard shows an amber "Caixa em aberto de ontem" message with a "Fechar Caixa" button.
2. The attendant clicks "Fechar Caixa". The unified close modal opens, already targeting the stale register. The modal shows a visible warning "Caixa de DD/MM — justificativa obrigatória" and prompts for the counted amount and a justification.
3. The attendant counts the drawer, enters the amount, types a short justification ("aberto ontem à noite, esqueci de fechar"), and submits.
4. The system records the close with the counted amount, the expected amount, the difference, the actor, the justification, and an audit log line. The banner switches to the gray "Caixa fechado" state. The attendant can now open a new register for the day.

### Primary flow — admin closes a stale register with bulk tooling

The admin experience is unchanged. The global bulk-close banner is still available to admins for the rare case of multiple stale registers (e.g., the salon was closed for a long weekend).

### Primary flow — current-day close

The current-day close flow is unchanged. The same modal works, the `closing_note` field is optional, the audit log line is emitted with `force_close = false`, and the user sees no behavioral difference.

### Stale `/caixa` page experience

The user opens `/caixa` while a stale register exists. The global banner is at the top. Below it, the stale-resolution card is centered and contains everything needed to act. The user does not see transactions, entries, or payment-method breakdowns for the stale register — the resolution is the only task on the screen.

### Accessibility and discoverability

- The global banner uses high-contrast color tokens (green/amber/gray with sufficient contrast against the page background) and the state is also conveyed by an icon and a text label, so it is usable in monochrome and by screen readers.
- All call-to-action buttons are reachable by keyboard, with visible focus states.
- The close modal traps focus while open, surfaces errors next to the relevant field, and announces the success state on close.
- The bulk-close banner is announced as an admin-only control by assistive tech (the role distinction is preserved in the UI copy and in the layout region).

## High-Level Technical Constraints

- The system is multi-tenant. All cash register state, queries, audit log lines, and authorization decisions continue to be scoped to the current organization. The new stale-close capability does not relax any tenant boundary.
- The current data model (`cash_registers`, `cash_transactions`, and their relations) is preserved. No new tables or columns are required for the unified close flow. The `closing_note` field, already present, carries the mandatory justification for stale closes.
- The business-day boundary (03:00) implemented in `CashRegisterStatus::currentBusinessDay()` is preserved. "Stale" continues to mean "open from a business day before now."
- The cash register close action remains irreversible. There is no "re-open" path. The new permission scope does not change this.
- The audit log on the security channel continues to capture every close. The `force_close` boolean distinguishes stale closes from current-day closes for downstream audit consumers.

## Non-Goals (Out of Scope)

The following are explicitly excluded from this release. They are candidates for future phases and are noted in the Risks and Mitigations section where relevant.

- Aging-based escalations (12h yellow, 24h red+admin notification) and scheduled jobs that auto-close stale registers.
- Auto-close of stale registers on a schedule. The marketplace research (Shopify, Square) treats silent auto-close as an anti-pattern; the manual flow with audit trail is the default.
- "Blind close" UX (hiding `expected_amount` until the user submits `closing_amount`). The current flow reveals the expected amount up front; this is preserved.
- Manager passcode / PIN prompt for the close action. Trust is based on the audit trail and the tenant membership check.
- Per-employee shift tagging and per-shift close-out reports. Every cash register remains a single open/close pair, with `opened_by` and `closed_by` recorded.
- A new dedicated "sessões de caixa" report. The existing reports surface and the security audit channel are the source of truth for now.
- A mobile-app or push-notification experience for the stale state. This PRD covers the web app only.
- Changes to the multi-tenancy model, the auth model, or the row-level security model.

## Phased Rollout Plan

### MVP (Phase 1)

- Any tenant member can close a stale register from the global banner, the `/caixa` page stale card, or the bulk-close admin banner.
- A single close endpoint and a single close modal handle both stale and current-day closes, with `closing_note` required for stale.
- A single global banner drives the cash register status on every page; inline status indicators on dashboard, entradas, transações, and `/caixa` are removed.
- The dashboard and reports API responses use the canonical state machine.
- A new test set asserts the stale-close flow for non-admin users and the consistency of the status across pages.

**Success criteria to proceed to Phase 2:**
- In the two weeks following rollout, at least 80% of stale-close events are completed by attendants (vs. admins), as observed in the audit log.
- Zero support tickets about "the page says caixa is open but I cannot register a payment" in the same window.
- The audit log shows 100% of stale closes have a non-empty `closing_note`.
- All PHPUnit tests pass; the new tests for non-admin stale close and the global banner state are green.

### Phase 2

- Aging-based escalations: visual badge color changes after 12h, a red state after 24h, and an in-app notification to admins.
- A "sessões de caixa" history view on the `/caixa` page (last N sessions) with the close-out data per row.
- A reviewer-only screen for admins listing stale closes performed in the last N days, with the ability to flag a row for investigation.

**Success criteria to proceed to Phase 3:**
- Aging escalations are visible in the UI and tested manually with a fixture that creates a 36h-old open register.
- The history view renders the last 30 sessions without performance regression on the existing reports endpoint.
- Admin review screen has been used to flag at least three real cases in production, with the flags retrievable for the salon owner.

### Phase 3

- Blind-close UX: hide `expected_amount` from the close modal until the user submits the counted amount, then reveal the difference with a red/green indicator and a mandatory reason when the difference is non-zero.
- PDF close-out report downloadable from the `/caixa` page per session, emailable to the salon owner.
- A nav-bar compact pill ("🟢 Caixa aberto · R$ X") as a complement to (not a replacement of) the global banner.
- Scheduled job to surface (not auto-close) registers open for more than 7 days, with an admin-facing dashboard widget.

**Long-term success criteria:**
- The salon owner can run the business end-to-end (open, transact, close, reconcile, export) from a single page per day.
- The blind-close pattern is used in 90% of current-day closes (acceptance is voluntary but should trend up).
- The PDF report is downloaded at least once per salon per week on average.

## Success Metrics

- **Adoption**: in the first 30 days post-release, the share of stale-close events performed by attendants (vs. admins) is at least 50%, trending toward 80% by day 60.
- **Operational continuity**: zero "blocked by stale register" incidents logged in support over the first 30 days, where an incident is any support ticket or internal note referencing the stale state blocking a user.
- **Status consistency**: zero user reports of "the page says one thing, the buttons say another" in the first 30 days, measured by support-ticket text matching the canonical divergence phrases.
- **Audit completeness**: 100% of stale-close events have a non-empty `closing_note` and a non-zero actor id, verified by a daily script that scans the security audit channel.
- **Time to resolution**: median time from "user opens the app" to "stale register is closed" is under 3 minutes, measured by the gap between the close event timestamp and the user session that produced it.
- **Test coverage**: a regression test exists for each of the five Core Features and passes on every release.

## Risks and Mitigations

- **Adoption risk — attendants do not use the new stale-close CTA and continue to wait for an admin.** Mitigation: the global banner is unmissable on every page, the stale card on `/caixa` is the only content rendered while stale, and the documentation for new attendants explicitly covers the close flow. Phase 1 success criteria explicitly track the attendant-vs-admin share.
- **Accountability risk — an attendant closes a stale register with a wrong count to hide shrinkage.** Mitigation: the audit log records actor, counted amount, expected amount, difference, and justification. Phase 2 introduces an admin review screen for stale closes performed in the last N days. The salon owner is the consumer of this data and can act on it.
- **Process risk — closing the stale register before all of yesterday's transactions are entered.** Mitigation: the close is irreversible, and the justification text is the natural surface to note this. The audit log captures the exact `open_date` and the close timestamp, so a downstream report can identify closes performed within a window of suspicious speed (e.g., under 60 seconds).
- **Competitive risk — competitors (Mindbody, Vagaro) already offer a global "caixa" pill in their apps.** Mitigation: this PRD closes the most painful gap (status consistency, stale close) and is the foundation for the Phase 3 nav-pill polish. The product is not behind on the underlying state model; it is behind on the surfacing.
- **Dependency risk — the audit log on the security channel is the only place the close record lives, outside of the cash register row itself.** Mitigation: the reportable data (`closed_by`, `closing_note`, `counted_amount`, `difference_amount`) is on the `cash_registers` row and is queryable directly. The security channel is a defense-in-depth signal, not the source of truth.
- **Resource risk — the change touches four Vue pages, two controllers, one policy, one service, and the layout.** Mitigation: the work is bounded by the existing state machine and the existing banner component. New code is limited to the unified close modal, the stale-resolution card, and the controller changes; no new libraries or infrastructure are introduced.

## Architecture Decision Records

- [ADR-001: Permit attendants to close stale cash registers](adrs/adr-001-permit-attendants-close-stale.md) — Open the stale-close capability to any active tenant member, with a mandatory justification.
- [ADR-002: Unify the normal and stale close flows](adrs/adr-002-unify-close-flow.md) — Collapse the two close endpoints and modals into one, with the justification required conditionally on staleness.
- [ADR-003: Promote the cash register status banner to a global single source of truth](adrs/adr-003-global-status-banner.md) — Render the status banner globally, remove duplicate inline indicators, and align the API responses with the canonical state machine.

## Open Questions

- The current `closeStale` endpoint is admin-only and uses a `reason` field. After the unification, the new `closing_note` field is required for stale closes. The `CashRegisterStaleCleanupBanner` continues to accept a single shared reason for the bulk action. Should the bulk-close modal also require per-register counted amounts, or is the shared-reason bulk-close a sufficient level of audit for the admin use case? The current banner accepts a single reason and reuses the per-register `expected_amount` as the counted amount. This is a Phase 2 candidate; the MVP preserves the existing bulk behavior.
- The `CashRegisterStaleCleanupBanner` is currently admin-only. With attendants now able to close a single stale register, should the bulk-close banner remain admin-only (rationale: bulk action requires a higher trust level) or be opened to attendants as well? The MVP keeps it admin-only; the decision can be revisited when usage data is available.
- The dashboard's `open_cash_register` field currently uses `CashRegister::where('status', 'open')->first()`, which means it can return a register from a previous business day as "open". The fix is to switch to `CashRegisterStatus::current()`. The fix changes the response shape (it now includes a `state` attribute and may carry a stale register). Are there any external consumers of this dashboard payload that depend on the legacy shape? The in-app consumers (the dashboard page itself) will be updated as part of this PRD; external consumers should be flagged if they exist.
- The `ReportsController::__invoke` method references a non-existent `opened_at` column. This is a latent bug independent of the user-reported issues, but it lives in the same code path. The MVP fix should align it with the canonical state model in the same change to keep the codebase consistent. Should this be confirmed as in-scope, or deferred to a follow-up cleanup?
