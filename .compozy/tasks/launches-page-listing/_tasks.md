# Lançamentos — Restore Listing, Add Error & Empty States — Task List

## Tasks

| # | Title | Status | Complexity | Dependencies |
|---|-------|--------|------------|--------------|
| 01 | Add regression test pinning the listing URL shape | completed | low | — |
| 02 | Inline `/api` prefix on all `api.*` calls in `DailyEntries.vue` | completed | low | 01 |
| 03 | Add `loadError` ref + `humanMessage` helper, capture fetch errors in `fetchEntries` | completed | low | 02 |
| 04 | Render inline error banner with retry button in the template | completed | low | 03 |
| 05 | Update empty-state copy and add the closed-cash-register hint | completed | low | 02 |
| 06 | Run full test suite and manual verification checklist | completed | low | 01, 02, 03, 04, 05 |
