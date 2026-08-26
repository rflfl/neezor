# Dashboard Rebrand & Dark Mode Specification

## Problem Statement

The landing page (`Welcome.vue`) shipped a new dark/gold visual identity (3 commits,
2026-08-0x) but it lives entirely as hardcoded hex in a scoped `<style>` block — it was
never formalized as reusable design tokens, and the TODO in
`docs/technical/LANDING_REBRAND.md` to propagate it to the logged-in app (dashboard, agenda,
clientes, etc.) was never started. Separately, `tailwind.config.js` still declares a
`rebrand.*` token namespace (sky/violet/magenta/lime/teal) from an earlier, abandoned design
iteration — it matches nothing currently shipped and must not be confused with the real
palette. On top of that, `darkMode: 'class'` is already configured and 50 Vue files already
carry `dark:` variant classes, but nothing ever adds the `dark` class to `<html>` — that's
dead code from an unfinished dark-mode attempt.

## Goals

- [ ] Formalize the palette actually used in `Welcome.vue`'s `<style scoped>` block as named
      Tailwind tokens (retiring the stale, unused `rebrand.*` placeholder tokens)
- [ ] Migrate the app's primary in-app surfaces (Dashboard, Agenda, Clientes, and shared
      layout chrome) off the old `primary/gold/coral/teal` tokens onto the new palette
- [ ] Ship a working light/dark theme toggle that actually activates the 50 files' worth of
      existing `dark:` classes, persists the user's choice, and defaults sensibly
- [ ] Retire `primary/gold/coral/teal` from `tailwind.config.js` once nothing references them

## Out of Scope

| Feature                                                    | Reason                                                                                    |
| ----------------------------------------------------------- | ------------------------------------------------------------------------------------------ |
| Further redesign of `Welcome.vue`                          | Already shipped; this feature only formalizes what's already live there                    |
| Formal WCAG contrast audit of the new palette                | Flag obvious contrast issues found along the way, but a full audit is a separate effort     |
| Backfilling `ROADMAP.md` for the ~15 untracked commits since v0.9.0 | Unrelated doc-hygiene gap, already logged in `STATE.md`'s Current Work for later            |
| Other spec-debt items from this session's sweep (pending visual-QA browser walkthroughs, etc.) | Tracked separately, not part of this feature                                               |
| Super-admin console (`/admin/*`) restyle                    | Separate visual system (`AdminLayout.vue`); revisit after the tenant-app migration lands   |

---

## User Stories

### P1: Formalized design tokens ⭐ MVP

**User Story**: As a developer extending the app, I want the dark/gold palette shipped on the
landing page available as named Tailwind tokens, so I can reference it consistently instead of
copying hex values or guessing at the abandoned `rebrand.*` names.

**Why P1**: Every other story in this feature depends on the tokens existing first.

**Acceptance Criteria**:

1. WHEN `tailwind.config.js` is inspected THEN it SHALL expose the `Welcome.vue` palette
   (dark/forest backgrounds, gold accent scale, teal accent scale, muted/border/text neutrals)
   as named tokens with a full 50–900 scale each, derived from the hex values in
   `Welcome.vue`'s `--dark/--dark-2/--dark-3`, `--gold/--gold-light/--gold-dark`,
   `--teal/--teal-light`, `--text-muted`, `--border-light`, `--bg-faq` custom properties.
2. WHEN the token namespace is chosen THEN it SHALL NOT be `rebrand.*` (that name is retired
   with the stale tokens it currently holds) — new tokens either replace `primary/gold/teal`
   in place or use a new first-class name, per the Design phase decision.
3. WHEN the new tokens are added THEN the existing unused `rebrand.*` namespace and its
   Google Fonts (`rebrand-sans/display/mono`) SHALL be removed from `tailwind.config.js` in the
   same change (nothing references them outside this dead config).
4. WHEN `Welcome.vue` is compared against the new tokens THEN it MAY continue using its own
   scoped `<style>` hex (out of scope to touch) — the tokens exist for the rest of the app, not
   to force a `Welcome.vue` rewrite.

**Independent Test**: `grep` confirms `rebrand.*` is gone from `tailwind.config.js` and the new
token names resolve real color scales; `npm run build` succeeds.

---

