# PRD: Payment-Method Breakdown in Cash Register Reports

## Overview

The Reports page today shows revenue, commissions, expenses, profit, top services, and top professionals, but offers no breakdown of revenue by payment method. The data is already captured at the entry level — every paid service entry stores a `payment_method` (Dinheiro / PIX / Cartão / Misto) — yet the report rolls all of it up into a single "Faturamento" number. The owner cannot tell how much of the day's revenue came in cash vs. PIX vs. card, which is the first question a salon owner asks when reconciling the day.

This feature exposes that breakdown on the Reports page as a dedicated "Pagamentos" tab with a table and a donut chart, reactive to the existing date range. It also splits the current generic "Cartão" into "Cartão de Crédito" and "Cartão de Débito" so the owner can see the real split that matters in Brazil (different settlement times and fees).

- **Problem solved**: the owner cannot see the payment-method mix in their reports today; they have to manually scan the daily-entries list.
- **Who it is for**: salon owners and administrators reviewing financial performance over a date range.
- **Why it is valuable**: payment mix is the foundation of cash-flow planning, fee analysis, and reconciliation; making it visible at a glance is the difference between a summary and a useful report.

## Goals

- Make the payment-method mix visible on the Reports page without changing the existing Resumo / Despesas flow.
- Distinguish cartão de crédito from cartão de débito in the breakdown and in the entry forms.
- Keep the breakdown consistent with the date range the user has already selected on the Reports page; no new filters in v1.
- Allow the user to drill from a payment method in the report into the underlying daily-entries list pre-filtered by that method.
- Ship in a single MVP with no dependence on PDF export, real-time updates, or per-method variance calculations.

## User Stories

- As a salon owner, I want to see the payment-method mix of my revenue for a date range, so that I can plan cash flow and understand the share of cash vs. PIX vs. card in my sales.
- As a salon owner, I want the report to show cartão de crédito and cartão de débito as separate lines, so that I can analyse settlement timing and processor fees for each.
- As a salon owner, I want to click a payment method in the report and see the underlying service entries, so that I can verify any unusual value without leaving the Reports area.
- As an attendant, I want the entry form to let me pick "Cartão de Crédito" or "Cartão de Débito" explicitly, so that the report shows the same labels I just entered.
- As an administrator, I want the existing date range filter to drive the new breakdown, so that I do not have to learn a new filter.

## Core Features

### 1. New "Pagamentos" tab on the Reports page
A third tab on `Reports.vue`, sitting next to "Resumo" and "Despesas". Reuses the existing date-range filter. The tab hosts a single section:
- A compact table: payment method | transaction count | total amount | % of total revenue, with a grand total row.
- A donut chart showing the share of each method in total revenue.
- Empty state when the date range contains no paid entries ("Nenhum lançamento pago no período").

Priority: must-have.

### 2. Drill-down from a row in the table
Clicking a row in the table routes to the existing daily-entries listing with a `payment_method` query parameter that pre-filters the list to that method. The back button returns to the report with the date range intact.

Priority: must-have.

### 3. Split "Cartão" into "Cartão de Crédito" and "Cartão de Débito"
- The entry form (`DailyEntries.vue`) and the avulsa cash-transaction form (`CashTransactions.vue`) replace the single "Cartão" option with the two new options, using the same `paymentMethodLabels` style already in the code.
- Existing rows with `payment_method = 'card'` are backfilled to `credit` (cartão de crédito) — see ADR-002.
- Validation rules on the API accept only the new set: `cash`, `pix`, `credit`, `debit`, `mixed`.

Priority: must-have (it is what the user asked for explicitly and it is what makes the report line-up real).

### 4. Five-line payment set everywhere
The new set (Dinheiro / PIX / Cartão de Crédito / Cartão de Débito / Misto) is the single source of truth, used by the entry forms, the API validation, the breakdown on the Reports page, and the existing per-day grouping on `CashRegister.vue` (visual consistency only — that page is not in scope to redesign).

Priority: must-have.

## User Experience

### Primary user flow — the owner reviewing the week

1. Owner opens Reports and selects the date range "this week" (or yesterday, or a custom range) using the existing date filter.
2. Owner clicks the new "Pagamentos" tab.
3. The tab shows the breakdown for the selected range:
   - Donut chart on the left (or top on small screens) with one slice per method, sized by total amount.
   - Table on the right (or below) listing each method with its count, total, and % of revenue; a grand total row at the bottom.
4. Owner scans the donut to see the share at a glance and the table to see exact figures.
5. Owner clicks "Cartão de Crédito" → taken to the daily-entries listing pre-filtered to that method and the same date range.
6. Owner clicks back → returns to the "Pagamentos" tab, date range intact.

### Onboarding and discoverability

- The new tab is the third in the existing tab list; the date filter that drives it is the one the user already uses for Resumo and Despesas. No new control to learn.
- The donut + table pattern is familiar to anyone who has used a modern POS report (Square, Odoo, etc.).

### Accessibility

- The table is the source of truth and is fully readable without the chart (each row carries method, count, total, percentage).
- The donut has an accessible label / description that mirrors the table contents.
- Tab order matches visual order: date filter → tabs → table → drill-down link.

## High-Level Technical Constraints

- The feature is contained to the Reports page and the data the entry flows already persist. It must not require a new service, a new endpoint surface, or new external dependencies.
- Multi-tenancy must be preserved: the breakdown is computed within the current tenant only (`organization_id` scope).
- Card / Pix / Dinheiro settlement is handled by external processors; the report does not integrate with any processor — it only reflects what the entry recorded.
- No PDF export in v1 (known project pendency).
- No real-time updates in v1 (known project pendency); the breakdown refreshes on date-range change and on tab switch, like the rest of the page.

