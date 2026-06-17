---
provider: manual
pr:
round: 7
round_created_at: 2026-06-17T19:17:37Z
status: resolved
file: resources/js/Components/Agenda/AppointmentCard.vue
line: 247
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: Day view full-variant card is not keyboard-navigable

## Review Comment

`AppointmentCard.vue` renders two variants from the same data:

- **Chip variant** (line 202): a `<button type="button" @click="onCardClick(appointment)" class="...cursor-pointer">` — **keyboard-tabbable by default**, focusable, `Enter`/`Space` emit `click`.
- **Full variant** (line 247): a `<div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">` — **no `tabindex`, no `role`, no click handler on the container itself**. The full card is unreachable to keyboard users and is not announced as interactive by screen readers. The only interactive children are the action buttons (edit, delete, status actions) and the launch button.

This is a real accessibility gap. Receptionists using keyboard-only navigation (or a screen reader) cannot focus a full card body to trigger the detail-modal flow that the chip variant provides. They can only focus individual action buttons. The two variants present the *same* affordance to mouse users (tap card body → modal) but a *different* affordance to keyboard users, violating WCAG 2.1 Success Criterion 2.1.1 (Keyboard) and the ADA-aligned "consistent interaction" expectation.

`Reports.vue:531-536` (in the same project) shows the established accessibility pattern for clickable grid cells: `tabindex="0"` + `role="button"` + `@keydown.enter.prevent` + `@keydown.space.prevent`. The same pattern is missing here.

The full-variant card has the same content and the same desired interaction (tap body → detail modal) as the chip. Both should be tabbable.

## Suggested fix

Make the full-variant container a `<button>`-equivalent by adding `tabindex="0"`, `role="button"`, and keyboard handlers that emit `click` on `Enter` / `Space`. Tailwind focus ring should be added to match the chip's hover state:

```html
<div
  v-else
  class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50 focus:outline-none focus:ring-2 focus:ring-teal-600/30 cursor-pointer"
  tabindex="0"
  role="button"
  :aria-label="`Abrir detalhes de ${appointment.customer?.name}`"
  @click="onCardClick(appointment)"
  @keydown.enter.prevent="onCardClick(appointment)"
  @keydown.space.prevent="onCardClick(appointment)"
>
```

Note: the full-variant card already has child `<button>`s for edit / delete / status actions. The container `role="button"` is a documented pattern for nested-button cards (the children's `event.stopPropagation()` already prevents double-handling — see `onEdit` at line 180, `onDelete` at line 185, etc.). Verify that `onCardClick` is robust to child clicks; today the children's `event.stopPropagation()` already prevents the container's click handler from firing twice.

Add a manual checklist entry: "Tab to a full-variant card on a 1024px viewport — verify focus ring is visible and `Enter` opens the detail modal." Per `AppointmentCard.vue:20`, the repo has no Vitest harness, so a manual check is the QA channel.

## Triage

- Decision: `valid`
- Notes: The full-variant `<div>` container at line 247 has no `tabindex`, no `role`, and no click/keyboard handler. The chip variant (line 202) is a real `<button>` — keyboard and screen-reader users can focus the chip and `Enter`/`Space` opens the detail modal (`Appointments.vue:381` wires `@click="openModal(appointment)"`). The full variant only exposes the nested action buttons to keyboard tab order, so the affordance diverges between the two variants — a WCAG 2.1.1 (Keyboard) gap, and it also breaks the "consistent interaction" expectation referenced by the issue.
- Root cause: When the full variant was extracted from the original inline `Appointments.vue` markup, only the action buttons inside the card were made interactive; the container was left as a plain `<div>`.
- Fix approach: Mirror the `tabindex="0" + role="button" + @keydown.enter.prevent + @keydown.space.prevent` pattern already used in `Reports.vue:531-536` (same project), bind `@click="onCardClick(appointment)"` to the container, add a focus ring consistent with the chip's hover state (`focus:outline-none focus:ring-2 focus:ring-teal-600/30`), and add an `aria-label` in pt-BR. Child buttons already call `event.stopPropagation()` in `onEdit`/`onDelete`/`onStatusChange`/`onLaunch`/`onFinalize` (lines 174-197), so double-handling is already prevented — no behavior change for those handlers.
