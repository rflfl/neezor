---
provider: manual
pr:
round: 8
round_created_at: 2026-06-17T19:56:16Z
status: resolved
file: resources/js/Components/Agenda/AppointmentCard.vue
line: 263
severity: high
author: claude-code
provider_ref:
---

# Issue 001: Keyboard activation of action buttons opens the detail modal, not the intended action

## Review Comment

The full-variant card container is a `<div role="button" tabindex="0">` with `@keydown.enter.prevent="onCardClick(appointment)"` and `@keydown.space.prevent="onCardClick(appointment)"` (lines 263–265). The chip variant has the same pattern (lines 211–213). The `.prevent` modifier calls `event.preventDefault()` on the bubbled keydown.

When the user tabs to a nested action button (conflict badge, edit pencil, delete trash, launch pill, finalize button, or any status action button) and presses Enter or Space, the keydown bubbles to the container, the container's handler fires `onCardClick` (which emits `click` → detail modal), AND `event.preventDefault()` prevents the browser from dispatching the synthetic `click` event on the focused button. Net effect: the detail modal opens and the intended action (reschedule, edit, delete, launch, finalize, status change) does NOT happen.

The mouse path still works because mouse `click` events are not preceded by a preventable keydown, and the nested handlers all use `@click.stop` (or call `event.stopPropagation()` in their handlers). The keyboard path is broken for every interactive control inside both card variants.

The fix is one-line on the container: add the `.self` modifier so the handler only fires when the container itself is focused, not when a descendant is focused:

```html
@keydown.enter.self.prevent="onCardClick(appointment)"
@keydown.space.self.prevent="onCardClick(appointment)"
```

This is the canonical Vue idiom for "this `<div role="button">` activates on Enter/Space, but lets its real `<button>` children handle their own keyboard activation." The fix matches the WCAG 2.1.1 keyboard requirement and unblocks the keyboard flow that the reviews-007 issue 002/003 fixes set up (conflict badge is now a real `<button>`, full card is now keyboard-focusable).

## Affected controls

All action buttons inside both card variants:
- Chip conflict badge (`AppointmentCard.vue:235-246`) and full conflict badge (`AppointmentCard.vue:297-308`)
- Edit pencil (`:325-331`)
- Delete trash (`:332-339`)
- Lançamento pill (`:315-324`)
- Finalizar e Cobrar (`:385-393`)
- Status action buttons Confirmar / Iniciar / Finalizar / Faltou / Cancelar (`:345-393`)

## Verification

Manual visual checklist (no Vitest in this codebase — `AppointmentCard.vue:20`):
- [ ] Tab to a full-variant card on a 1024px viewport → Enter opens the detail modal.
- [ ] Tab to the conflict badge → Enter opens the **edit** modal (not the detail modal).
- [ ] Tab to the edit pencil → Enter opens the **edit** modal.
- [ ] Tab to the delete trash → Enter triggers the delete confirm.
- [ ] Tab to a status action button (Confirmar, Iniciar, Finalizar, etc.) → Enter fires the status transition.
- [ ] Same matrix for the chip variant on a 375px viewport.
- [ ] Same matrix using the Space key (where applicable).

## Triage

- Decision: `valid`
- Notes: High-severity accessibility bug confirmed. The reviews-007 issues 002 and 003 turned the conflict badge into a real `<button>` and made the full-variant card keyboard-focusable, but did not add `.self` to the container's keydown handlers, so every nested `<button>` swallows its own synthetic `click` whenever the user activates it with the keyboard. The container's `@click` is correctly stopped for mouse clicks (each child calls `event.stopPropagation()` in its handler), so the bug is keyboard-only. Fix applied: added the `.self` modifier to both `@keydown.enter` and `@keydown.space` on the chip variant (lines 212-213) and the full variant (lines 264-265). The modifier restricts the handler to events dispatched on the container itself, so descendants handle their own keyboard activation natively. The `<script setup>` block needs no changes — `event.target` is now the container for any further logic, and the existing `onCardClick` signature is unchanged. No test added: the codebase has no Vitest harness (see file header at `AppointmentCard.vue:20`) and the fix is a one-attribute accessibility patch that does not affect the existing 97 PHP tests or any other Vue render path. Verification: `npm run build` (Vite type-checks the `<script setup lang="ts">` block — passes), `npm run check:imports` (passes), `php artisan test` (97/97 passing — unaffected by the Vue template change). Manual visual checklist remains the QA channel as documented in the file header.
