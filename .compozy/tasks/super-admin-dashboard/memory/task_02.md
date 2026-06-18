# Task Memory: task_02.md

## Objective Snapshot

Add `is_super_admin` + `impersonation` to Inertia shared props, create `AdminLayout.vue` and `Admin/Dashboard.vue` placeholder, wire route to Inertia render, add conditional top-bar link in `AppLayout.vue`.

## Important Decisions

- `AdminLayout.vue` uses static admin nav in `<script setup>` rather than `useNavigation.ts` to keep tenant/admin concerns separate
- Admin nav items defined: Dashboard, Tenants, Users, Billing, Audit Log — only Dashboard is wired in this task
- `routes/admin.php` uses closure with `Inertia::render()` — no controller yet (can be extracted later)
- `assertSee` doesn't work for Inertia Vue components (they render client-side); tests assert via `inertiaProps()` instead

## Learnings

- Inertia page rendering in tests needs `->withoutVite()` to avoid asset manifest errors
- `inertiaProps('key')` on TestResponse extracts shared props from the Inertia payload
- Admin route tests need `TenantManager::clearCurrentTenant()` in setUp because TestCase pre-sets one

## Files / Surfaces

- **Modified:** `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/Layouts/AppLayout.vue`
- **Created:** `resources/js/Layouts/AdminLayout.vue`, `resources/js/Pages/Admin/Dashboard.vue`
- **Updated:** `routes/admin.php` (JSON → Inertia::render)
- **Tests created:** `tests/Feature/Admin/InertiaAdminPageTest.php` (8 tests)
- **Tests updated:** `tests/Feature/Admin/SuperAdminAccessTest.php` (added `->withoutVite()`)

## Errors / Corrections

- Initial `assertSee('Admin Console')` test failed because Vue renders components client-side — switched to `inertiaProps()` assertions

## Ready for Next Run

- Task complete — all 20 admin tests pass, 0 regressions
- Pre-existing CashRegister failures (13) unchanged
