# PRD: Lançamentos — Restore Listing, Add Error & Empty States

## Overview

The Lançamentos page (`/lancamentos`) currently shows an empty list — "Nenhum lançamento para esta data" — even when the user has registered service entries for the selected date. The page is the day-by-day register of services performed in the salon: who served which customer, which service, the gross amount, the commission, and the salon's share. Without a working list, owners and attendants cannot reconcile the day's work, answer customer questions, or verify cash-register totals.

This PRD scopes the fix to the Lançamentos page only. It restores the listing, distinguishes "no entries" from "system error" with a clearer empty state, and surfaces API failures as a non-blocking error banner with a retry button. The shared front-end `useApi` composable and the duplicate `useApi.js` file are intentionally left untouched in this PRD — they are part of a systemic issue that will be addressed in a separate initiative.

**Who it is for:** Salão admins and attendants who use the Lançamentos page daily to review and register service entries.

**Why it is valuable:** Today, owners cannot trust the page — they don't know whether the system is broken or whether there really are no entries. The page is the primary view for daily reconciliation; making it trustworthy is a prerequisite for any reporting, closing, or commission work that depends on it.

## Goals

- Eliminate the "empty list when entries exist" symptom on the Lançamentos page.
- Make the empty state informative so users can distinguish "no entries today" from "technical error".
- Surface API failures to the user with a retry option instead of failing silently to the console.
- Add an automated regression test that pins the exact URL shape the page sends, so a future change to the composable cannot silently break this page again.
- Keep the diff minimal and scoped to the Lançamentos page; do not touch other pages or the shared `useApi` composable in this PRD.

## User Stories

- As an **attendant**, I want to open `/lancamentos` and see all the service entries I registered today, so that I can confirm the day's work is captured.
- As an **attendant**, I want to navigate to a previous or next day with the ←/→ arrows and see the entries from that day, so that I can review past work.
- As a **salon admin**, I want the "Hoje" button to bring me back to today, so that I can quickly verify the current day.
- As a **salon admin**, I want to be told clearly when there really are no entries for the selected day (versus the system being broken), so that I know whether to take action.
- As a **salon admin**, I want to be told when the page cannot reach the server, with a way to retry, so that I don't assume the day is empty just because of a temporary network problem.
- As a **salon admin**, I want the page to remind me to open the cash register when it is closed, so that I can register new entries without confusion.

## Core Features

### Feature 1: Restore the Lançamentos listing

