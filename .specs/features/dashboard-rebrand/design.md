# Dashboard Rebrand & Dark Mode Design

**Spec**: `.specs/features/dashboard-rebrand/spec.md`
**Status**: Draft

---

## Architecture Overview

No new architectural layer — this is a design-token + Vue-markup migration plus one small
composable. Three moving pieces:

1. **Tailwind tokens** (`tailwind.config.js`): new named color scales derived from the hex
   already live in `Welcome.vue`'s `<style scoped>`, replacing `primary`/`teal` in place and
   retiring the unused `rebrand.*` namespace. `gold` keeps its name (already close in spirit)
   but its hex values are replaced. `coral` is retired (near-zero real usage, see below).
2. **`useTheme` composable**: reads persisted/OS theme, toggles the `dark` class on
   `<html>`, exposes reactive state — the single piece of runtime logic this feature adds.
3. **Vue markup migration**: swap old token classes for new ones across the P1/P2 file sets,
   adding `dark:` variants where a file has none yet (reusing the exact pattern the 50
   already-instrumented files use — no new dark-mode mechanism, just finishing the one that's
   half-built).

```mermaid
graph TD
    A[App boots] --> B[useTheme composable]
    B -->|reads| C[localStorage 'theme']
    B -->|falls back to| D[matchMedia prefers-color-scheme]
    B -->|applies/removes| E["html.dark class"]
    F[AppLayout header toggle] -->|calls| G[useTheme.toggle]
    G --> B
    H[Tailwind dark: variant classes] -->|respond to| E
```

---

## Code Reuse Analysis

### Existing to Leverage

| Component                                    | Location                          | How to Use                                                                 |
| ---------------------------------------------- | ---------------------------------- | ---------------------------------------------------------------------------- |
| `darkMode: 'class'` config                    | `tailwind.config.js`              | Already correct — no config change needed, just something to flip the class |
| 50 files' existing `dark:` classes            | `resources/js/**/*.vue`           | Already reference `primary/gold/coral/teal` in many cases — migrate them to the new tokens in the same pass as their light-mode classes, don't leave a second stale set |
| `AppLayout.vue` header action-icon pattern    | `resources/js/Layouts/AppLayout.vue` (org switcher ~L155-172, notifications bell, header ~L303) | Add the theme toggle as one more icon button in the same `header-actions`-style row, same visual weight as the bell/org-switcher |
| `@phosphor-icons/vue` (`PhSun`, `PhMoon`)     | already a dependency (`package.json`) | Toggle icon — swap icon by current theme, same import style as `PhBell`/`PhCaretDown` already in `AppLayout.vue` |
| `components/ui/Button.vue`                    | shadcn/vue primitive               | Migrate its `primary/gold/coral/teal` variant classes once — every page using `<Button variant="...">` inherits the new palette for free, this is the single highest-leverage file in the whole migration |

### Integration Points

| System                     | Integration Method                                                                 |
| --------------------------- | ------------------------------------------------------------------------------------ |
| `tailwind.config.js`        | Token definitions only — no runtime code, purely a build-time class generation input |
| Browser `localStorage`      | `useTheme` persists the user's explicit choice under a single key (e.g. `theme`)     |
| `window.matchMedia`         | `useTheme` reads `(prefers-color-scheme: dark)` only when no persisted choice exists |

---

## Components

### Token scales (`tailwind.config.js`)

- **Purpose**: Replace `primary`/`teal` in `theme.extend.colors` with scales derived from the
  real `Welcome.vue` palette; keep `gold` name but new hex; retire `coral` and `rebrand.*`.
- **Location**: `tailwind.config.js`, `theme.extend.colors`
- **Anchor values** (from `Welcome.vue`'s CSS custom properties, ground truth — do not
  re-derive from anywhere else):
  - `primary` (new forest/dark scale): `--dark-3 #163f38` (lighter end of the dark range),
    `--dark-2 #123832`, `--dark #0c2622`, plus the hero gradient's darkest stop `#081a17`
    (darkest end) and `--bg-faq #eaf3f4` / `--border-light #e3ede9` (light end, for the 50-100
    steps needed so light-mode surfaces relying on `primary-50` etc. keep working).
  - `gold`: `--gold-light #e8c574` (light end), `--gold #d9a441` (mid/500), `--gold-dark
    #b8862c` (dark end).
  - `teal`: `--teal-light #e6f3f0` (light end), `--teal #2f8f78` (mid/500), the `btn-start-use`
    gradient's `#0d5458`/`#0f6e73` (dark end).
