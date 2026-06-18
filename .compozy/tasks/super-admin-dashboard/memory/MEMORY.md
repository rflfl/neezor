# Workflow Memory

Keep only durable, cross-task context here. Do not duplicate facts that are obvious from the repository, PRD documents, or git history.

## Current State

- Task 01 complete (foundation)
- **Task 02 complete:** Inertia shared props (`is_super_admin`, `impersonation`), `AdminLayout.vue`, `Admin/Dashboard.vue` placeholder, top-bar link, 8 new tests passing
- 20 admin tests total (tasks 01 + 02), 0 regressions
- `routes/admin.php` now returns `Inertia::render('Admin/Dashboard')` (not JSON)
- `HandleInertiaRequests` shares `auth.user.is_super_admin` and top-level `impersonation: null`
- `useNavigation.ts` NOT modified — `AdminLayout.vue` defines its own static admin nav

## Shared Decisions

- Admin routes use middleware groups `['web', 'auth', 'super-admin']` and `['api', 'auth', 'super-admin']` with NO `TenantMiddleware`
- `EnsureSuperAdmin` calls `TenantManager::clearCurrentTenant()` — no-tenant mode is the contract

## Shared Learnings

- `withRouting(then:)` in `bootstrap/app.php` requires `use Illuminate\Support\Facades\Route` at the top of the file
- Route prefix for api-admin is `api/admin` (NOT `api/admin/` — leading slash handled by Laravel)

## Open Risks

## Handoffs

- Task 10 (Impersonation UX) depends on task_09: `ImpersonationController::start` returns `{url, expires_at}` JSON; exit route is POST `/admin/impersonation/exit` (defined in `web.php`, only `auth` middleware, NOT `super-admin`); consume route is signed; impersonation session format is `{actor_id, target_user_id, organization_id, reason, started_at}`

- Inertia test assertions (`assertInertia`) require `->withoutVite()` on the request builder, otherwise the response returns non-Inertia content and the assertion fails with "Not a valid Inertia response"
- After `ImpersonationController::exit`, `auth()->logout()` clears the user session; tests must re-authenticate via `$this->actingAs(...)` for the next request

## Shared Learnings (continued)

- `StreamedResponse::getContent()` returns `false` — use `$response->streamedContent()` in tests to capture streamed response body content
- Tests for services used in super-admin (no-tenant) mode MUST call `TenantManager::clearCurrentTenant()` in setUp, because `TestCase::setUp()` auto-sets a tenant and `BelongsToOrganization` global scope will silently filter queries to that tenant
- In no-tenant mode, the `BelongsToOrganization` creating event does NOT auto-fill `organization_id` (it checks `hasTenant()`). Models with `organization_id` NOT in `$fillable` (e.g., `CashRegister`, `ServiceCategory`) cannot be created via factory in admin tests — must bypass factory chains or use direct DB inserts
- `BillingProvider` interface now has `setStatus(Organization, string): Subscription` method (added in task 07)
- Failure audit logs inside `DB::transaction` are rolled back by `abort(403)` exceptions — all failure paths must write to audit_logs OUTSIDE the transaction
- Impersonation exit route cannot be under `super-admin` middleware (impersonated user is not a super-admin) — it must be in `web.php` with only `auth` middleware

## Task 03 Complete

- Task 03: plans + subscriptions migrations + Plan + Subscription models + factories + PlanSeeder (3 launch plans) — **completed**
- 16 new tests, 0 pre-existing regressions (13 pre-existing CashRegister failures are unrelated)
- `Plan` is global (no `BelongsToOrganization`), `Subscription` uses `BelongsToOrganization`
- Dependencies satisfied for task_04 (BillingProvider interface + ManualBillingProvider)

## Task 05 Complete

- **Task 05 completed:** `CreateNewUser` refactored to call `BillingProvider::startTrial` instead of writing `organizations.plan`/`status` directly
- `RegistrationTest` updated: seeds `PlanSeeder`, org assertions reflect mirrored values (`status='trial'`, `plan='basic'`), 3 new tests (subscription trialing, admin attachment, plan-missing failure)
- 10 registration tests pass (1 skipped), 0 regressions on 628-pass baseline

## Task 07 Complete

- **Task 07 completed:** `TenantController` (7 methods: index, show, suspend, reactivate, changePlan, changeStatus, extendTrial), 4 FormRequest classes, 2 Inertia Vue pages (Index + Show), 1 reusable modal component (`ConfirmDestructiveModal`), 7 new routes (2 Inertia + 5 JSON), `setStatus` added to `BillingProvider` interface + ManualBillingProvider + stubs
- 30 new tests (TenantManagementTest), 157 assertions, 0 regressions (665 total passing, 13 pre-existing failures)
- Every state-changing action wraps BillingProvider + AuditLogger in `DB::transaction`
- Every action requires `reason` (5–250 chars) written to `audit_logs.metadata`
- Every action returns 403 for tenant user, 401 for guest
- Dependencies satisfied for tasks 08, 11, 12, 15

