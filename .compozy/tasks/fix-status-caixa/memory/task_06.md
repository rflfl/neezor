# Task Memory: task_06.md

Keep only task-local execution context here. Do not duplicate facts that are obvious from the repository, task file, PRD documents, or git history.

## Objective Snapshot

Extend Inertia `auth.user` shared props with `role` and `organization_id`.

## Important Decisions

- Role is resolved via `User::getRoleForOrganization($tenant)` which returns the pivot role string; normalized to `'attendant'` when tenant is null.
- `organization_id` comes from `$tenant->id` (nullable via `?->`).
- TypeScript type uses `'admin' | 'attendant'` literal union for `role`, `number` for `organization_id`.

## Learnings

- `HandleInertiaRequestsReconsentTest` already covers the middleware's `auth.user` shape; additive fields don't break it.
- `ConsentRequired.vue` also has a `usePage<{}>()` type declaration that needed updating.
- The existing factory helper already creates user-org pivot with role for admin and attendant test scenarios.

## Files / Surfaces

- `app/Http/Middleware/HandleInertiaRequests.php` — added `use TenantManager`, resolved `$tenant`, added `role` and `organization_id` to `auth.user` array.
- `resources/js/Layouts/AppLayout.vue` — updated `usePage` type to include `id`, `name`, `email`, `role`, `organization_id`.
- `resources/js/Pages/ConsentRequired.vue` — updated `usePage` type similarly.

## Errors / Corrections

None.

## Ready for Next Run

Yes — all implementation, tests, and build verification complete.
