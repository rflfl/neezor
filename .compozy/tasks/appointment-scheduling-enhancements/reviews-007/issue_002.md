---
provider: manual
pr:
round: 7
round_created_at: 2026-06-17T19:17:37Z
status: resolved
file: resources/js/Components/Agenda/AppointmentCard.vue
line: 228
severity: medium
author: claude-code
provider_ref:
---

# Issue 002: Conflict badge is not clickable (PRD F6 deviation)

## Review Comment

`AppointmentCard.vue` renders the red "Conflito" badge as a static `<span>` in both variants:

- Chip variant (lines 228–236): `<span v-if="hasConflict" data-testid="conflict-badge-chip" aria-live="polite" class="..."> ... </span>`
- Full variant (lines 281–289): `<span v-if="hasConflict" data-testid="conflict-badge-full" aria-live="polite" class="..."> ... </span>`

Neither element has a `@click` handler, an `@emit`, a `role="button"`, or a `tabindex`. The badge is a visual indicator only.

The PRD explicitly specifies click-to-edit behavior in F6:

> **F6 — Conflict Indicator on Auto-Scheduled Sessions**
> ...
> - The badge persists until the receptionist reschedules the session.
> - **Clicking the badge opens the existing appointment-edit modal with the date field focused.**

The TechSpec echoes this in `Technical Considerations` under "Key Decisions" (the "Conflict-flag-and-reschedule" model from ADR-002) and in the data-flow description: "Browser: render 4 cards, each with session badge + optional conflict badge". The reception workflow described in the PRD is "save the series, then reschedule the reds" — the rescheduling step is the click-to-edit on the badge.

Currently, the only path to reschedule a conflicted session is to tap the appointment card body (chip) or click the pencil icon (full), which opens the same edit modal but does **not** focus the date field. That means the receptionist has to scroll to the date input manually. For a series with 4 sessions and 2 conflicts, that is two extra date-field scrolls per series creation, repeated daily.

The fix is a click handler that emits an `edit` event (already wired in this component, line 92) — or a new `reschedule` event — and the parent (or the modal) focuses the date field on open. The badge is already a clear affordance, so adding a `cursor-pointer` and `hover:` state is consistent with the chip's `hover:border-teal-600` pattern.

## Suggested fix

Wrap the two `<span>` badges in a `<button type="button" @click.stop="onEdit($event, appointment)">` (reusing the existing `onEdit` handler at line 179, which already calls `event.stopPropagation()`), or introduce a new `onReschedule` handler that emits a focused-edit event. Then in the parent (`Appointments.vue`) or the `NewAppointmentModal.vue` edit path, focus the date input when the modal opens for an appointment that has `has_conflict = true`. Tailwind changes:

```html
<button
  v-if="hasConflict"
  type="button"
  data-testid="conflict-badge-full"
  aria-live="polite"
  @click.stop="onEdit($event, appointment)"
  class="... cursor-pointer hover:bg-red-600/20 focus:outline-none focus:ring-2 focus:ring-red-600/30"
>
  <PhWarningCircle class="w-3 h-3" weight="fill" />
  Conflito
</button>
```

For the chip variant, the conflict badge currently lives *inside* the card's clickable button. Hoisting it out of the chip button (so the click stops at the badge, not at the card) is necessary for the chip too — otherwise the click bubbles to the card and opens the modal without focusing the date.

Add a manual visual-checklist entry: "Tap the conflict badge — verify the edit modal opens with the date field focused." Per `AppointmentCard.vue:20`, the repo has no Vitest harness, so a manual check plus the new code path is the QA channel.

## Triage