- **Interfaces**: standard Tailwind scale, `50`/`100`/…/`900`/`DEFAULT` per color, consumed as
  `bg-primary-900`, `text-gold-500`, etc. across the codebase, same as today.
- **Dependencies**: none.
- **Reuses**: the `Welcome.vue` palette (source of truth, per the user's decision this session).

### `useTheme` composable

- **Purpose**: Single source of truth for current theme; owns reading/persisting/applying it.
- **Location**: `resources/js/composables/useTheme.ts` (matches existing composable
  conventions — `useApi.ts`, `useBilling.ts`, etc. are all in this flat directory)
- **Interfaces**:
  - `theme: Ref<'light' | 'dark'>` — current theme, reactive
  - `toggleTheme(): void` — flips theme, persists, updates the DOM class
  - `initTheme(): void` — called once on app boot (e.g. `AppLayout.vue`'s `onMounted`, or
    earlier in `app.ts` if flash-of-wrong-theme on load turns out to matter) — reads
    localStorage → `matchMedia` → applies the class before first paint if possible
- **Dependencies**: `localStorage`, `window.matchMedia`
- **Reuses**: nothing existing — first composable of this kind in the app, per the earlier
  `grep` for `localStorage` finding zero prior usages

### `AppLayout.vue` theme toggle button

- **Purpose**: Visible entry point for the toggle, in the shared chrome so it's available from
  every tenant-app page.
- **Location**: `resources/js/Layouts/AppLayout.vue`, in the header's action-icon row
  (alongside the notification bell and organization switcher).
- **Interfaces**: none new — a plain `<button>` calling `useTheme().toggleTheme()`, icon swaps
  between `PhSun`/`PhMoon` based on `useTheme().theme`.
- **Dependencies**: `useTheme` composable.
- **Reuses**: the existing icon-button styling already used for the notification bell (same
  size/hover/focus treatment, just a new icon and handler).

---

## Data Models

None — no new database tables or API endpoints. Theme preference is client-only
(`localStorage`), matching how the org switcher already keeps the *active* organization
server-side (different concern — that's tenant state, this is pure UI preference) — no reason
to invent a `users.theme_preference` column for something this low-stakes.

---

## File Inventory (current state, verified by `grep`, 2026-08-26)

`grep -rlE "(bg|text|border|from|to|via|ring|divide|placeholder|outline|decoration|caret|accent|shadow)-(primary|gold|coral|teal)-?[0-9]*" resources/js --include="*.vue"` → **46 files total**.

- **14 files under `resources/js/Pages/Admin/**` or `Layouts/AdminLayout.vue` /
  `Components/Admin/**`** — explicitly out of scope (spec's Edge Cases section) — excluded from
  every P1/P2 grep-based completion check.
- **32 non-admin files** — in scope, split P1 / P2 below.

**P1 (this story's demoable slice)**:
`Layouts/AppLayout.vue`, `Pages/Dashboard.vue`, `Pages/Appointments.vue`,
`Pages/Customers.vue`, `Pages/Customer.vue`, `Components/ui/Button.vue` (shared primitive,
migrate first — everything else using `<Button>` benefits immediately),
`Components/Agenda/AppointmentCard.vue`, `Components/Agenda/NewAppointmentModal.vue`.

**P2 (remaining 24 non-admin files)**: `Pages/Settings.vue`, `Pages/ExpenseCategories.vue`,
`Pages/MyData.vue`, `Pages/ConsentRequired.vue`, `Pages/Auth/Login.vue`,
`Pages/PublicBooking/Show.vue`, `Pages/Invitations/Accept.vue`,
`Components/CookieConsentBanner.vue`, `Pages/Professionals.vue`, `Pages/DailyEntries.vue`,
`Pages/Auth/Register.vue`, `Components/Billing/SubscribeModal.vue`, `Pages/Reports.vue`,
`Pages/Services.vue`, `Pages/Organization.vue`, `Pages/PrivacyPolicy.vue`,
`Pages/Billing/Index.vue`, `Pages/ServiceCategories.vue`, `Pages/Support.vue`,
`Components/Checkout/FinalizeAndChargeModal.vue`, `Components/Billing/PlanChangeModal.vue`,
`Components/MultiSelect.vue`, `Components/AppReconsentBanner.vue`, `Pages/Welcome.vue` (only 3
matches — likely legacy leftovers pre-dating the LP rebuild; verify and clean up, does not
require touching the scoped `<style>` block which is out of scope).

**Dynamic/computed color maps found** (the spec's edge case — confirmed real, not
hypothetical): `AppointmentCard.vue`'s `statusColors` object (`confirmed: 'bg-teal-600/10
text-teal-600'` — uses the *old* custom `teal`, must migrate) and `Reports.vue`'s
`transactionTypeConfig` object (uses plain Tailwind `green/red/orange/blue`, not the app's
custom tokens — no change needed there, confirmed by inspection, not assumed).

**`coral` retirement**: only 3 usages app-wide (`ConsentRequired.vue`, `CookieConsentBanner.vue`,
`AppReconsentBanner.vue`), all identical `to-coral-400` gradient stops. Low-risk — replace with
`to-gold-500` (or `danger`, if the LGPD/consent context calls for the more urgent-feeling
existing `danger: #A12C7B` token) in the same pass as those 3 files' P2 migration; Execute
picks whichever reads better in context, not a decision that needs to block Design approval.

---

## Error Handling Strategy

| Error Scenario                                              | Handling                                                                 | User Impact                          |
| -------------------------------------------------------------- | --------------------------------------------------------------------------- | --------------------------------------- |
| `localStorage` unavailable (private mode, storage disabled)   | `useTheme` wraps read/write in try/catch, falls back to in-memory-only state for the session | Toggle still works within the session, just doesn't persist — no crash |
| `matchMedia` unsupported (very old browser)                   | Feature-detect before calling; default to `'light'` if unavailable        | Falls back to light theme, same as no OS preference |
| Migrated page has zero pre-existing `dark:` classes and isn't touched by P1 | Explicitly allowed by spec REBR-10 (AC 5) — not an error, a known P1 boundary | Page renders in light-mode colors even when dark theme is active, until P2 covers it |

---

## Tech Decisions

| Decision                                              | Choice                                                                 | Rationale                                                                                  |
| -------------------------------------------------------- | --------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| Token namespace                                        | Replace `primary`/`teal` in place; keep `gold` name; retire `coral`         | Minimizes call-site renames (most usages keep the same class name, just new hex); `rebrand.*` is explicitly retired per spec REBR-03 |
| Full 50–900 scale generation                          | Anchor the known real hex values (light/mid/dark) at their natural scale position, algorithmically interpolate the remaining steps (HSL lightness interpolation) rather than hand-picking untraceable hex — done as a small one-off script during Tasks/Execute, not fabricated here | Spec's Knowledge Verification Chain forbids fabricating exact hex for steps that don't trace back to a real source; an interpolation algorithm is reproducible and auditable, guessing hex codes is not |
| Dark-mode mechanism                                    | Keep `dark:` Tailwind variant classes (existing half-built pattern), not a CSS-custom-property theme system | The app's semantic tokens (`secondary/surface/text/muted/border`) are flat hex, not CSS vars — switching to a var-based theme system is a much larger, separate refactor than what's in scope; 50 files already committed to the `dark:`-variant pattern, finishing it is cheaper and consistent |
| Theme persistence                                      | `localStorage`, no backend column                                          | Pure UI preference, zero cross-device sync requirement stated by the user; adding a DB column for this would be over-engineering for what's asked |
| Toggle placement                                       | `AppLayout.vue` header, next to the org switcher/notification bell         | Explicit in spec REBR-09; matches an established precedent (AD-011's org switcher) for where global chrome controls live |

---

## Tips followed

- Reuse is king: `Button.vue` migration alone propagates the new palette to most buttons
  app-wide without touching every page.
- No fabricated hex: every anchor color in this doc traces to a real `Welcome.vue` CSS custom
  property or gradient stop, verified by reading the file, not invented.