## Non-Goals (Out of Scope)

- Per-method reconciliation (expected vs. actual counted) — only cash has an expected amount and that belongs on the per-day close screen, which is not in scope here.
- Changing the per-day close screen on `CashRegister.vue` — the existing per-day grouping stays as-is. Visual consistency with the new 5-line set is a nice-to-have, not a v1 deliverable.
- Including avulsas (sangria, suprimento, entrada, saída from `cash_transactions`) in the breakdown — they continue to live on the Despesas tab.
- Adding a dedicated payment-method filter to the page — the user explicitly chose to inherit the existing date filter only.
- A standalone "Relatório de Pagamentos" page with its own URL — deferred.
- PDF export, real-time updates, comparison with previous period, top-customers-by-method, processor-fee estimation — all deferred.
- Refactoring the duplicated enum on the two tables into a single `payment_methods` lookup table — out of scope; the new enum is still defined in two places, which mirrors the current architecture.

## Phased Rollout Plan

### MVP (Phase 1)
- New "Pagamentos" tab on the Reports page with table + donut.
- Drill-down to the daily-entries listing pre-filtered by the chosen method.
- Card split into credit / debit in the entry forms and in the breakdown.
- Backfill of historical `card` rows to `credit`.
- Validation, factories, and tests updated to the new 5-value enum.
- Date-range reactivity: the breakdown reflects the same range as the rest of the page.

Success criteria to proceed to Phase 2:
- 80% of salon owners who open the Reports page click the new tab within the first two weeks.
- 0 failed entries due to the new validation (entries still go through with `cash`/`pix`/`credit`/`debit`/`mixed`).
- The donut and the table reconcile exactly (sum of row totals = donut grand total = sum of entry `gross_amount` for the same range).

### Phase 2
- Optional payment-method filter on the Reports page (a single select next to the date range) so the owner can isolate one method.
- Visual consistency on the per-day close screen: align `CashRegister.vue` per-day grouping with the new 5-line set and the same table / donut layout.

Success criteria to proceed to Phase 3:
- 30% of weekly Reports visitors use the payment-method filter at least once.
- The per-day close screen and the report show identical labels and visual style for the same data.

### Phase 3
- Per-method reconciliation in the breakdown (cash-only: opening float + sales − refunds = expected, vs. counted actual, with a variance row).
- Print / PDF export of the breakdown (extends the existing printed fechamento de caixa).
- Comparison vs. previous period.

Long-term success criteria: the payment-method breakdown is the most-clicked tab on the Reports page and is referenced in the printed fechamento de caixa delivered to the salon owner at end of day.

## Success Metrics

- **Adoption**: 80% of Reports page visitors click the new "Pagamentos" tab in the first two weeks after release.
- **Engagement**: 25% of those clicks result in a drill-down to the daily-entries listing (i.e., the table is being used to verify figures, not just to glance).
- **Data quality**: 0 reports of entries failing to save due to the new payment-method validation. Existing `card` rows are correctly backfilled to `credit` (verified by a one-time reconciliation report at release).
- **Reconciliation integrity**: for any given date range, the sum of the table row totals equals the donut grand total and equals the sum of `gross_amount` of paid `daily_service_entries` in the same range (verifiable in tests).
- **Performance**: the breakdown loads in under 1 second for a 30-day range with up to 5,000 paid entries.

## Risks and Mitigations

- **Adoption risk** — the new tab is not noticed. *Mitigation*: place it next to "Resumo" (the most-clicked tab); mention it in the in-app changelog; design the empty state to nudge the user when the range has data but they have not visited the tab.
- **Data quality risk** — historical `debit` rows were mis-labelled `card` and are silently reclassified to `credit`. *Mitigation*: the migration is a single, reversible `UPDATE`; any individual row can be manually corrected; the report does not lock history.
- **Competitive risk** — competing POS systems already show this breakdown. *Mitigation*: the user already chose to keep scope tight; shipping a clean, correct v1 in one release is more valuable than a wider v1 that misses.
- **Timeline risk** — the card split and the new tab are shipped together. *Mitigation*: both ADRs are part of the same delivery; the TechSpec can break the work into two PRs (data migration first, then UI), but they land in the same release.
- **Dependency risk** — the entry forms (DailyEntries, CashTransactions) and the validation rules must be updated in lockstep. *Mitigation*: tests assert the new enum values are accepted and the old `card` value is rejected at the API layer, preventing a half-shipped state.

## Architecture Decision Records

- [ADR-001: Add a dedicated "Pagamentos" tab on the Reports page for the payment-method breakdown](adrs/adr-001.md) — Third tab on Reports.vue with table + donut, reactive to the existing date range; row click drills into the daily-entries listing.
- [ADR-002: Split payment_method.card into credit and debit, backfill existing "card" rows to "credit"](adrs/adr-002.md) — Replaces the single "Cartão" enum value with "Cartão de Crédito" and "Cartão de Débito"; backfills historical `card` rows to `credit`.

## Open Questions

- Should the donut / table be printable as part of the (future) fechamento de caixa, or is it purely on-screen for now? **Defer to Phase 3** (PDF export).
- Should the donut show absolute values in tooltips on hover, or just the % share? **To be decided in design** — defaults to showing the absolute value and the % share.
- Should the "Misto" line ever be split further (e.g., "50% cash + 50% pix" rows)? **Deferred** — out of scope; the data model does not support per-tender splits today.