## Task 06 Complete

- **Task 06 completed:** `audit_logs` migration, `AuditLog` model (no `BelongsToOrganization`, no `SoftDeletes`, `$timestamps = false`), `AuditLogFactory`, `AuditLogger` service (`log(?User, string, ?Model, array): AuditLog`)
- `AuditLogger` is the single write path for `audit_logs` (verified by grep)
- `AuditLog` FK on `actor_id` uses `nullOnDelete` — user deletion does not cascade-delete audit rows
- 7 new tests, 635 total passing (13 pre-existing CashRegister failures unrelated)
- Dependencies satisfied for tasks 07, 08, 09, 13 (all depend on audit logging)

## Task 08 Complete

- **Task 08 completed:** `UserController` (index, show, forcePasswordReset), `Admin/Users/Index.vue`, `Admin/Users/Show.vue`, 1 JSON route + 2 Inertia routes, 12 new tests (74 assertions)
- Cross-tenant user list loads users from any org; force password reset sends via `Password::broker()->sendResetLink`
- `Notification::fake()` required for asserting `ResetPassword` notification in tests (not `Mail::assertQueued`/`assertSent`)
- 677 total passing (13 pre-existing CashRegister failures), 0 regressions
- Dependencies satisfied for tasks 09, 10 (Users/Show has force-password-reset button wired; impersonate button needs wiring by task_10)

## Task 11 Complete

- **Task 11 completed:** `PlatformMetricsService` (snapshot + invalidate + 60s cache), `Admin\DashboardController` (Inertia), `Admin\Api\DashboardController` (JSON), full `Admin/Dashboard.vue` (KPIs + MRR donut chart + acquisition line chart + sortable per-tenant table + least-active panel), `invalidate()` wired into 5 TenantController state-changing actions
- New routes: `GET /admin` (Inertia via DashboardController), `GET /api/admin/metrics` (JSON)
- 20 new tests (11 unit `PlatformMetricsServiceTest` + 9 integration `DashboardMetricsTest`), 0 regressions (736 passing, 13 pre-existing CashRegister failures unchanged)
- Test coverage includes: cache behavior, MRR summation across 3 plans, cross-tenant data, least-active exclusion of suspended, stale vs fresh cache assertion, auth gating (200/403/401)

## Task 09 Complete

- **Task 09 completed:** `impersonation_tokens` migration, `ImpersonationToken` model + factory, `ImpersonationController` (start/consume), `ImpersonationExitController` (exit), signed consume route, 3 routes (1 JSON POST `/api/admin/users/{user}/impersonate`, 1 signed GET `/admin/impersonation/{token}/consume`, 1 POST `/admin/impersonation/exit` in `web.php`)
- 26 new tests (6 unit in `ImpersonationTokenTest`, 20 integration in `ImpersonationMagicLinkTest`), 703 total passing, 0 regressions (13 pre-existing CashRegister failures unchanged)
- Dependencies satisfied for task_10 (Impersonation UX: Mailable, modal, banner, wire `impersonation` shared prop)

## Task 12 Complete

- **Task 12 completed:** Billing pages — PlanController (store, update, archive), SubscriptionController (index), InvoiceController (index), 3 Inertia pages (Plans/Index, Subscriptions/Index, Invoices/Index), 5 JSON routes
- Dependencies satisfied for task_15 (final hardening includes billing pages)

## Task 13 Complete

- **Task 13 completed:** `AuditLogController` (index + exportCsv + filters), mounted Inertia route (`/admin/audit-log`) and CSV route (`/api/admin/audit-log/export.csv`), `Admin/AuditLog/Index.vue` with filters + table + pagination + CSV export button, 17 integration tests
- Self-audit (`audit_log.view`) written on every page open, NOT on CSV export
- Free-text metadata search: SQLite uses LIKE, MySQL uses JSON_SEARCH abstraction in controller
- 779 total passing (13 pre-existing CashRegister failures), 0 regressions

## Task 15 Complete

- **Task 15 completed:** `AdminTestCase` abstract base class (extends TestCase, `RefreshDatabase`, clears tenant + creates `$this->superAdmin` in `setUp`), `HelpController` + `Admin/Help.vue` (7 sections gated by `access-admin`), dashboard empty-state checklist (3 action links when `total_tenants === 0`), least-active panel verified present (from task 11)
- `PlatformMetricsService::computeKpis()` now returns 7 keys (added `total_tenants` and `total_suspended_tenants`)
- 3 existing admin tests refactored to extend `AdminTestCase` (SuperAdminAccessTest, DashboardMetricsTest, AuditLogTest) — no assertion changes
- 3 new test files created: `HelpPageTest` (2 tests), `DashboardEmptyStateTest` (4 tests), `AdminTestCaseTest` (2 tests)
- Inertia testing: `assertInertia` with component name checks required — `assertSee` does NOT detect Vue client-side rendered content
- 808 total passing (4 skipped Jetstream API token tests), 0 regressions
- Dependencies for task 16 (Verification pass) satisfied