- **What it does:** Shows every `DailyServiceEntry` for the currently selected date, scoped to the current tenant.
- **Why it is important:** This is the primary user need. Without it, the page is unusable.
- **High-level behavior:** On page load and whenever the user changes the date, the page calls the listing endpoint, receives a paginated set of entries, and renders them in the existing card layout (customer, professional, service, gross amount, payment status pill, payment method, date/time, edit/delete actions). The fetch uses the same query the page already sends (`?date=YYYY-MM-DD` in the user's local date), with the `/api/` prefix added so the request reaches the correct route.

### Feature 2: Informative empty state

- **What it does:** When the API returns zero entries for the selected date, shows a clear empty state.
- **Why it is important:** Today the empty state is identical for "no data" and "system error", which causes user confusion and unnecessary support tickets.
- **High-level behavior:** The empty state shows an icon, the date the user is looking at in `DD/MM/AAAA` format, and a short message: "Você ainda não registrou nenhum atendimento em `DD/MM/AAAA`." If the cash register is currently closed, an additional muted line appears: "Abra o caixa para registrar um novo atendimento." The "Novo Lançamento" CTA remains visible. No "Limpar filtros" button is shown because the only filter is the date and the user can navigate with the ←/→ arrows and the "Hoje" button.

### Feature 3: Non-blocking error banner with retry

- **What it does:** When the listing request fails (network error, 4xx, 5xx), shows a small banner above the list with the error message and a "Tentar novamente" button.
- **Why it is important:** Today, a failed fetch is logged only to the browser console; the user sees the empty state and assumes there are no entries. Surfacing the error lets the user distinguish a real technical problem from "no entries today".
- **High-level behavior:** The banner appears only when the last fetch failed. It uses the existing shadcn `Alert` component for visual consistency with the rest of the app. The "Tentar novamente" button re-runs the listing fetch; on success the banner disappears. The banner does not block the rest of the page; the date picker, "Hoje" button, and "Novo Lançamento" CTA all remain interactive.

### Feature 4: Regression test pinning the exact URL shape

- **What it does:** A new PHPUnit Feature test that calls the exact URL the page sends (`GET /api/daily-service-entries?date=YYYY-MM-DD`) and asserts the response contains the expected entries for the current tenant.
- **Why it is important:** The current 11 `DailyEntryApiTest` cases cover the controller logic in general, but none use the exact URL shape the page sends (`?date=`). A future change to the composable or to the page that breaks this URL would not be caught by the existing suite.
- **High-level behavior:** The test creates the standard test tenant + user (via `TestCase::setUp`), inserts 3 `DailyServiceEntry` records for today's local date, calls the URL as the tenant's user, and asserts a 200 with a `data` array of length 3. The test is deterministic and does not depend on the front-end bundler.

## User Experience

### Primary persona: Salon attendant

- Opens the app on a desktop or tablet, lands on `/lancamentos`, expects to see the day's entries at a glance.
- Wants a clear, scannable list with the most important information (customer, service, value, status) above the fold.
- Reaches for the date arrows or the "Hoje" button to navigate to another day.
- Hits the "Novo Lançamento" button to register a new service.

### Primary flow: Daily reconciliation

1. User opens `/lancamentos`. The page loads today's entries within 1 second on a typical connection. The KPIs at the top (Faturamento, Comissões, Líquido) and the entry cards below are populated.
2. User navigates with ←/→ to a previous day. The list updates with that day's entries; the KPIs update accordingly.
3. User clicks "Hoje" to snap back to the current day.
4. User clicks "Novo Lançamento" to register a new service (no change to this flow).

### Empty-state flow

1. User opens `/lancamentos` on a day with no entries. The page shows the icon, the date in `DD/MM/AAAA`, and the message "Você ainda não registrou nenhum atendimento em `DD/MM/AAAA`."
2. If the cash register is closed, the user also sees the hint "Abra o caixa para registrar um novo atendimento."
3. The "Novo Lançamento" button remains visible and clickable.

### Error-state flow

1. User opens `/lancamentos` and the API is unreachable. The page shows a small red alert banner above the list with the error message and a "Tentar novamente" button.
2. The user clicks "Tentar novamente". The fetch runs again. On success, the banner disappears and the entries appear. On another failure, the banner stays with the new error message.
3. The date picker, "Hoje" button, and "Novo Lançamento" button remain usable while the banner is visible.

### Accessibility & UI consistency

- Error banner and empty state use the same shadcn primitives already used elsewhere in the app (`Alert`, `Button`, icon from `@phosphor-icons/vue`).
- Color contrast meets WCAG AA on the new error and empty states.
- The "Tentar novamente" button is keyboard-reachable and announces its action to screen readers.
- No new design system components are introduced.

## High-Level Technical Constraints

- **Multi-tenancy:** All listing queries must continue to be scoped to the current tenant via the existing `BelongsToOrganization` global scope. The fix must not introduce a way to leak entries across tenants.
- **Existing controller contract:** The fix must not change the response shape of `GET /api/daily-service-entries`. The page reads `data.data || []` from the paginated envelope and must keep working.
- **No regressions:** The 572 existing PHPUnit tests must continue to pass without modification.
- **UI consistency:** New UI (error banner, empty state) must reuse the existing shadcn `Alert` and `Button` primitives; no new design tokens or custom CSS.
- **Bundle constraints:** The fix must not increase the production bundle by more than a few kilobytes (a banner + a copy change is well within that).
- **CSRF / auth:** The fix must not change the auth flow; cookies and CSRF tokens continue to flow as today.

## Non-Goals (Out of Scope)

- Fixing the broken `useApi` composable globally. The same root cause affects `CashTransactions`, `Customers`, `Appointments`, and other pages; those will be addressed in a separate PRD.
- Deleting the legacy `resources/js/composables/useApi.js` file. Deferred to the global fix.
- Adding new filters (payment method, service, customer) to the Lançamentos page.
- Adding a date-range picker (only single-day navigation is supported today).
- Adding export to CSV/PDF.
- Adding bulk actions (mark multiple entries as paid, etc.).
- Adding a per-org timezone setting or fixing the `Carbon::today()` UTC footgun in the controller.
- Adding front-end E2E tests (Playwright, etc.). The new Feature test is a back-end regression test only.
- Adding an audit log for who listed entries and when.
- Redesigning the entry card layout.

## Phased Rollout Plan

### MVP (Phase 1)

- Inline the `/api/` prefix on every `api.*` call inside `resources/js/Pages/DailyEntries.vue` so the listing fetch reaches the correct route.
- Add the new automated test `tests/Feature/Api/LancamentosListingTest.php` that pins the exact URL shape the page sends.
- Improve the empty state copy and the helper hint for the closed-cash-register case.
- Add the non-blocking error banner with a "Tentar novamente" button.

**Success criteria to proceed to Phase 2:**
- Opening `/lancamentos` with 1+ entries in the DB for the current local date shows the entries in the list.
- The new PHPUnit test passes (`php artisan test --filter=LancamentosListingTest`).
- All 572 existing tests still pass.
- Manually verified: when the API is down, the error banner appears with retry, and retry re-runs the fetch.
- Manually verified: when there are zero entries, the new empty-state copy is shown, with the cash-register hint when applicable.
- No new console errors on a happy-path load.

### Phase 2 (deferred)

- A separate PRD to fix the systemic `useApi` root cause (delete `useApi.js`, restore `baseURL: '/api'` in `useApi.ts`, or set the global in `bootstrap.js`).
- Add `date_from` / `date_to` range filter on the Lançamentos page.
- Add payment-method, service, and customer filters.
- Add a date-aware loading skeleton.
- Add E2E tests (Playwright) that assert the page renders entries for a known dataset.

### Phase 3 (long-term)

- Per-org timezone setting.
- Bulk actions on entries.
- Export to CSV/PDF.
- Audit log for who changed what.

## Success Metrics

- **Primary metric:** Zero "Lançamentos vazio" support tickets in the 30 days following the rollout (the symptom is eliminated).
- **Engagement metric:** Daily active users on `/lançamentos` returns to (or exceeds) the pre-bug baseline within 14 days of rollout.
- **Quality metric:** Zero new front-end console errors logged on `/lancamentos` page load, in the browser DevTools of any tenant.
- **Reliability metric:** The new `LancamentosListingTest` test passes on every PR and on `main`; a regression of the URL shape would be caught by CI.
- **UX metric (qualitative):** In the next round of user interviews, owners confirm they "trust the lançamentos page" again (no follow-up "it was empty again" complaints).

## Risks and Mitigations

- **Risk:** The systemic root cause remains; CashTransactions, Customers, and other pages still show the same symptom. Users will report it as a new bug.
  - **Mitigation:** File a separate follow-up issue / PRD to address `useApi.ts` systemically in Phase 2. Mention in the release notes that the fix is scoped to Lançamentos and other pages are tracked separately.

- **Risk:** A future developer removes the inline `/api/` prefix thinking it's redundant, breaking the page again.
  - **Mitigation:** The new PHPUnit test pins the exact URL the page sends and would fail if the page called the wrong endpoint. Add a short code comment in `DailyEntries.vue` explaining why the prefix is inlined.

- **Risk:** Vite's resolver changes behavior in a future build and a different file wins.
  - **Mitigation:** The new test is a back-end Feature test that does not depend on the bundler. The page's fix lives in one place (`DailyEntries.vue`) and is small enough to spot in review.

- **Risk:** The error banner overlaps the KPIs on small screens.
  - **Mitigation:** Verify the banner layout on mobile (≤ 640px) and tablet (≤ 1024px) during the PR review. The `Alert` component from shadcn is already responsive.

- **Risk:** The retry button loops on a persistent backend error and spams the server.
  - **Mitigation:** The retry button only fires once per click; there is no auto-retry. The user is in control of when to try again.

## Architecture Decision Records

- [ADR-001: Scope the Lançamentos listing fix to the page itself (inline `/api` prefix)](adrs/adr-001.md) — Chose the smallest, page-scoped fix over a global `useApi` rewrite or a `bootstrap.js` global, per the user's explicit "Lançamentos only" scope.

## Open Questions

- Should the empty state show a small "Último lançamento: `DD/MM/AAAA`" hint when there are no entries for the selected day but the user has entries in the past 30 days? (Defer to Phase 2 if desired.)
- Should the error banner auto-dismiss after a successful retry, or stay visible with a "Fechar" button? (Current decision: auto-dismiss on success.)
- Should the "Tentar novamente" button show a brief spinner while the retry is in flight? (Current decision: yes, a small inline spinner to confirm the action was triggered.)
- After this PRD ships, who owns the follow-up PRD to fix the systemic `useApi` root cause?
