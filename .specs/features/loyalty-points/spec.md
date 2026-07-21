# Loyalty Points Program Specification

## Problem Statement

Salons using Neezor have no way to reward repeat customers. The backlog item "Programa de
fidelidade (pontos)" (v0.6.0 — Customer engagement, `.specs/project/ROADMAP.md`) asks for a points
program: customers earn points from paid visits and redeem them as a discount on a future visit.
This must integrate cleanly with the existing commission/profit formulas (business rules #2/#3 in
`CLAUDE.md`) without silently overstating reported profit when a discount is applied.

## Goals

- [ ] Each organization can enable/disable the program and set its own points-per-currency-unit
      ratio.
- [ ] A customer earns points automatically whenever a `DailyServiceEntry` is paid, proportional to
      the amount paid.
- [ ] A customer's point balance can be redeemed as a R$ discount on a future `DailyServiceEntry`.
- [ ] Commission is computed on the pre-discount price (confirmed decision — the discount is a
      salon cost, not a professional cost); revenue/profit in `ReportsController` reflect the real
      net amount received, with zero changes to existing report aggregation queries.
- [ ] An admin can manually adjust a customer's point balance with a mandatory reason.
- [ ] Points earned via an entry are automatically reversed if that entry is later cancelled
      (soft-deleted) or moved back to `pending`.

## Out of Scope

| Feature | Reason |
| --- | --- |
| Point expiration | User explicitly chose no expiration for this version — simpler, revisit later if needed. |
| Customer-facing portal (customer checks own balance) | No customer login exists in this system today; balance is admin/attendant-facing only, shown on `Customer.vue`. |
| Reward catalog (redeem for a specific free service/gift, not cash discount) | User chose the R$-discount redemption model; a catalog model is a different, larger feature. |
| WhatsApp/email notifications about points earned or balance | Separate backlog item ("Notificações WhatsApp"); not bundled here. |
| Multi-tenant-wide loyalty (shared points across organizations) | Contradicts the entire multi-tenancy model — points are strictly per-organization, per-customer, like every other business entity. |
| Retroactively awarding points for `DailyServiceEntry` rows that existed before this feature shipped | New customers start earning from the ship date forward; backfilling historical points is a data decision the salon owner would need to request explicitly, not assumed. |

---

## User Stories

### P1: Customer earns points automatically from paid visits ⭐ MVP

**User Story**: As a salon admin, I want my customers to automatically earn loyalty points when
they pay for a service, so that I can reward repeat business without manual bookkeeping.

**Why P1**: Core value proposition — without automatic accrual there's nothing to redeem or show.

**Acceptance Criteria**:

1. WHEN an organization has the loyalty program disabled THEN no points SHALL be earned, shown, or
   redeemable for any customer in that organization (existing behavior for orgs that never opt in
   — zero footprint).
2. WHEN a `DailyServiceEntry` is created with `payment_status = 'paid'` (or updated from `pending`
   to `paid`) in an organization with the program enabled THEN the system SHALL credit the
   customer `floor(gross_amount × points_per_currency_unit)` points, persist that number on the
   entry (`loyalty_points_earned`), and record a ledger entry (see LOYALTY-06).
3. WHEN a `DailyServiceEntry` that had earned points is updated back to `payment_status = 'pending'`
   or is soft-deleted THEN the previously credited points SHALL be reversed via a new ledger entry
   (never by mutating the original earn record) — see Edge Cases.
4. WHEN a `DailyServiceEntry`'s `gross_amount` changes while it remains `paid` THEN the system
   SHALL adjust the earned points by the delta (recorded as its own ledger entry), keeping
   `loyalty_points_earned` on the entry in sync with what a fresh calculation would produce.

**Independent Test**: Enable the program for a test org, create a paid `DailyServiceEntry` for
R$100 at ratio 1.0 → customer balance is 100. Soft-delete the entry → balance returns to 0.

---

### P2: Customer redeems points as a discount on a future visit

**User Story**: As a salon admin, I want to apply a customer's point balance as a discount when
recording a new paid service, so that the loyalty program has a tangible reward.

**Why P2**: Redemption is what makes accrual meaningful to the customer; P1 alone is silent
bookkeeping with no visible benefit.

**Acceptance Criteria**:

1. WHEN creating or updating a `DailyServiceEntry` THEN the admin MAY specify
   `loyalty_points_redeemed` (a positive integer, capped at the customer's current balance and at
   a value that cannot discount the entry below R$0).
2. WHEN points are redeemed on an entry THEN the system SHALL: store `original_amount` (the
   pre-discount price), reduce `gross_amount` by `loyalty_points_redeemed ÷ points_per_currency_unit`
   to become the net amount actually charged, and compute `professional_amount` from
   `original_amount` (not the discounted `gross_amount`) — confirmed decision: commission is
   unaffected by the loyalty discount.