### P1: Core workspace pages migrated ⭐ MVP

**User Story**: As a salon user logging into the app daily, I want the Dashboard, Agenda, and
Clientes screens (and the shared layout chrome — header/nav/sidebar in `AppLayout.vue`) to
reflect the new brand colors instead of the old teal/gold set, so the logged-in app feels like
the same product as the landing page.

**Why P1**: These are the highest-traffic screens; this is the visible, demoable slice of "the
dashboard is rebranded."

**Acceptance Criteria**:

1. WHEN `AppLayout.vue`, `Dashboard.vue`, `Appointments.vue` (Agenda), and `Customers.vue` /
   `Customer.vue` are inspected THEN their `primary-*`/`gold-*`/`coral-*`/`teal-*` Tailwind
   classes SHALL be replaced with the new token equivalents.
2. WHEN a user loads the dashboard THEN no old-palette hex or class SHALL remain visible in
   those specific files (verified by `grep` for old token classes returning zero matches in
   the migrated files).
3. WHEN the migration touches a component shared across migrated and not-yet-migrated pages
   (e.g. `AppointmentCard.vue`, buttons, badges) THEN it SHALL be migrated too, since Tailwind
   utility classes are global — no half-migrated shared component.

**Independent Test**: Load `/dashboard`, `/agenda`, `/clientes` in a browser; visually confirm
new palette; `npm run check:imports` and `npm run build` stay clean.

---

### P1: Working dark mode toggle ⭐ MVP

**User Story**: As a user, I want to switch the app between light and dark theme and have my
choice remembered across sessions, so the 50 files of already-written `dark:` classes stop
being dead code.

**Why P1**: Explicitly requested when scoping this feature — expands it beyond a pure color
swap into shipping the toggle infrastructure those existing `dark:` classes were waiting on.

**Acceptance Criteria**:

1. WHEN the app loads THEN it SHALL determine the initial theme from (in order) a persisted
   user choice, falling back to `prefers-color-scheme: dark`, falling back to light.
2. WHEN the user toggles theme THEN the app SHALL add/remove the `dark` class on `<html>`
   immediately (no reload) and persist the choice (e.g. `localStorage`, per Design phase).
3. WHEN the toggle is placed THEN it SHALL be reachable from the main app chrome
   (`AppLayout.vue` header, alongside the organization switcher from AD-011) — not buried in a
   settings sub-page.
4. WHEN dark mode is active on a page THEN existing `dark:` classes already in that page's
   markup SHALL render correctly with the new tokens — if a page's existing `dark:` classes
   reference old `primary/gold/coral/teal` shades, they SHALL be updated to the new tokens as
   part of this story, not left stale.
5. WHEN a page has zero `dark:` classes today (most pages, since only 50 files have any) THEN
   dark mode MAY render inconsistently there — full dark-mode coverage of every page is P2/P3,
   not blocking this story; the toggle itself and its effect on already-instrumented pages is
   the P1 bar.

**Independent Test**: Toggle theme, reload the page, confirm the choice persisted; confirm
`<html class="dark">` is present/absent correctly; visually confirm at least the P1 migrated
pages (Dashboard/Agenda/Clientes) render sensibly in both themes.

---

### P2: Full app propagation

**User Story**: As a user, I want every remaining page (Settings, Reports, Professionals,
Services, Billing modals, etc.) migrated off the old tokens too, so there's no jarring color
seam between "rebranded" and "not yet rebranded" screens.

**Why P2**: Important for consistency but not required to demo or validate the P1 slice.

**Acceptance Criteria**:

1. WHEN all 32 non-admin files currently matching
   `(bg|text|border|from|to|via|ring|divide|placeholder|outline|decoration|caret|accent|shadow)-(primary|gold|coral|teal)-?[0-9]*`
   (full inventory in `design.md`'s File Inventory section, minus the 8 already covered by P1)
   are re-checked after this story THEN zero SHALL remain, excluding the 14 admin-console files
   (out of scope, see Edge Cases).
2. WHEN a migrated page previously had no `dark:` classes THEN this story SHALL add reasonable
   dark-mode support using the new tokens while migrating its light-mode colors — avoiding a
   second future pass just for dark mode on those pages.

**Independent Test**: Full-repo `grep` for old token classes returns zero; `npm run build`
clean; spot-check each page in both themes.

---

### P3: Old token retirement

**User Story**: As a developer, I want `primary/gold/coral/teal` fully removed from
`tailwind.config.js` once nothing references them, so the codebase doesn't carry two
overlapping color systems indefinitely (the exact anti-pattern
`docs/technical/LANDING_REBRAND.md` warned against for `rebrand.*`).

**Why P3**: Cleanup that's only safe once P1+P2 are fully done — sequenced last by definition.

**Acceptance Criteria**:

1. WHEN P2 is complete and confirmed by a zero-match `grep` THEN
   `primary/gold/coral/teal` SHALL be removed from `tailwind.config.js`.
2. WHEN removed THEN `npm run build` SHALL succeed with no missing-class errors.

**Independent Test**: `npm run build` after removal; `grep` for the old names across
`resources/js` and `tailwind.config.js` returns zero.

---

## Edge Cases

- WHEN a Tailwind class was constructed dynamically (e.g. `` `bg-${status}-500` `` computed
  from data, common for status badges) THEN a static `grep` for `primary-500` etc. SHALL NOT
  find it — the Design/Tasks phase SHALL specifically enumerate dynamic/computed color-class
  usages (e.g. `Appointments.vue` status colors) so migration doesn't miss them silently.
- WHEN the super-admin console (`AdminLayout.vue`, `Admin/Dashboard.vue`) is encountered during
  the P2 sweep THEN it SHALL be left on the old tokens (explicitly out of scope) — the `grep`
  audits for P2/P3 completion SHALL exclude `resources/js/**/Admin/**` and `AdminLayout.vue`.
- WHEN `prefers-color-scheme: dark` is the OS default but the user has never toggled anything
  THEN the app SHALL still render, defaulting to dark per the initial-theme story — this must
  not break any page that assumed light-only rendering.
- WHEN old and new tokens briefly coexist (between P1 and P2 completing) THEN this SHALL NOT
  break `npm run build` — both token sets remain valid Tailwind config until P3 removes the old
  one.

---

## Requirement Traceability

| Requirement ID | Story                        | Phase  | Status  |
| --------------- | ----------------------------- | ------ | ------- |
| REBR-01         | P1: Formalized design tokens  | Tasks (T01) | Verified |
| REBR-02         | P1: Formalized design tokens  | Tasks (T01) | Verified |
| REBR-03         | P1: Formalized design tokens  | Tasks (T01) | Verified |
| REBR-04         | P1: Core workspace migrated   | Tasks (T03-T10) | Verified |
| REBR-05         | P1: Core workspace migrated   | Tasks (T04-T10) | Verified |
| REBR-06         | P1: Core workspace migrated   | Tasks (T03,T05-T10) | Verified |
| REBR-07         | P1: Dark mode toggle          | Tasks (T02) | Verified |
| REBR-08         | P1: Dark mode toggle          | Tasks (T02) | Verified |
| REBR-09         | P1: Dark mode toggle          | Tasks (T04) | Verified |
| REBR-10         | P1: Dark mode toggle          | Tasks (T04,T11) | Verified |
| REBR-11         | P2: Full app propagation      | Tasks (T12-T35) | Verified |
| REBR-12         | P2: Full app propagation      | Tasks (T12-T35) | Verified |
| REBR-13         | P3: Old token retirement      | Tasks (T37) | Verified |

**Coverage:** 13 total, 13 mapped to tasks, 0 unmapped ✅ (see `tasks.md`, T01-T37)

---

## Success Criteria

- [x] `tailwind.config.js` exposes the real `Welcome.vue` palette as named tokens; `rebrand.*`
      placeholder namespace is gone
- [x] Dashboard, Agenda, Clientes, and shared `AppLayout.vue` chrome visually match the landing
      page's brand identity
- [x] A user can toggle light/dark theme from the app header, the choice persists across
      reloads, and existing `dark:`-instrumented pages render correctly in both themes
- [x] Zero remaining references to `coral-*` (retired) outside the super-admin console; `primary/
      gold/teal` intentionally kept as class names (design decision: replace hex in place, not
      rename) — confirmed via `grep` that all real usages resolve to the new hex