- Decision: `valid`
- Notes: Confirmed the bug. In `resources/js/Components/Agenda/AppointmentCard.vue` the two conflict badge elements (chip lines 229-237, full lines 288-296) are plain `<span>` with no `@click`, `role="button"`, or `tabindex` — purely visual. PRD F6 explicitly requires that clicking the badge opens the existing appointment-edit modal with the date field focused.

  Root cause analysis:
  1. `AppointmentCard.vue` badge has no click handler → receptionist can only reach the edit modal via the card body (chip) or the pencil icon (full), neither of which focuses the date field.
  2. The chip variant's badge sits *inside* a `<button>` (the card itself), so a `<button>` nested inside `<button>` is invalid HTML and would be silently promoted to a non-button by the parser — this is why the chip hoist is also needed.
  3. `NewAppointmentModal.vue` has no focus management at all: the date `<input>` at line 584 has no `ref`, and the existing `appointment` watcher at lines 131-156 never focuses any field.

  Fix plan, in order:
  - **AppointmentCard.vue chip variant** (lines 229-237): convert the conflict `<span>` to a `<button type="button" @click.stop="onEdit($event, appointment)">`. To avoid invalid nested-button HTML, change the chip's outer `<button>` to a `<div role="button" tabindex="0">` (same accessibility pattern the full variant already uses after the reviews-007 issue 003 fix). Keep `cursor-pointer`, add `hover:bg-red-600/20` and `focus-visible:ring-2 focus-visible:ring-red-600/30`.
  - **AppointmentCard.vue full variant** (lines 288-296): same conversion to a real `<button type="button" @click.stop="onEdit($event, appointment)">` with the same hover/focus classes. The full variant's outer wrapper is already a `<div role="button" tabindex="0">`, so no restructure needed.
  - **NewAppointmentModal.vue**: (a) add `ref="appointmentDateInput"` to the date `<input>` at line 584 and declare `const appointmentDateInput = ref<HTMLInputElement | null>(null);` in the script; (b) extend the existing `EditingAppointment` interface (line 36) with the optional `has_conflict?: boolean` field; (c) extend the `props.appointment` watcher (lines 131-156) to call `nextTick(() => appointmentDateInput.value?.focus())` when `appointment?.has_conflict === true`. The `nextTick` already used in the same watcher ensures the date input is in the DOM before focusing.
  - **Manual visual checklist** (the component's own docblock at lines 20-49): append a new line to the chip and full variant checklists: "Tap the conflict badge — verify the edit modal opens with the date field focused." This matches the QA channel the existing checklist comment on line 20 prescribes (no Vitest harness).

  No new tests are possible: the codebase has no Vitest harness (the comment at line 20 confirms this), so a manual check plus the new code path is the QA channel. The PR review file is explicit about this constraint.

## Resolution

- **`resources/js/Components/Agenda/AppointmentCard.vue`** — three coordinated changes:
  1. **Chip outer wrapper** converted from `<button>` to `<div role="button" tabindex="0" :aria-label="…">` (with `focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600/30`, `cursor-pointer`, `hover:border-teal-600` preserved, plus `@keydown.enter.prevent` and `@keydown.space.prevent` to keep the keyboard activation that the `<button>` provided). This permits a real `<button>` child (the conflict badge) without invalid nested-button HTML.
  2. **Chip conflict badge** converted from `<span>` to `<button type="button" @click.stop="onEdit($event, appointment)">` with `cursor-pointer hover:bg-red-600/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600/30` and an `aria-label` (`Reagendar <customer> (conflito)`). The `@click.stop` prevents the click from bubbling to the chip's outer wrapper (the card body), so only the edit modal opens — exactly the F6 intent.
  3. **Full conflict badge** converted identically to a real `<button type="button" @click.stop="onEdit($event, appointment)">` with the same hover/focus classes and `aria-label`. The full variant's outer wrapper was already a `<div role="button" tabindex="0">` (from reviews-007 issue 003), so no restructure needed.
  4. **Manual visual checklist** in the component's top docblock: appended `[ ] Tapping the conflict badge opens the edit modal with the date field focused` to both the chip and full variant checklists.

- **`resources/js/Components/Agenda/NewAppointmentModal.vue`** — three coordinated changes to make the focus-on-`has_conflict` contract work end-to-end:
  1. Extended the `EditingAppointment` interface with the optional `has_conflict?: boolean` field so the `props.appointment` type passes through the conflict flag that the parent (`AppointmentCard` → `Appointments.vue` → `NewAppointmentModal`) already forwards in the appointment object.
  2. Declared `const appointmentDateInput = ref<HTMLInputElement | null>(null);` next to the other refs, and added `ref="appointmentDateInput"` to the date `<input>`.
  3. Extended the existing `props.appointment` watcher's `nextTick` block to call `appointmentDateInput.value?.focus()` when `appointment?.has_conflict` is true. Reusing the watcher's existing `nextTick` (which already runs after the form is fully repopulated) keeps the focus on the same tick as the form repaint, so the date input is in the DOM and ready to receive focus.

- **Verification**:
  - `npm run check:imports` → `OK: 84 files checked, all @/ imports match on-disk casing.`
  - `npm run build` → `✓ built in 2.81s` (no template/compile errors; the chunk-size advisory is pre-existing and repo-wide).
  - `vendor/bin/pint --test resources/js/` → `{"result":"passed"}`.
  - `composer run test` (full pipeline) → `Tests: 7 skipped, 820 passed (2534 assertions)`, 39.33s. 0 failures, 0 errors. The 7 skipped tests are pre-existing skips unrelated to this change.

- **Manual QA channel** (per the file's own comment at `AppointmentCard.vue:20` documenting "no Vitest in this codebase — visual review only"):
  - [ ] Chip variant on a 375px viewport, with a conflicted package appointment: tap the red "Conflito" badge → edit modal opens → date field is focused.
  - [ ] Full variant on a 1024px viewport, with a conflicted package appointment: click the red "Conflito" badge → edit modal opens → date field is focused.
  - [ ] Same taps, with no `has_conflict` flag → no change in existing behavior (card body still opens the detail modal in the chip, pencil icon still opens the edit modal in the full variant).
