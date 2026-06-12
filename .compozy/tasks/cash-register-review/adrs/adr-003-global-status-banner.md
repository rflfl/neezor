# ADR-003: Promote the cash register status banner to a global single source of truth

## Status

Accepted

## Date

2026-06-12

## Context

The Neezor SPA renders the cash register status in at least four different places, with three different state models:

| Surface | State source | Open | Stale | Closed |
|---------|--------------|------|-------|--------|
| `Dashboard.vue:161-172` | `dashboard.open_cash_register` from `DashboardController` | Green | Green (incorrect) | Yellow |
| `CashRegisterStatusBanner.vue` | `useCashRegisterStatus` composable | Green | Amber (correct) | Gray |
| `DailyEntries.vue:314-325` | local `cashRegister` ref collapsed from composable | Green | Green (incorrect) | Yellow |
| `CashTransactions.vue:189-200` | same as DailyEntries | Green | Green (incorrect) | Yellow |
| `CashRegister.vue:178-186` (empty state) | composable's `cashRegister.value` (null when stale) | — | "Caixa fechado" + Abrir Caixa (misleading) | "Caixa fechado" + Abrir Caixa |

`DashboardController::invoke` and `ReportsController::__invoke` both query `CashRegister::where('status', 'open')->first()` without applying the business-day filter, so they return a stale register as "open". The in-page banners in `DailyEntries.vue` and `CashTransactions.vue` collapse the `stale` state into "has a register" for the alert copy even though the action buttons correctly gate on `state !== 'open'`.

The result is the reported user pain: an attendant looking at the dashboard sees a green "Caixa aberto" alert, opens the entradas-diárias page and sees a green "Caixa aberto" banner, but every action button is disabled. The system says one thing and behaves another.

## Decision

Make the existing `CashRegisterStatusBanner` the single source of truth for the cash register status, and render it globally for every authenticated user on every page.

Specifically:

- The banner is moved to `resources/js/Layouts/AppLayout.vue`, rendered above the page content for all roles.
- The dedicated `CashRegisterStaleCleanupBanner` is rendered globally as well, but only for users with the `admin` role (its bulk-close workflow remains an admin tool, separate from the per-user close CTA inside the status banner).
- The duplicate inline status indicators on `Dashboard.vue`, `DailyEntries.vue`, `CashTransactions.vue`, and `CashRegister.vue` are removed. Each page keeps its domain content (totals, transactions, entries) but no longer renders its own status alert.
- `DashboardController` and `ReportsController` are updated to use `CashRegisterStatus::current()` instead of `where('status', 'open')`, so the API payload the dashboard consumes matches the composable's model.
- The `/caixa` page (when state is stale) renders a focused stale-resolution card below the global banner, with date, opener, opening amount, current expected amount, and a prominent "Fechar Caixa" CTA that opens the unified close modal (see ADR-002).
- The `CashRegister.vue` page's misleading "Caixa fechado / Abrir Caixa" empty state is replaced by an explicit "Nenhum caixa aberto" message, only shown when state is genuinely `closed`.

## Alternatives Considered

### Alternative 1: Standardize the inline indicators visually, keep them page-local

- **Description**: Re-skin the inline banners on each page to use the same green/amber/gray palette and the same three-state copy as `CashRegisterStatusBanner`. No global banner.
- **Pros**: No layout change. Each page owns its own status region.
- **Cons**: Does not fix the underlying API/state divergence (the dashboard controller still returns stale as "open"). Risks future drift as more pages are added. The user complaint is exactly that the same status shows differently across pages — fixing the colors does not fix the source.
- **Why rejected**: The root cause is multiple state sources, not multiple visual treatments. Addressing the visuals alone leaves the divergence in place.

### Alternative 2: Compact pill in the top navigation

- **Description**: A small persistent pill in the nav header (e.g., "🟢 Caixa aberto · R$ X" or "🟡 Stale"). No full-width banner.
- **Pros**: Minimal real estate, always visible, looks modern.
- **Cons**: Less room for the call to action (close CTA, justification input, link to the page). The current banner is the right size to host the close-stale CTA without consuming nav space. A pill is a Phase 3 option, not an MVP choice.
- **Why rejected**: The close-stale CTA needs a visible button + a copy area for the "Caixa de DD/MM" context. A nav pill would either need to expand into a popover (more code) or live alongside the banner (redundant).

## Consequences

### Positive

- One component, one state model, one API source. The "alerts divergem" complaint is structurally eliminated.
- New pages automatically participate in the global status without each page author needing to remember to add a status alert.
- The dashboard, the entradas page, and the transações page stop telling the user "Caixa aberto" while the action buttons are disabled.

### Negative

- The global banner is rendered on every page, adding vertical space to short pages (e.g., the home page). For an admin-facing internal tool, this is acceptable; it would be a non-starter for a public marketing page.
- The `CashRegister.vue` page now has two states (closed: empty card; open: full view) plus a stale case. The conditional logic in the page template grows but stays inside one file.
- The `DashboardController` change touches the API payload shape (the `open_cash_register` field is now derived from `CashRegisterStatus::current()` and may carry a different status string). Any client reading the dashboard payload will see consistent values.

### Risks

- **Risk**: Other places in the codebase consume `dashboard.open_cash_register` and may break.
  - **Mitigation**: The change keeps the field present and adds a `state` attribute alongside `register`. Consumers that only check truthiness (`if (open_cash_register)`) keep working. A search across the frontend confirms only the dashboard's own template reads this field today.

- **Risk**: The global banner duplicates the close-stale CTA already present in `CashRegister.vue` for the stale case.
  - **Mitigation**: The banner's CTA navigates to `/caixa` (where the focused stale-resolution card lives), and the page's own CTA opens the modal directly. The two are complementary: the banner is the always-visible entry point; the page CTA is the in-context action.

## Implementation Notes

- Move the import of `CashRegisterStatusBanner` from per-page usage to `AppLayout.vue` and add it to the layout template.
- Keep the existing `CashRegisterStaleCleanupBanner` import in `AppLayout.vue` for admins, but remove the admin-only close-stale modal that lives inside `CashRegisterStatusBanner.vue` and instead route the banner's close action to the unified close modal on `/caixa` (open in modal mode, or navigate).
- Remove the inline alert blocks from `Dashboard.vue`, `DailyEntries.vue`, `CashTransactions.vue`, and `CashRegister.vue`.
- Replace `DashboardController::invoke` and `ReportsController::__invoke` `where('status', 'open')` queries with `CashRegisterStatus::current()`.
- Update `Dashboard.vue` to derive its indicator exclusively from the global banner (drop the local status block).
- Add the focused stale-resolution card to `CashRegister.vue` for `state === 'stale'`.
- Add tests asserting that `GET /api/dashboard` returns `state = 'stale'` when an open register is from a previous business day, and that the global banner renders consistently across pages.

## References

- `resources/js/Layouts/AppLayout.vue:140` — current global mount of `CashRegisterStaleCleanupBanner`
- `resources/js/Components/CashRegisterStatusBanner.vue` — three-state banner
- `resources/js/Pages/Dashboard.vue:161-172` — local green alert
- `resources/js/Pages/DailyEntries.vue:314-325` — local green alert
- `resources/js/Pages/CashTransactions.vue:189-200` — local green alert
- `resources/js/Pages/CashRegister.vue:178-186` — misleading empty state
- `app/Http/Controllers/Api/DashboardController.php:22-23` — `where('status', 'open')` without business-day filter
- `app/Http/Controllers/Api/ReportsController.php:135-137` — same issue, plus the non-existent `opened_at` column
- `app/Services/CashRegisterStatus.php` — canonical state machine
