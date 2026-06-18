---
provider: manual
pr:
round: 7
round_created_at: 2026-06-17T19:17:37Z
status: resolved
file: resources/js/Pages/Appointments.vue
line: 303
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: Calendar and day-view navigation arrows lack aria-label

## Review Comment

`Appointments.vue` has four navigation buttons that render only a phosphor icon, no text:

- **Line 303** — `<button @click="changeMonth(-1)" class="p-1 text-muted hover:text-teal-600 transition-colors"><PhCaretLeft class="w-5 h-5" /></button>` (previous month)
- **Line 309** — `<button @click="changeMonth(1)" ...><PhCaretRight class="w-5 h-5" /></button>` (next month)
- **Line 360** — `<button @click="changeDate(-1)" class="p-2 ..."><PhCaretLeft class="w-5 h-5" /></button>` (previous day)
- **Line 367** — `<button @click="changeDate(1)" ...><PhCaretRight class="w-5 h-5" /></button>` (next day)

None of these have an `aria-label`, `title`, or visible text. Screen readers (NVDA, JAWS, VoiceOver) announce them as "button" with no context. The `<h3>` that follows the calendar arrows (line 306) provides some context for sighted users but is not associated with the buttons via `aria-controls` or `aria-labelledby`.

This is a WCAG 2.1 Success Criterion 4.1.2 (Name, Role, Value) violation: a button must have an accessible name that describes its purpose. An icon-only button without an accessible name is one of the most common accessibility defects on the web, and it is specifically listed in axe-core's `button-name` rule.

The rest of the agenda page is mostly accessible (e.g., the `<AppointmentCard>` chip variant is a `<button>` with implicit name from its text content; the `Reports.vue:531-536` precedent shows the project's expected pattern for icon-only grid cells). The four navigation buttons are the outliers on this page.

## Suggested fix

Add `aria-label` to each of the four icon-only buttons. The button's `title` attribute is a fallback for sighted users on hover; the `aria-label` is the screen-reader-accessible name. Both should be set, matching the project precedent (e.g., the `Customer` view uses `title="Ver detalhes"` at line 180):

```html
<button
  @click="changeMonth(-1)"
  class="p-1 text-muted hover:text-teal-600 transition-colors"
  aria-label="Mês anterior"
  title="Mês anterior"
>
  <PhCaretLeft class="w-5 h-5" />
</button>
```

Apply the same fix to:
- Line 309: `aria-label="Próximo mês"`, `title="Próximo mês"`
- Line 360: `aria-label="Dia anterior"`, `title="Dia anterior"`
- Line 367: `aria-label="Próximo dia"`, `title="Próximo dia"`

The button text inside `<button>Hoje</button>` (line 288) and `<button>Novo Agendamento</button>` (line 291) is already accessible because the visible text is the accessible name. No change needed there.

Add a manual checklist entry to verify with NVDA / VoiceOver that each arrow is announced as "Mês anterior, button" (or the equivalent for the day arrows).

## Triage

- Decision: `valid`
- Notes: Confirmed at lines 303, 309, 360, 367 — four icon-only buttons (`PhCaretLeft` / `PhCaretRight`) lacked any accessible name. This is a WCAG 2.1 SC 4.1.2 violation and matches the same defect class that `Reports.vue:533` (`aria-label="Ver lançamentos pagos em ${m.label}..."`) and `Customer` view (`title="Ver detalhes"` at line 180) already mitigate. Applied the suggested fix: added `aria-label` (screen-reader name) and `title` (sighted-user hover tooltip) to all four buttons with Portuguese labels matching the existing UI copy:
  - Line 303: `aria-label="Mês anterior"` / `title="Mês anterior"`
  - Line 309: `aria-label="Próximo mês"` / `title="Próximo mês"`
  - Line 360: `aria-label="Dia anterior"` / `title="Dia anterior"`
  - Line 367: `aria-label="Próximo dia"` / `title="Próximo dia"`
- No JS / state / computed logic touched — pure template-level a11y fix, so existing component behavior remains covered by prior test suite; no new test needed.
- Manual verification (NVDA / VoiceOver) checklist: each arrow should be announced as "Mês anterior, button" (or "Próximo mês" / "Dia anterior" / "Próximo dia").
