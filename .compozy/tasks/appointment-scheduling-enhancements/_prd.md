# PRD: Appointment Scheduling Enhancements

## Overview

The Neezor appointment form (`/agenda`) currently uses a flat service selector and surfaces sold packages only through a post-create modal that asks the receptionist to consume a session. This works for single appointments but creates three concrete problems for package-driven businesses:

- **Slow package scheduling.** Booking a 4-session package requires the receptionist to manually create four separate appointments, four weeks apart. Each creation repeats the same fields and risks date mistakes.
- **No session-level visibility.** Neither the appointment card nor the agenda list shows which session of a package an appointment represents (e.g., "2/4"). Receptionists and customers cannot easily see progress.
- **Hidden service catalog.** The `Service` ↔ `ServiceCategory` relationship already exists but is invisible in the appointment flow; receptionists scan a flat list of all services to find what they want.

This feature introduces four product capabilities: services grouped by category in the new-appointment form, sold packages selectable as a first-class scheduling option, inline auto-scheduling of all sessions in a package series at creation time, and responsive appointment cards that adapt their density and content to the device screen size. The first session's service, professional, and date drive the rest of the series; the receptionist sees a preview of the additional sessions before saving. Each session is consumed at scheduling time, displayed with its session number, and reschedules independently of the others. Appointment cards condense to a scannable chip on mobile, show full details on tablet/desktop, and reflow into a 2-column grid on large monitors.

## Goals

- **G1.** Reduce the time to schedule a full N-session package from O(N) form submissions to a single submission.
- **G2.** Make package session progress visible at-a-glance on every appointment linked to a sold package.
- **G3.** Reduce visual scanning cost when picking a service in the appointment form, by grouping services by category.
- **G4.** Preserve all existing appointment creation paths (single services, no package involved) without regression.
- **G5.** Keep the new feature additive to the existing form, not a redesign.
- **G6.** Make appointment cards scannable on mobile, detailed on tablet/desktop, and dense on large screens.

## User Stories

### Receptionist

- **As a receptionist**, I want to see services grouped by category in the new-appointment form so that I can find the right service without scrolling through the entire catalog.
- **As a receptionist**, I want to see a "Use a package session" option when the selected customer has an available package so that I can apply the package without re-entering data in a separate modal.
- **As a receptionist**, I want to see a preview of all sessions that will be created before I save, so that I can verify the dates and the customer is OK with the proposed schedule.
- **As a receptionist**, I want all N sessions of a package to be created in a single save, so that I do not repeat the form N times.
- **As a receptionist**, I want each session to be reschedulable independently, so that I can adapt to one-off customer changes (travel, illness) without touching the rest of the series.
- **As a receptionist**, I want to see a conflict indicator when an auto-scheduled session lands on a day the professional is off or a slot is already booked, so that I can reschedule the affected session right away.
- **As a receptionist**, I want to see the session number (e.g., "1/4") on every appointment card and in the agenda list, so that I can quickly orient myself and the customer.

### Customer (indirect beneficiary)

- **As a customer**, I want the salon to know which session of my package my appointment is, so that I do not have to explain it every time.
- **As a customer**, I want my full series of sessions to be scheduled in one go, so that I do not have to call back four times to book the rest.

### Admin

- **As an admin**, I want the system to surface how many package sessions are already scheduled and how many remain, so that I can audit adherence to the agreed cadence.

### Receptionist (Responsive Cards)

- **As a receptionist**, I want appointment cards to show only the essential info (time, customer, service, professional, status) on my phone so I can scan the day's schedule without horizontal scrolling.
- **As a receptionist**, I want the full appointment card with all details and status actions on my tablet and desktop so I can manage appointments efficiently.
- **As a receptionist**, I want the day view to show two cards side-by-side on my large monitor so I can see more appointments at once.

## Core Features

### F1 — Services Grouped by Category in the New-Appointment Form

- **What it does:** Replaces the current flat `<select>` with a category-grouped picker. Services are organized under their assigned `ServiceCategory` records. Services with no category appear in a default "Other" group.
- **Why it matters:** Reduces visual scanning and surfaces the existing service categorization work to the receptionist for the first time.
- **Behavior:**
  - Categories are listed in alphabetical order.
  - Within each category, services are listed in alphabetical order, showing name, duration, and price.
  - The picker supports type-to-search across all services regardless of category grouping.
  - The currently selected service remains highlighted.
  - All existing appointment creation paths (no package involved) continue to work.

