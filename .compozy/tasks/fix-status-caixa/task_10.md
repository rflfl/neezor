---
status: completed
title: Stale-data cleanup banner (one-time admin banner)
type: frontend
complexity: medium
dependencies:
  - task_03
  - task_08
---

# Task 10: Stale-data cleanup banner (one-time admin banner)

## Overview

Build the one-time data-cleanup banner for existing stale opens. After the release, any `cash_register` row with `status = 'open'` and `open_date < today` is a leftover from before the fix. The banner surfaces these registers to admins on every cash-related page and offers a one-click "close all stale" action that closes them with a single shared reason. The banner disappears when no stale registers remain. The new `GET /api/cash-registers/stale` endpoint (task 03) drives it.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create the component `resources/js/Components/CashRegisterStaleCleanupBanner.vue`
- MUST read the stale list from `GET /api/cash-registers/stale` on mount (admin-only endpoint; the component is mounted only on admin pages)
- MUST NOT render anything for non-admin users
- MUST NOT render anything when the stale list is empty
- MUST show a list of stale registers with their `open_date`, `open_time`, and `expected_amount`
- MUST offer a "Fechar todos com uma justificativa" action that:
  - Opens a confirmation modal with a single shared reason (textarea, min 5 chars)
  - On confirm, calls `PUT /api/cash-registers/{id}/close-stale` for EACH register in the list, sequentially
  - Reports progress (e.g., "Fechando 2 de 3…") in the modal
  - On all success, re-fetches the stale list and closes the modal
  - On any failure, shows the error and stops the loop (does not retry the rest)
- MUST call `useCashRegisterStatus().applyOpenChange({ state: 'closed' })` after each successful close (to keep the page's status indicator consistent)
- MUST be a `<script setup lang="ts">` component (matches the project pattern)
- MUST NOT introduce a new npm dependency
- MUST be mounted in `AppLayout.vue` (or in each cash page individually) — design decision: mount in `AppLayout.vue` for visibility on every page, gated by `usePage().props.auth.user.role === 'admin'`
- SHOULD use the same Phosphor icon pattern (`PhWarningCircle`, `PhX`) and Tailwind class palette as the other banners
</requirements>

## Subtasks
- [x] 10.1 Create `resources/js/Components/CashRegisterStaleCleanupBanner.vue` with the stale-list rendering and the bulk-close modal
- [x] 10.2 Mount the banner in `resources/js/Layouts/AppLayout.vue`, gated by `usePage().props.auth.user.role === 'admin'`
- [x] 10.3 Wire the bulk-close action to the `PUT /api/cash-registers/{id}/close-stale` endpoint in a loop, with progress reporting
- [x] 10.4 Verify the component compiles via `npm run build`
- [x] 10.5 Verify the component passes the import-casing check via `npm run check:imports`

## Implementation Details

The bulk-close action calls the endpoint sequentially (not in parallel) to avoid race conditions on the same DB row. Each call's success updates the composable's state; the page's status indicator updates on the next reactive tick.

The progress reporting is a simple counter: `Fechando ${completed} de ${total}…`. The modal is disabled (no close button) during the loop to prevent the user from interrupting mid-loop.

The banner's mount-once-per-session design is OPTIONAL — a future enhancement can use `localStorage` to remember "the admin dismissed the banner today", but the MVP always re-fetches on every page mount. The endpoint is cheap (returns a small array).

The design decision to mount in `AppLayout.vue` means the banner appears on every page, not just cash-related pages. This is intentional per the PRD: the data cleanup is a global concern for the admin, and surfacing it on the dashboard increases the chance of reconciliation.

### Relevant Files
- `resources/js/Components/CashRegisterStaleCleanupBanner.vue` — new file (~120 lines)
- `resources/js/Layouts/AppLayout.vue` — target file. Add the banner mount at the top of the template, gated by the admin role.
- `resources/js/composables/useCashRegisterStatus.ts` — read-only (used for `applyOpenChange()`)
- `resources/js/composables/useApi.ts` — read-only (the `get`/`put` helpers)

### Dependent Files
- `app/Http/Controllers/Api/CashRegisterController.php` — read-only (the `stale` endpoint from task 03).
- `app/Policies/CashRegisterPolicy.php` — read-only (the `viewStale` method from task 03).

### Related ADRs
- [ADR-001: Single Source of Truth for Cash Register Status](../adrs/adr-001.md) — the data-cleanup requirement is part of the product decision.

## Deliverables
- `resources/js/Components/CashRegisterStaleCleanupBanner.vue` with the bulk-close action
- `resources/js/Layouts/AppLayout.vue` updated to mount the banner (admin-gated)
- `npm run build` exits 0
- `npm run check:imports` exits 0
- Manual smoke test confirming the banner appears for admins with stale registers and disappears when there are none
- Unit tests with 80%+ coverage **(REQUIRED)** — N/A; no Vitest infrastructure
- Integration tests for [feature] **(REQUIRED)** — N/A; the backend tests for the `stale` and `close-stale` endpoints are owned by task 03

## Tests
- Unit tests:
  - [ ] N/A — no Vitest infrastructure
- Integration tests:
  - [ ] `npm run build` → exits 0
  - [ ] `npm run check:imports` → exits 0
- Manual smoke tests:
  - [ ] As admin, with 2 stale registers in the DB, navigate to the dashboard → banner appears listing both
  - [ ] As admin, with 0 stale registers, navigate to the dashboard → banner does not appear
  - [ ] As attendant (not admin), navigate to the dashboard → banner does not appear (even with stale registers in the DB)
  - [ ] Click "Fechar todos com uma justificativa", enter a 5+ char reason, confirm → modal shows progress, all registers are closed, banner disappears
  - [ ] Click "Fechar todos", enter a 3-char reason, click confirm → inline error appears, modal stays open
  - [ ] With 1 stale register whose `close-stale` endpoint returns 403 (e.g., user lost admin role mid-loop), the modal shows the error and stops the loop
- Test coverage target: N/A
- All tests must pass

## Success Criteria
- The banner is admin-gated and shows the stale-register list
- The bulk-close action closes all stale registers sequentially with a single shared reason
- The banner disappears when no stale registers remain
- The component is mounted in `AppLayout.vue` and is visible on every page
- `npm run build` exits 0
- `npm run check:imports` exits 0
- `composer run test` exits 0 (no backend regression)
