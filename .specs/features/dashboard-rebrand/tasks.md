# Dashboard Rebrand & Dark Mode Tasks

**Design**: `.specs/features/dashboard-rebrand/design.md`
**Status**: Done (T01-T37 ✅, 2026-08-26)

**P2/P3 execution notes**: Surveyed all 24 remaining files before delegating any work (`grep`
for `dark:` count, `coral`, arbitrary hex per file) — found 22 of 24 needed zero changes (same
free-inheritance effect as P1's T05-T10). Real work: T15/T19/T34 (coral→gold gradient fix, a
live bug T01 introduced by retiring `coral` out from under 3 files' CTA gradients) and T27
(PrivacyPolicy.vue — one of only 2 files with zero `dark:` coverage; added it, matching
`AuthenticationCard.vue`'s convention). T35 (Welcome.vue) was a false positive — its `text-gold`/
`text-teal` matches are the page's own local scoped CSS class names, not Tailwind's brand
tokens. No sub-agents were spawned for T12-T35 — the survey made clear 24 parallel agents would
mostly find nothing to do, so the 4 real-work files were done directly instead. T36/T37 verified
via `grep` (zero `coral`/old-hex/`rebrand` matches app-wide) and `npm run build`.

**P1 execution notes**:
- T01 shipped `primary.DEFAULT` mapped to the darkest scale step (#0C2622). T11's browser
  verification caught a real regression: `bg-primary/10`/`bg-primary/20` (translucent icon-box
  tints used throughout `Dashboard.vue` and elsewhere) went invisible in dark mode — a
  near-black tint over a dark card reads as nothing. Fixed in a follow-up commit
  (`fix(rebrand): primary.DEFAULT should be the mid-tone step, not the darkest`): DEFAULT is now
  the interpolated 500 step (#40937F), matching the old token set's convention (DEFAULT always
  sat at the mid-tone, not an extreme). Verified visually in both themes after the fix.
- T05-T10 required **zero code changes** — an unanticipated consequence of T01's design
  decision to keep token *names* in place (`primary`/`gold`/`teal`) while only changing the
  underlying hex. Every P1 page already referenced these token names (many with substantial
  pre-existing `dark:` coverage — Customer.vue had 33 `dark:` classes, NewAppointmentModal.vue
  31), so they inherited the new palette automatically. Verified via `grep` (zero `coral`/
  hardcoded old-hex matches in all 6 files) rather than assumed.
- Real work in P1 turned out to be narrower than tasks.md originally scoped: T01 (token
  generation), T02 (composable), T03 (Button.vue — needed real `dark:` additions, had zero
  before), T04 (AppLayout.vue — toggle wiring), and the DEFAULT fix above.
- T11 done via Playwright MCP: logged in as `owner@neezor.com`, walked `/dashboard`, `/agenda`,
  `/clientes` in both themes, confirmed toggle flips instantly, confirmed persistence across a
  real page navigation (not just in-memory), zero console errors/warnings.

**Test/Gate note**: This repo has no JS unit-test framework (`package.json` scripts are
`build`/`check:imports`/`dev`/`audit` only — no Vitest/Jest; confirmed by reading
`package.json`, not assumed). `.specs/codebase/TESTING.md` does not exist. Every task in this
feature is Vue markup / Tailwind config only — no PHP touched. Per the skill's guidance to ask
when no coverage matrix exists: the gate for every task here is
`npm run check:imports && npm run build` (matches `CLAUDE.md`'s documented frontend
verification commands), `Tests: none`. This is stated once here rather than repeated 35 times.

---

## Execution Plan

### Phase 1: Foundation (Sequential)

```
T01 ──→ (unlocks all Phase 2 markup tasks)
T02 ──────────────────────────────────────→ (unlocks T04's toggle wiring)
```

T01 and T02 touch disjoint files (`tailwind.config.js` vs. a new composable) and have no
dependency on each other — both can start immediately, in parallel with each other, but both
must finish before any Phase 2 task starts (T01 because every markup task needs the new class
names to exist; T02 because T04 wires the toggle to it).

### Phase 2: P1 markup migration (Parallel OK)

```
T01 ──┬──→ T03 [P]
      ├──→ T04 [P]  (also depends on T02)
      ├──→ T05 [P]
      ├──→ T06 [P]
      ├──→ T07 [P]
      ├──→ T08 [P]
      ├──→ T09 [P]
      └──→ T10 [P]
T02 ──┴──→ T04 [P]
```

### Phase 3: P1 verification gate (Sequential)

```
T03, T04, T05, T06, T07, T08, T09, T10 ──→ T11
```

### Phase 4: P2 migration, 24 files (Parallel OK, gated on P1 verified)

```
T11 ──→ T12 [P] ... T35 [P]  (24 independent file tasks, see Task Breakdown)
```

### Phase 5: P2 verification + P3 cleanup (Sequential)

```
T12..T35 ──→ T36 ──→ T37
```

---

## Task Breakdown

### T01: Generate and write new brand color tokens to `tailwind.config.js`

**What**: Replace `primary` and `teal` color scales in `theme.extend.colors` with scales
derived from `Welcome.vue`'s real palette; keep the `gold` key but replace its hex; delete
`coral`; delete the `rebrand.*` namespace and its three `fontFamily` entries
(`rebrand-sans/display/mono`).
**Where**: `tailwind.config.js`
**Depends on**: None
**Reuses**: Anchor hex values documented in `design.md`'s Token scales section (all traced to
`Welcome.vue`'s `<style scoped>` custom properties — do not introduce any hex not listed there)
**Requirement**: REBR-01, REBR-02, REBR-03

**Tools**: MCP: NONE. Skill: NONE.

**Done when**:

- [ ] `primary` scale (50–900 + DEFAULT) generated by HSL-lightness interpolation anchored at
      `--dark-3 #163f38` / `--dark-2 #123832` / `--dark #0c2622` / `#081a17` (dark end) and
      `--bg-faq #eaf3f4` / `--border-light #e3ede9` (light end) — write the interpolation as a
      throwaway Node script in the scratchpad (not committed), print the resulting hex table,
      paste into `tailwind.config.js`
- [ ] `gold` scale regenerated anchored at `--gold-light #e8c574` / `--gold #d9a441` /
      `--gold-dark #b8862c`
- [ ] `teal` scale regenerated anchored at `--teal-light #e6f3f0` / `--teal #2f8f78` /
      `#0f6e73`/`#0d5458` (dark end)
- [ ] `coral` key removed entirely
- [ ] `rebrand` key and its 5 sub-scales removed; `fontFamily['rebrand-sans']`,
      `['rebrand-display']`, `['rebrand-mono']` removed
- [ ] `grep -c "rebrand" tailwind.config.js` returns 0
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(rebrand): formalize brand palette as tailwind tokens, retire rebrand.* placeholder`

---

### T02: Create `useTheme` composable [P]

**What**: New composable managing theme state — read persisted/OS preference, apply/remove
`dark` class on `document.documentElement`, expose `theme` ref and `toggleTheme()`.
**Where**: `resources/js/composables/useTheme.ts` (new file)
**Depends on**: None
**Reuses**: Existing composable file/export conventions from `useApi.ts`, `useBilling.ts`
**Requirement**: REBR-07, REBR-08

**Tools**: MCP: NONE. Skill: NONE.

**Done when**:

- [ ] `theme: Ref<'light' | 'dark'>`, `toggleTheme(): void`, `initTheme(): void` exported per
      design.md's interface
- [ ] Init order: persisted `localStorage['theme']` → `matchMedia('(prefers-color-scheme:
      dark)')` → `'light'` default
- [ ] `localStorage` read/write wrapped in try/catch (private-mode / storage-disabled
      fallback — in-memory-only state, no crash)
- [ ] `matchMedia` call feature-detected before use
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(rebrand): add useTheme composable for dark mode toggle`

---

### T03: Migrate `components/ui/Button.vue` [P]

**What**: Replace all `primary/gold/coral/teal` variant classes with the new token names from T01.
**Where**: `resources/js/components/ui/Button.vue`
**Depends on**: T01
**Reuses**: N/A — this is the shared primitive other tasks reuse
**Requirement**: REBR-04, REBR-06

**Tools**: MCP: NONE. Skill: NONE.

**Done when**:

- [ ] `grep -E "(bg|text|border|from|to|via|ring)-(primary|gold|coral|teal)-?[0-9]*"
      resources/js/components/ui/Button.vue` returns 0 matches for retired names (`primary`,
      `coral`, old `teal` hex) — `gold`/new `primary`/new `teal` references are fine, they now
      point at the new hex
- [ ] All variants (default/outline/ghost/etc., per existing component) still render
      distinguishable states
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(rebrand): migrate Button.vue to new brand tokens`

---

### T04: Migrate `AppLayout.vue` + wire theme toggle [P]

**What**: Replace old-token classes with new ones; add a theme-toggle button (`PhSun`/`PhMoon`
from `@phosphor-icons/vue`) in the header action-icon row, calling `useTheme().toggleTheme()`.
**Where**: `resources/js/Layouts/AppLayout.vue`
**Depends on**: T01, T02
**Reuses**: Existing header icon-button styling (notification bell), org-switcher pattern
(~L155-172) as the interaction-pattern precedent
**Requirement**: REBR-04, REBR-05, REBR-09, REBR-10

**Tools**: MCP: NONE. Skill: NONE.

**Done when**:

- [ ] Old-token classes in this file replaced with new tokens
- [ ] Toggle button present in header, icon swaps `PhSun`/`PhMoon` based on `useTheme().theme`
- [ ] `useTheme().initTheme()` called on mount so the correct class is applied on first load
- [ ] Clicking toggle flips `<html>`'s `dark` class immediately, no reload
- [ ] Existing `dark:bg-zinc-900` (header, L303) and any other pre-existing `dark:` classes in
      this file reviewed — updated to new tokens if they referenced old ones, left alone if generic (zinc/gray)
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(rebrand): migrate AppLayout.vue and add theme toggle`

---

### T05: Migrate `Pages/Dashboard.vue` [P]

**What**: Replace old-token classes with new tokens; add `dark:` variants consistent with the
new palette.
**Where**: `resources/js/Pages/Dashboard.vue`
**Depends on**: T01
**Reuses**: `Button.vue` (T03) for any button instances
**Requirement**: REBR-04, REBR-05, REBR-06

**Tools**: MCP: NONE. Skill: NONE.

**Done when**:

- [ ] `grep` for old-token classes in this file returns 0
- [ ] Page has `dark:` coverage for its main surfaces (background/text/border), using new tokens
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(rebrand): migrate Dashboard.vue to new brand tokens`

---

### T06: Migrate `Pages/Appointments.vue` [P]

**What**: Same migration pattern as T05, applied to the Agenda page.
**Where**: `resources/js/Pages/Appointments.vue`
**Depends on**: T01
**Reuses**: `Button.vue` (T03), `AppointmentCard.vue` (T09) once both land
**Requirement**: REBR-04, REBR-05, REBR-06

**Tools**: MCP: NONE. Skill: NONE.

**Done when**:

- [ ] `grep` for old-token classes in this file returns 0
- [ ] `dark:` coverage added for main surfaces
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(rebrand): migrate Appointments.vue to new brand tokens`

---

### T07: Migrate `Pages/Customers.vue` [P]

**What**: Same migration pattern as T05.
**Where**: `resources/js/Pages/Customers.vue`
**Depends on**: T01
**Requirement**: REBR-04, REBR-05, REBR-06

**Tools**: MCP: NONE. Skill: NONE.

**Done when**:

- [ ] `grep` for old-token classes in this file returns 0
- [ ] `dark:` coverage added for main surfaces
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(rebrand): migrate Customers.vue to new brand tokens`

---

### T08: Migrate `Pages/Customer.vue` [P]

**What**: Same migration pattern as T05.
**Where**: `resources/js/Pages/Customer.vue`
**Depends on**: T01
**Requirement**: REBR-04, REBR-05, REBR-06

**Tools**: MCP: NONE. Skill: NONE.

**Done when**:

- [ ] `grep` for old-token classes in this file returns 0
- [ ] `dark:` coverage added for main surfaces
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(rebrand): migrate Customer.vue to new brand tokens`

---

### T09: Migrate `Components/Agenda/AppointmentCard.vue` [P]

**What**: Replace old-token classes; fix `statusColors.confirmed` (`'bg-teal-600/10
text-teal-600'`) to reference the new `teal` scale (same class name, new hex — verify visually
distinct from `scheduled`'s `blue`).
**Where**: `resources/js/Components/Agenda/AppointmentCard.vue`
**Depends on**: T01
**Requirement**: REBR-04, REBR-06

**Tools**: MCP: NONE. Skill: NONE.

**Done when**:

- [ ] `grep` for old-token classes in this file returns 0
- [ ] `statusColors` map reviewed line by line — `confirmed` entry confirmed correct against
      new `teal-600`
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(rebrand): migrate AppointmentCard.vue to new brand tokens`

---

### T10: Migrate `Components/Agenda/NewAppointmentModal.vue` [P]

**What**: Same migration pattern as T05.
**Where**: `resources/js/Components/Agenda/NewAppointmentModal.vue`
**Depends on**: T01
**Requirement**: REBR-04, REBR-06

**Tools**: MCP: NONE. Skill: NONE.

**Done when**:

- [ ] `grep` for old-token classes in this file returns 0
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(rebrand): migrate NewAppointmentModal.vue to new brand tokens`

---

### T11: P1 verification gate

**What**: Confirm the full P1 slice (spec's three P1 stories) is done — token grep, build, and
a manual browser walkthrough of the toggle + the three core pages in both themes.
**Where**: N/A (verification task, no file changes expected)
**Depends on**: T03, T04, T05, T06, T07, T08, T09, T10
**Requirement**: REBR-01 through REBR-10 (closes out all P1 requirement IDs)

**Tools**: MCP: `playwright` (browser walkthrough — this repo has the Playwright MCP available,
per the tool listing). Skill: NONE.

**Done when**:

- [ ] `grep` across all 8 P1 files for retired token names returns 0 combined
- [ ] `npm run check:imports && npm run build` clean
- [ ] Browser walkthrough (Playwright MCP): load `/dashboard`, `/agenda`, `/clientes`, confirm
      new palette visible; click the theme toggle, confirm immediate flip + persistence across
      a reload; confirm `AppointmentCard.vue` status badges are visually distinct in both themes
- [ ] No console errors observed during the walkthrough

**Tests**: none (manual/browser verification only — no automated frontend test framework exists)
**Gate**: build + manual

**Commit**: none (verification task; if issues found, fix in a follow-up commit against the
relevant T0X task, don't silently patch here)

---

### T12–T35: P2 migration, remaining 24 non-admin files [P]

Every task in this block follows the **identical pattern** as T05–T10 (migrate old-token
classes to new tokens per T01; add `dark:` coverage where the file has none yet, per spec REBR-
12). Each is genuinely one file = one task, executed independently — 24 tasks are listed
compactly here rather than with the full template repeated 24 times, since the template adds no
information beyond the file path.

**Depends on (all 24)**: T11 (P1 verified first)
**Requirement (all 24)**: REBR-11, REBR-12
**Tools (all 24)**: MCP: NONE. Skill: NONE.
**Tests / Gate (all 24)**: none / build

**Done when (all 24, applied per-file)**:
- [ ] `grep` for old-token classes in the file returns 0
- [ ] `dark:` coverage added for the file's main surfaces if it had none before
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Commit (all 24)**: `feat(rebrand): migrate <FileName> to new brand tokens`

| Task | File |
| ---- | ---- |
| T12 [P] | `Pages/Settings.vue` |
| T13 [P] | `Pages/ExpenseCategories.vue` |
| T14 [P] | `Pages/MyData.vue` |
| T15 [P] | `Pages/ConsentRequired.vue` — also replace `to-coral-400` per design.md's coral retirement (→ `to-gold-500`) |
| T16 [P] | `Pages/Auth/Login.vue` |
| T17 [P] | `Pages/PublicBooking/Show.vue` |
| T18 [P] | `Pages/Invitations/Accept.vue` |
| T19 [P] | `Components/CookieConsentBanner.vue` — also replace `to-coral-400` (→ `to-gold-500`) |
| T20 [P] | `Pages/Professionals.vue` |
| T21 [P] | `Pages/DailyEntries.vue` |
| T22 [P] | `Pages/Auth/Register.vue` |
| T23 [P] | `Components/Billing/SubscribeModal.vue` |
| T24 [P] | `Pages/Reports.vue` — brand-token classes only; leave `transactionTypeConfig`'s plain Tailwind `green/red/orange/blue` untouched (verified not brand tokens, see design.md) |
| T25 [P] | `Pages/Services.vue` |
| T26 [P] | `Pages/Organization.vue` |
| T27 [P] | `Pages/PrivacyPolicy.vue` |
| T28 [P] | `Pages/Billing/Index.vue` |
| T29 [P] | `Pages/ServiceCategories.vue` |
| T30 [P] | `Pages/Support.vue` |
| T31 [P] | `Components/Checkout/FinalizeAndChargeModal.vue` |
| T32 [P] | `Components/Billing/PlanChangeModal.vue` |
| T33 [P] | `Components/MultiSelect.vue` |
| T34 [P] | `Components/AppReconsentBanner.vue` — also replace `to-coral-400` (→ `to-gold-500`) |
| T35 [P] | `Pages/Welcome.vue` — only 3 stray old-token classes (outside the scoped `<style>` block, which stays untouched); verify and clean up |

---

### T36: P2 verification gate

**What**: Confirm zero old-token references remain outside the admin console.
**Where**: N/A (verification task)
**Depends on**: T12–T35
**Requirement**: REBR-11, REBR-12 (closes out)

**Tools**: MCP: NONE. Skill: NONE.

**Done when**:

- [ ] `grep -rlE "(bg|text|border|from|to|via|ring|divide|placeholder|outline|decoration|caret|accent|shadow)-(primary|gold|coral|teal)-?[0-9]*" resources/js --include="*.vue" | grep -v Admin`
      returns 0 files
- [ ] `npm run check:imports && npm run build` clean

**Tests**: none
**Gate**: build

**Commit**: none (verification task)

---

### T37: Retire old tokens from `tailwind.config.js`

**What**: Delete `primary`/`gold`/`coral`/`teal`'s *old* definitions — wait, by this point T01
already overwrote `primary`/`gold`/`teal` in place with new hex and deleted `coral`; this task
is only relevant if T01's approach used a temporary dual-namespace instead of in-place
replacement. Per design.md's Tech Decision ("replace in place"), **this task collapses into
T01 and T36** — included here only as the explicit REBR-13 checkpoint so the requirement has a
task to close against.
**Where**: `tailwind.config.js`
**Depends on**: T36
**Requirement**: REBR-13

**Tools**: MCP: NONE. Skill: NONE.

**Done when**:

- [ ] Confirm (don't re-do) that `tailwind.config.js` has no leftover old-hex values under
      `primary`/`gold`/`teal` and no `coral` key — this should already be true from T01; this
      task is the final sign-off, not new work
- [ ] `npm run build` succeeds with zero missing-class warnings

**Tests**: none
**Gate**: build

**Commit**: none expected (sign-off only; if leftover old hex is found, that's a bug in T01 —
fix there, re-commit as a `fix(rebrand):` patch, not silently here)

---

## Parallel Execution Map

```
Phase 1 (Parallel):
  T01 [tailwind tokens] ─┐
  T02 [useTheme]        ─┤ (independent files, no shared state)

Phase 2 (Parallel, all depend on T01; T04 also depends on T02):
    ├── T03 [P] Button.vue
    ├── T04 [P] AppLayout.vue + toggle
    ├── T05 [P] Dashboard.vue
    ├── T06 [P] Appointments.vue
    ├── T07 [P] Customers.vue
    ├── T08 [P] Customer.vue
    ├── T09 [P] AppointmentCard.vue
    └── T10 [P] NewAppointmentModal.vue

Phase 3 (Sequential):
  T03..T10 complete → T11 [P1 verification]

Phase 4 (Parallel, 24 tasks, all depend on T11):
    T12 [P] .. T35 [P]

Phase 5 (Sequential):
  T12..T35 complete → T36 [P2 verification] → T37 [REBR-13 sign-off]
```

**Parallelism note**: All `[P]` tasks in Phase 2 and Phase 4 touch disjoint `.vue` files — no
shared mutable state, no test suite to serialize against (this feature has none). Full
parallelism is safe by the design's own file-boundary analysis.

---

## Task Granularity Check

| Task        | Scope                          | Status      |
| ----------- | ------------------------------- | ----------- |
| T01         | 1 file (config), cohesive edit  | ✅ Granular |
| T02         | 1 file (new composable)         | ✅ Granular |
| T03–T10     | 1 file each                     | ✅ Granular |
| T11         | verification, no file scope     | ✅ Granular (verification task, not code) |
| T12–T35     | 1 file each                     | ✅ Granular |
| T36         | verification, no file scope     | ✅ Granular |
| T37         | sign-off only, no new work      | ✅ Granular (explicitly a checkpoint, not an implementation task) |

---

## Diagram-Definition Cross-Check

| Task | Depends On (task body) | Diagram Shows | Status |
| ---- | ----------------------- | -------------- | ------ |
| T01 | None | None (parallel start) | ✅ Match |
| T02 | None | None (parallel start) | ✅ Match |
| T03 | T01 | T01 → T03 | ✅ Match |
| T04 | T01, T02 | T01 → T04, T02 → T04 | ✅ Match |
| T05 | T01 | T01 → T05 | ✅ Match |
| T06 | T01 | T01 → T06 | ✅ Match |
| T07 | T01 | T01 → T07 | ✅ Match |
| T08 | T01 | T01 → T08 | ✅ Match |
| T09 | T01 | T01 → T09 | ✅ Match |
| T10 | T01 | T01 → T10 | ✅ Match |
| T11 | T03, T04, T05, T06, T07, T08, T09, T10 | T03..T10 → T11 | ✅ Match |
| T12–T35 | T11 (each) | T11 → T12..T35 | ✅ Match |
| T36 | T12–T35 | T12..T35 → T36 | ✅ Match |
| T37 | T36 | T36 → T37 | ✅ Match |

No task marked `[P]` depends on another task in the same parallel phase — verified: Phase 2's
8 tasks depend only on T01/T02 (Phase 1), Phase 4's 24 tasks depend only on T11 (Phase 3).

---

## Test Co-location Validation

| Task | Code Layer Created/Modified | Matrix Requires | Task Says | Status |
| ---- | ----------------------------- | ------------------ | ----------- | ------ |
| T01–T37 | Vue/Tailwind frontend only, no JS test framework in repo (`package.json` confirmed) | none (no matrix exists; documented gate is `build`, stated once at top of this file) | none / build | ✅ OK |

No task touches PHP (models, controllers, requests) — `composer run test` is not part of this
feature's gate for any task. If a future task in this feature set turns out to need a PHP
change (none currently planned), it must add the `full` gate at that point, not retroactively.

---

## Tools Confirmation Needed

Per the skill's Tasks step 6 — confirming before Execute:

- **MCPs available**: Playwright MCP (`mcp__plugin_playwright_playwright__*`) — used only in
  T11 and could optionally re-run at T36 for a P2 spot-check. Everything else needs no MCP.
- **Skills available**: none of the installed skills apply to per-file Tailwind class swaps;
  `frontend-design` could be consulted if any task's dark-mode contrast looks visually wrong
  during T11/T36, but isn't assigned by default to avoid over-applying a heavier skill to a
  mechanical migration.