3. WHEN points are redeemed THEN a ledger entry (type `redeem`, negative points) SHALL be recorded
   against that entry.
4. WHEN a `DailyServiceEntry` that redeemed points is later soft-deleted THEN the redeemed points
   SHALL be refunded back to the customer's balance via a ledger entry (mirrors LOYALTY-03's earn
   reversal, symmetric for redemption).
5. WHEN `revenue`/`profit` are computed anywhere in `ReportsController` (dashboard, PDF export,
   professional performance, top services) THEN they SHALL require zero query changes — this only
   holds because `gross_amount` already represents the net amount received (see Tech Decision in
   design.md).

**Independent Test**: Customer with 100-point balance (ratio 1.0) gets a R$150 entry with 50 points
redeemed → `gross_amount` = 100, `original_amount` = 150, commission computed on 150, customer
balance drops to 50. Reports for that period show revenue = 100 (not 150) for this entry.

---

### P3: Admin manually adjusts a customer's balance

**User Story**: As a salon admin, I want to manually add or remove points from a customer's
balance with a reason, so that I can correct mistakes or grant goodwill bonuses.

**Why P3**: Lower priority than automatic accrual/redemption — a real need, but the program is
functional without it (errors are rare, and P1/P2 cover the everyday flow).

**Acceptance Criteria**:

1. WHEN an admin submits a manual adjustment (positive or negative integer + mandatory
   free-text reason) THEN the system SHALL record a ledger entry (type `adjustment`) with that
   reason and the acting user, and the customer's balance SHALL reflect it immediately.
2. WHEN a manual adjustment would bring the balance below zero THEN the system SHALL reject it
   with a validation error (balance can never go negative, same invariant as earn/redeem).
3. WHEN no reason is provided THEN the request SHALL be rejected with a validation error (mandatory
   field, same pattern as super-admin audit actions requiring `reason`).

**Independent Test**: Admin adjusts a customer with 20 points by -30 → rejected (would go negative).
Admin adjusts by +50 with reason "Bônus aniversário" → balance +50, ledger shows the reason.

---

## Edge Cases

- WHEN the organization disables the program after having accrued/redeemed points THEN existing
  balances and ledger history SHALL be preserved (not deleted) — re-enabling later shows the same
  balance; only new accrual/redemption stops while disabled.
- WHEN `points_per_currency_unit` changes for an organization THEN it SHALL only affect points
  earned/redeemed from that point forward — already-earned `loyalty_points_earned` values on past
  entries are never recalculated retroactively.
- WHEN `floor(gross_amount × points_per_currency_unit)` rounds to 0 (e.g. very small entry amount
  with a low ratio) THEN the system SHALL simply credit 0 points — no error, no minimum threshold.
- WHEN an entry is deleted that BOTH earned points AND redeemed points (edited multiple times)
  THEN both reversals SHALL apply independently (earned points removed, redeemed points refunded)
  — net effect on balance is exactly as if the entry never existed.
- WHEN a customer is soft-deleted THEN their point ledger/balance SHALL be preserved (soft delete,
  not erased) — consistent with business rule #6 (soft deletes on all business entities); no
  special handling needed since the customer record itself just becomes inaccessible via the
  global scope like any other soft-deleted entity.

---

## Requirement Traceability

| Requirement ID | Story | Phase | Status |
| --- | --- | --- | --- |
| LOYALTY-01 | P1: Organization enable/disable + ratio | Design | Pending |
| LOYALTY-02 | P1: Automatic accrual on paid entry | Design | Pending |
| LOYALTY-03 | P1: Reversal on cancel/unpay | Design | Pending |
| LOYALTY-04 | P1: Adjustment on amount change while paid | Design | Pending |
| LOYALTY-05 | P2: Redemption as discount, commission unaffected | Design | Pending |
| LOYALTY-06 | P1/P2: Ledger entry per movement (earn/redeem/adjustment/reversal) | Design | Pending |
| LOYALTY-07 | P2: Refund redeemed points on entry deletion | Design | Pending |
| LOYALTY-08 | P2: Reports/profit require zero query changes | Design | Pending |
| LOYALTY-09 | P3: Manual adjustment with mandatory reason | Design | Pending |
| LOYALTY-10 | P3: Balance never goes negative | Design | Pending |
| LOYALTY-11 | UI: balance + history visible on Customer.vue | Design | Pending |

**Coverage:** 11 total, 11 to be mapped in Design → Tasks.

---

## Success Criteria

- [ ] A salon can enable the program, set a ratio, and see customers accrue points from paid visits
      with zero manual bookkeeping.
- [ ] Redeeming points visibly discounts an entry while commission and reports stay financially
      correct (no profit inflation, no commission distortion).
- [ ] Cancelling/editing entries keeps the ledger and balance consistent — no drift between
      "sum of ledger" and "displayed balance."
- [ ] `composer run test`, `npm run check:imports`, `npm run build` all green.