### F2 — "Use a Package Session" Toggle

- **What it does:** When the selected customer has at least one active `ServicePackagePurchase` with `sessions_remaining > 0`, a toggle appears above the service picker. Enabling the toggle binds the appointment to one of the customer's packages and pre-fills the service from that package. The receptionist confirms before saving.
- **Why it matters:** Makes packages a first-class scheduling option without forcing the receptionist to remember to consume a session after creation (the current "use package credit?" modal pattern).
- **Behavior:**
  - Toggle visibility: shown only after a customer is selected and the customer has at least one active purchase.
  - When the customer has multiple active packages, the toggle opens a small selector listing each package with `name (X remaining)`. The receptionist picks one.
  - Enabling the toggle pre-fills the service picker with the chosen package's "bound" service (see F3 — same service for all sessions) and locks the service picker. The receptionist can unlock it (e.g., for a different service within a service-agnostic package), but the unlocked selection still applies to all sessions.
  - Disabling the toggle unbinds the appointment from the package. The service picker becomes editable. If auto-scheduled sessions have already been previewed, they are removed from the preview.
  - The package session is consumed (decremented from `sessions_remaining`) at appointment creation, reusing the existing `PackageService::useSession` flow.

### F3 — Inline Auto-Schedule of Remaining Sessions with Preview

- **What it does:** When the appointment is bound to a package (F2 enabled), the form shows a preview panel listing the additional sessions that will be created. Each entry shows the proposed date, the same professional, and the same service. The receptionist confirms and saves once; the system creates all N appointments atomically.
- **Why it matters:** Eliminates the N-fold repetition of the appointment form for a package series.
- **Behavior:**
  - The preview lists session 1 (current date) and sessions 2..N at +7 days each.
  - Each preview entry shows date, day of week, time of day (copied from session 1), professional, and service.
  - If a proposed date for a session creates a conflict (professional off, slot occupied), the preview entry is highlighted in red with a "Conflict — needs reschedule" label. The appointment is still created (see ADR-002); the receptionist reschedules the flagged sessions after the form saves.
  - The receptionist cannot edit the preview dates inline. The "Edit dates" action is intentionally deferred to after creation (the receptionist can reschedule each session independently using the existing appointment-edit flow).
  - Saving the form creates all N appointments in a single transaction. If any creation fails, none are persisted.

### F4 — Session Number Display (e.g., "1/4")

- **What it does:** Every appointment linked to a sold package (via `package_purchase_id`) displays a "session N/M" badge. The badge appears in the appointment card on the agenda and in the agenda list view.
- **Why it matters:** Makes package progress visible at-a-glance for the receptionist and the customer.
- **Behavior:**
  - The badge is computed at the API layer: `session_number = position of this appointment within the package's series, sorted by date; sessions_total = package's sessions_quantity`.
  - The badge color matches the service's category color (if any), with a default accent when no color is set.
  - The badge is hidden for appointments that are not linked to a package.
  - The badge is also visible on the appointment detail (modal) view.

### F5 — Per-Session Reschedule (No Cascade)

- **What it does:** Rescheduling a session within a package series moves only that session. Other sessions in the series are not affected.
- **Why it matters:** Matches the universal industry pattern (Fresha, Vagaro) and lets receptionists adapt to one-off customer changes without cascading edits.
- **Behavior:**
  - The receptionist uses the existing appointment-edit flow to change the date/time of a single session.
  - If the new date conflicts with the next session in the series (less than 7 days later), the receptionist sees a non-blocking warning: "This session is now less than 7 days from session N+1. Continue?"
  - No automatic shift of later sessions.

### F6 — Conflict Indicator on Auto-Scheduled Sessions

