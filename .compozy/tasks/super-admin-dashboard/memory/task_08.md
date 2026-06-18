# Task Memory: task_08.md

Keep only task-local execution context here. Do not duplicate facts that are obvious from the repository, task file, PRD documents, or git history.

## Objective Snapshot

- Implemented cross-tenant user directory (UserController + 2 Vue pages + routes + tests)
- 12 new tests passing, 0 regressions (677 total passing, 13 pre-existing CashRegister failures)

## Important Decisions

- `Notification::fake()` used instead of `Mail::fake()` for password reset tests — the `ResetPassword` notification is sent via the notification system, not directly through Mail facade
- `forcePasswordReset` accepts optional `reason` field in request body, defaults to "Force password reset by super-admin."
- No `last_login_at` column exists on User model — using `created_at`/`updated_at` as proxies for user timeline

## Learnings

- Password::broker()->sendResetLink() returns a status string; must check against Password::RESET_LINK_SENT
- `Mail::assertQueued` and `Mail::assertSent` don't work for ResetPassword notifications — must use `Notification::assertSentTo`
- `withoutVite()` needed for Inertia page tests

## Files / Surfaces

- `app/Http/Controllers/Admin/UserController.php` — new, 3 methods (index, show, forcePasswordReset)
- `routes/admin.php` — added /admin/users and /admin/users/{user} Inertia routes
- `routes/api-admin.php` — added POST /api/admin/users/{user}/force-password-reset
- `resources/js/Pages/Admin/Users/Index.vue` — new, paginated table with search
- `resources/js/Pages/Admin/Users/Show.vue` — new, detail page with orgs + force password reset
- `tests/Feature/Admin/UserManagementTest.php` — new, 12 integration tests (74 assertions)

## Errors / Corrections

- None

## Ready for Next Run

- Ready
- Dependencies satisfied for tasks 09 and 10 (Users/Show needs impersonate button wired by task_10)