- **What it does:** Each appointment that was auto-scheduled (i.e., not the first session of the series) and was created in a conflicting slot is marked with a red badge in the agenda. The receptionist can click the badge to reschedule that session.
- **Why it matters:** Conflicts are easy to miss in a long agenda; a visible badge prevents orphaned "needs attention" appointments from accumulating.
- **Behavior:**
  - Conflicts are detected at creation time (proposed date matches an existing non-cancelled appointment for the same professional, or the proposed date falls outside the professional's working hours if those are tracked).
  - The badge persists until the receptionist reschedules the session.
  - Clicking the badge opens the existing appointment-edit modal with the date field focused.

### F7 — Responsive Appointment Cards

- **What it does:** Appointment cards adapt their layout and density to the device screen size. On mobile (<768px), cards condense to a horizontal "chip" showing Time, Customer, Service, Professional, and Status badge. On tablet/desktop (≥768px), the full card with all details and status action buttons is shown. On large screens (≥1280px), the day view area reflows into a 2-column grid so two cards sit side-by-side.
- **Why it matters:** The current fixed horizontal card is cramped on mobile and wastes horizontal space on large monitors. Responsive cards make the agenda usable across all devices without horizontal scrolling or wasted space.
- **Behavior:**
  - **Mobile (< md, 768px):** Chip card — single flex row, tighter padding (`px-3 py-2`), no labels, status action buttons hidden (tap card to open detail modal for actions).
  - **Tablet/Desktop (≥ md, 768px):** Full card — current layout with time column, full details, status action buttons (Confirmar, Iniciar, Finalizar, etc.), edit/delete icons.
  - **Large Desktop (≥ xl, 1280px):** Day view container switches to `grid-cols-2` — two cards per row, `gap-3`.
  - Session-number badge (F4) and conflict badge (F6) are visible in both chip and full card variants.
  - The chip card is read-only summary; status transitions (confirm, start, complete, cancel, no-show) are done via the detail modal opened by tapping the card.

## User Experience

### Primary journey — receptionist schedules a 4-session package

1. Receptionist opens `/agenda` and clicks "New appointment."
2. Form opens. Receptionist picks the customer.
3. Because the customer has an active 4-session package, the **"Use a package session"** toggle appears above the service picker. The service picker is empty at first (waiting for the toggle to be enabled or the receptionist to pick a service directly).
4. Receptionist enables the toggle. A small selector shows "Pacote Manicure (3 remaining)" (or similar). Receptionist picks it.
5. The service picker auto-fills with the service bound to the package (e.g., "Manicure — 60 min — R$ 50"). The professional picker remains available but defaults to the package's "preferred professional" if one is set, otherwise the previously selected professional.
6. Receptionist picks the date and time for session 1 (e.g., Mon Mar 4, 10:00).
7. The **preview panel** appears below the form, listing all 4 sessions: Mar 4, Mar 11, Mar 18, Mar 25 — all at 10:00 with the same professional.
8. Receptionist clicks "Save."
9. The system creates all 4 appointments in a single transaction and closes the form. The agenda now shows 4 new appointment cards, each with a session-number badge: "1/4," "2/4," "3/4," "4/4."
10. If any of sessions 2..4 land on a conflict, those cards are flagged with the red conflict badge.

### Primary journey — single service, no package

1. Receptionist opens `/agenda` and clicks "New appointment."
2. Form opens. Receptionist picks the customer.
3. The customer has no active packages, so the **"Use a package session"** toggle does not appear.
4. The service picker is grouped by category. Receptionist expands the "Cabelo" category, picks "Escova — 45 min — R$ 80."
5. Receptionist picks the date, time, and professional, and saves. The flow is identical to today, except for the category grouping.

### Reschedule journey

1. Receptionist clicks on session 2/4 in the agenda.
2. The appointment-edit modal opens. Receptionist changes the date from Mar 11 to Mar 12.
3. A non-blocking warning appears: "This session is now less than 7 days from session 3/4 (Mar 18). Continue?" Receptionist confirms.
4. Session 2/4 moves to Mar 12. Sessions 3/4 and 4/4 are not affected. The session-number badge on the rescheduled appointment is updated if the chronological order changed (e.g., if Mar 12 is now after Mar 18, the badge would update to 3/4, 2/4, 4/4 — but only if the reschedule actually changes the position).

### UX considerations

- **Discoverability of the toggle:** A small info icon next to the toggle explains: "Use one of [customer name]'s available package sessions. The remaining sessions will be scheduled automatically, 7 days apart."
- **Discoverability of session number:** A legend at the top of the agenda (collapsible, hidden after first use) explains the badge: "Sessions of a package are numbered (e.g., 2/4) to track progress."
- **Accessibility:** Category sections are `<details>`/`<summary>` collapsible elements, keyboard-navigable. Session-number badge has a textual label for screen readers ("Session 1 of 4"). Conflict badge has `aria-live="polite"` announcement on first display.
- **Mobile:** Form remains modal-based and responsive. The preview panel collapses into a tap-to-expand summary on narrow viewports.
- **Onboarding:** First-time use shows a one-time tooltip on the toggle: "New: schedule a full package series in one save." Dismissable.

### Responsive Cards UX

- **Mobile chip view:** Receptionist sees a compact horizontal row per appointment — time on the left, customer + service + professional in the middle, status badge on the right. Tapping the chip opens the existing appointment detail modal (which already has edit, status actions, and delete). No status action buttons on the chip itself.
- **Tablet/Desktop full view:** Current card layout preserved — time column, full details, inline status action buttons, edit/delete icons.
- **Large desktop 2-column grid:** Two cards per row, same full card content. Odd appointment counts leave the last card full-width (CSS Grid auto-placement).
- **Transition:** Smooth CSS transition on card resize; no layout shift when crossing breakpoints.
- **Session badge + conflict badge:** Both badges render in chip and full variants with appropriate sizing (smaller in chip, normal in full).

## High-Level Technical Constraints

- All appointments continue to respect the existing multi-tenant `organization_id` scoping via the `BelongsToOrganization` trait and global scope.
- The session-consumption flow at creation time must use the existing `PackageService::useSession` method to preserve the lock-and-decrement semantics, including the `ServicePackageUsage` audit row.
- All N appointments created in a single save must be persisted atomically. A partial creation (e.g., 1 of 4 saved) is not acceptable.
- The `Appointment` ↔ `ServicePackagePurchase` linkage must remain queryable for the session-number computation. The existing `appointments.package_purchase_id` column is the source of truth; the badge is derived, not stored.
- The category-grouped service picker reuses the existing `GET /api/service-categories` endpoint (no new endpoint needed).
- The toggle's "list customer's active purchases" call uses a filtered variant of the existing `ServicePackagePurchaseController::index` (new `?customer_id=...&active=true` filter).
- The feature must remain additive: existing API consumers (e.g., the legacy "use package credit?" modal) continue to work for any path that does not use the new toggle.
- Performance: the auto-schedule preview is computed client-side from a 7-day rule; the actual server-side creation completes within a single request that takes no more than 2× the time of a single-appointment creation.
- Responsive cards are implemented purely in Vue/Tailwind (conditional classes, CSS Grid on the day view container). No API changes required.
- Breakpoints follow existing codebase convention: `md:` (768px) for chip↔full card, `xl:` (1280px) for 2-column grid.
- Consider extracting a shared `AppointmentCard.vue` component with `isCompact` prop to avoid duplication between chip and full variants.

## Non-Goals (Out of Scope)

- **Configurable cadence.** The 7-day interval is fixed for all packages in MVP. Per-template cadence (3, 14, 30 days) is a Phase 2 enhancement.
- **Different service per session.** All sessions in a series use the service chosen for session 1. Per-session service selection is a Phase 2 enhancement.
- **Different professional per session during auto-schedule.** All sessions use the professional chosen for session 1. Per-session professional reassignment after creation is allowed (via the existing appointment-edit flow) but the auto-schedule preview does not prompt for it.
- **Auto-recredit on cancel/no-show.** A no-show or cancelled session is not automatically returned to the customer's `sessions_remaining`. Manual recredit (a future "Re-credit session" action on the appointment card) is a Phase 2 enhancement.
- **Cascading reschedule.** Rescheduling one session does not shift the others. A "reset series to original cadence" action is a Phase 2 enhancement.
- **Drag-to-reschedule on the agenda calendar.** The feature uses the existing edit-modal flow. Drag-to-reschedule is unrelated to this PRD.
- **Customer-facing self-service booking.** The receptionist creates all appointments. Online customer self-service booking is out of scope.
- **Conflict pre-check before save.** The system does not block creation on conflicts; it flags them. A "block on conflict" mode is a Phase 2 enhancement.
- **Configurable preview count.** The preview always shows all N sessions. There is no "preview first 3 only" option.

## Phased Rollout Plan

### MVP (Phase 1)

- F1: Services grouped by category in the new-appointment form (always on, regardless of package).
- F2: "Use a package session" toggle with single-package selector and lock/unlock behavior.
- F3: Inline auto-schedule of remaining sessions with preview.
- F4: Session-number badge on appointment cards and list.
- F5: Per-session reschedule via the existing edit flow.
- F6: Conflict badge on auto-scheduled sessions that landed on a conflict.
- F7: Responsive appointment cards (chip on mobile, full on tablet/desktop, 2-column grid on xl+).

**Success criteria to proceed to Phase 2:**
- Receptionists can schedule a 4-session package series in a single form submission (target: ≤ 30 seconds from "New appointment" to "saved").
- ≥ 80% of newly created package-series appointments are created via the new toggle flow within 30 days of launch (proxy: the toggle is preferred over the legacy modal).
- Conflict rate ≤ 20% of auto-scheduled sessions (proxy: most auto-scheduled sessions land on a clean slot; conflicts are an exception).
- Zero data inconsistencies in the session-number badge across the test matrix.
- Existing appointment creation paths (no package involved) continue to work without regression.

### Phase 2

- **Configurable cadence** per `ServicePackageTemplate` (3, 7, 14, 30 days).
- **Per-session professional reassignment during auto-schedule** (optional professional per session in the preview).
- **Auto-recredit on cancel/no-show** with a "recredit this session" banner on the appointment card.
- **"Reset series to original cadence"** action when drift accumulates.
- **"Re-credit all"** action when the entire series is cancelled.
- **Package progress widget on the customer profile** (e.g., "3/4 used, next session Mar 25").
- **Conflict pre-check** option (block creation on conflict vs. flag).

**Success criteria for Phase 2:**
- ≥ 50% of new package sales use a non-7-day cadence (proxy: the configurable feature is being adopted).
- No-show auto-recredit correctly returns sessions to `sessions_remaining` in ≥ 95% of cases.
- The package progress widget is used by ≥ 30% of receptionists looking up a customer profile in the 30 days following launch.

### Phase 3

- **Per-session service change** (allow mixing services across the series).
- **Multi-package series** (e.g., a 4-session package where sessions 1-2 are Manicure and 3-4 are Pedicure).
- **Customer-facing self-service rescheduling** of package sessions (online portal).
- **Predictive cadence suggestions** ("Based on [customer name]'s history, schedule every 14 days instead of 7").

**Long-term success criteria:**
- Package series can be configured with mixed services and professionals across sessions.
- The system can suggest cadences based on customer behavior.
- Customers can self-serve package session reschedules through an online portal.

## Success Metrics

- **Adoption:** ≥ 80% of newly created package-series appointments in the first 30 days are created via the new toggle (vs. the legacy post-create modal).
- **Speed:** Median time to create a 4-session package series ≤ 30 seconds (from "New appointment" click to form-saved confirmation).
- **Conflict rate:** ≤ 20% of auto-scheduled sessions land on a conflict in steady state.
- **Visibility:** 100% of appointments linked to a sold package display a session-number badge in the agenda (zero missing badges).
- **Quality:** Zero data inconsistencies in session-number computation (badge always matches chronological position within the series).
- **Satisfaction:** Receptionist NPS for the new appointment flow ≥ +30 within 60 days of launch (in-app 1-question survey).
- **Efficiency proxy:** Average number of form submissions per package series drops from ~4 (today) to 1 (post-MVP) within 30 days.
- **Mobile usability:** Zero horizontal scroll on agenda at 375px viewport; all essential fields (time, customer, service, professional, status) visible without tapping.
- **Desktop density:** ≥ 2 appointments visible side-by-side on 1280px+ viewport without horizontal scroll.

## Risks and Mitigations

| Risk | Impact | Mitigation |
|---|---|---|
| Receptionist toggles the package mode accidentally and creates a package-bound appointment they did not intend. | Medium | Toggle is clearly labeled ("Use a package session"). Preview lists all sessions that will be created before save. The package session is consumed only after the form is saved, not when the toggle is enabled. |
| Auto-schedule produces many conflicts (e.g., the salon is fully booked 7 days in advance). Receptionist must reschedule each one. | High | F6 surfaces a red conflict badge on each affected appointment. The reception workflow is to "save the series, then reschedule the reds." UX banner on the first conflict after save explains the workflow. |
| Customers no-show or cancel sessions, and the salon wants to recover the session credit. The MVP does not auto-recredit. | Medium | A non-blocking banner on the no-show appointment card reminds the receptionist: "Session 2/4 of [package] is marked as no-show. Re-credit?" Phase 2 adds a one-click recredit action. |
| Session-number badge is wrong because of edge cases (e.g., a rescheduled session swaps chronological position with another session). | Low | The session number is computed at the API layer from the chronological sort of the package's appointments. Tested in the API test matrix. If a swap happens, the badge updates automatically on next page load. |
| Receptionist changes the service or professional on a session after auto-schedule, and the series becomes inconsistent. | Low | Documented as expected behavior. The service/professional is "snapshotted" on each appointment, so per-session edits are valid and do not affect other sessions. |
| Atomic creation of N appointments fails halfway through. | High | The server-side creation is wrapped in a single `DB::transaction`. If any appointment fails, none are persisted. The receptionist sees an error and can retry. The `PackageService::useSession` call is also transactional. |
| Receptionist does not realize the customer has an active package and creates a single-service appointment, leaving the package unused. | Low | The "Use a package session" toggle is prominent and only appears when the customer has an active package. A small info icon explains it. The legacy post-create modal continues to be available as a safety net (in case the receptionist misses the toggle). |
| Competitor parity: Booksy, GlossGenius, Vagaro, and Fresha all have richer package-booking features (per-session service change, online self-service). | Medium (strategic) | MVP matches the basic feature set. Phase 2 closes the gap on configurable cadence and recredit. Phase 3 closes the gap on multi-service series and self-service. |
| Chip view on mobile hides status action buttons (Confirmar, Iniciar, Finalizar). Receptionist may not know how to advance status. | Medium | Chip card is tappable — opens the existing detail modal which already has all status actions. Visual affordance (ripple/tap highlight) indicates interactivity. |
| 2-column grid on xl+ creates narrow cards; long service/professional names wrap awkwardly. | Low | CSS `truncate` on name fields; tooltip on hover shows full text. Acceptable trade-off for density. |
| Maintaining two card variants (chip + full) increases frontend maintenance burden. | Low | Extract shared `AppointmentCard.vue` component with `isCompact` prop. Both variants render from same data, reducing duplication. |

## Architecture Decision Records

- [ADR-001: Unified Appointment Form with Package as Payment Option](adrs/adr-001.md) — Single-form approach with the package as a toggle above the service picker, instead of tabbed or customer-first alternatives.
- [ADR-002: Package Session Series Model](adrs/adr-002.md) — Fixed 7-day interval, same service and professional for all sessions, scheduling-time consumption, per-session reschedule, conflict-flag-and-reschedule, and inline creation of all N sessions.
- [ADR-003: Responsive Appointment Cards](adrs/adr-003.md) — Content-adaptive cards: chip view on mobile (<768px), full card on tablet/desktop (≥768px), 2-column grid on large screens (≥1280px).

## Open Questions

- **Should the toggle be hidden when the customer has zero active packages, or should it always be visible (greyed out, with a tooltip)?** Recommendation: hidden when zero active packages; visible (and active) otherwise. Confirmed during clarification that visibility is conditional.
- **When the customer has multiple active packages, should the toggle default to the package with the most remaining sessions, or always force the receptionist to pick?** Recommendation: default to the package with the most remaining sessions (FIFO-ish, matches the current `PackageService::getActivePurchaseForCustomer` behavior). Receptionist can override. To be confirmed in UX review.
- **What happens to a customer who no-shows on session 2/4?** MVP does not auto-recredit. The receptionist must manually recredit (no UI in MVP; the package `sessions_remaining` would need a manual increment). Phase 2 adds a recredit banner. **This is the highest-priority open question for Phase 2.**
- **When the receptionist cancels the entire series, should all sessions be re-credited, or only the unused ones?** MVP behavior: none are re-credited. Phase 2 will add a "cancel and recredit all" action. To be confirmed by product owner.
- **Does the session-number badge show on the customer's profile in MVP, or only in the agenda?** Recommendation: only in the agenda for MVP. Profile widget is Phase 2.
- **Should the auto-schedule preview show on the appointment-edit modal when the receptionist changes a session date, or only in the new-appointment form?** Recommendation: only in the new-appointment form. The edit modal keeps the existing single-session UX.
- **What is the exact data shape of the conflict response (which fields are returned to the front-end)?** To be defined in the TechSpec.
- **Should the session-number badge color match the service category color, even if no explicit color is set in MVP?** Recommendation: use a default accent color in MVP; per-category colors are a Phase 3 enhancement.
- **Is the "reset series to original cadence" action in scope for MVP, or strictly Phase 2?** Recommendation: strictly Phase 2. MVP is intentionally per-session reschedule only.
- **Should the chip card on mobile show a visual indicator (e.g., chevron) that it's tappable?** Recommendation: yes, a subtle `PhCaretRight` or ripple effect. To be confirmed in UI review.
- **Should the 2-column grid on xl+ apply to all days or only days with ≥2 appointments?** Recommendation: always apply; empty grid slots are fine. CSS Grid handles this naturally.
