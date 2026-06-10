# TechSpec: Super-Admin Dashboard

## Executive Summary

The super-admin dashboard is built as a first-class Inertia + Vue 3 + shadcn/ui console mounted at `/admin/*` on the main Neezor application, behind a new `is_super_admin` boolean on `users` and an `EnsureSuperAdmin` middleware. The admin area operates in **no-tenant mode** by design: `EnsureSuperAdmin` calls `TenantManager::clearCurrentTenant()` on every request, and the existing `BelongsToOrganization` global scope's `if ($tenantId)` guard makes all cross-tenant queries automatic. Impersonation is the one structured exception — it sets a tenant context inside a `DB::transaction`, audit-logs entry and exit, and is the only way to leave.

A new `BillingProvider` interface (`app/Services/Billing/BillingProvider.php`) with a working `ManualBillingProvider` (the MVP default) and stubbed `AsaasBillingProvider` / `StripeBillingProvider` (Phase 2) makes adding a real payment provider a one-adapter change. A new `BillingServiceProvider` and `config/billing.php` wire the binding; the `BILLING_DRIVER` env var is the operator's switch. Subscription state is persisted in a new `subscriptions` table and **write-through mirrored** to the existing `organizations.plan` and `organizations.status` columns (kept denormalized).

Impersonation magic links are built with `URL::temporarySignedRoute` (transport-layer tamper + 15-minute expiry) backed by an `impersonation_tokens` table with SHA-256-hashed secrets and `used_at` enforcement (application-layer single-use). A persistent, high-contrast `ImpersonationBanner.vue` is the only signal that the session is impersonating.

The platform dashboard aggregates cross-tenant metrics via a new `PlatformMetricsService` and caches the payload for 60 seconds. Every state-changing super-admin action is captured in an `audit_logs` table (append-only, no `updated_at`) by a single `AuditLogger` service. Route-level `super-admin` middleware **plus** `Gate::authorize('access-admin')` in every controller provide belt-and-suspenders authorization; the existing `Gate::after` denial logger in `AppServiceProvider` automatically trips when a tenant user hits `/admin/*`.

**Primary technical trade-off:** we accept that no-tenant mode is a structural exception to the rest of the app (impersonation being the only controlled exception to that) in exchange for the simplest possible cross-tenant query semantics. The alternative — explicit `withoutGlobalScope('organization')` on every admin query — was rejected as verbose and easy to forget, with no defense-in-depth benefit (forgetting the call returns tenant-scoped data, not platform data).

## System Architecture

### Component Overview

The super-admin console is a vertical slice of the Neezor codebase with its own routing, controllers, services, models, and Vue pages. It does **not** introduce a new framework, design system, or runtime — it reuses Inertia 2.0, Vue 3, shadcn/ui, Tailwind, ApexCharts, and Ziggy. It is a peer of the tenant app, not a sub-app.

| Component | Purpose | Boundary |
|---|---|---|
| `EnsureSuperAdmin` middleware | Reject non-super-admin users; clear tenant context | `app/Http/Middleware/EnsureSuperAdmin.php` |
| `routes/admin.php` (Inertia) + `routes/api-admin.php` (JSON) | Two route files mounted under `/admin` and `/api/admin` | `routes/` |
| `AdminLayout.vue` | Distinct Inertia layout with admin nav and persistent impersonation banner slot | `resources/js/Layouts/AdminLayout.vue` |
| `HandleInertiaRequests` middleware | Shares `auth.user.is_super_admin` and `impersonation` props globally | `app/Http/Middleware/HandleInertiaRequests.php` |
| `App\Models\User` (+ `isSuperAdmin()`) | Boolean column + method on the existing User model | `app/Models/User.php` |
| `BillingProvider` interface | Contract for plan, subscription, and event operations | `app/Services/Billing/BillingProvider.php` |
| `ManualBillingProvider` | MVP billing implementation (DB-only) | `app/Services/Billing/ManualBillingProvider.php` |
| `AsaasBillingProvider` / `StripeBillingProvider` | Stubs throwing on use (Phase 2) | `app/Services/Billing/` |
| `BillingServiceProvider` | Binds `BillingProvider` to configured driver | `app/Providers/BillingServiceProvider.php` |
| `PlatformMetricsService` | Composes the dashboard payload | `app/Services/Admin/PlatformMetricsService.php` |
| `AuditLogger` | Single entry point: `AuditLogger::log(actor, action, target, metadata)` | `app/Services/Admin/AuditLogger.php` |
| `ImpersonationToken` model + controller | Issue, consume, exit magic links | `app/Models/ImpersonationToken.php`, `app/Http/Controllers/Admin/ImpersonationController.php` |
| `MakeSuperAdmin` artisan command | CLI bootstrap of the role | `app/Console/Commands/MakeSuperAdmin.php` |
| `Plans`, `Subscriptions`, `AuditLog`, `ImpersonationToken` models | New Eloquent models | `app/Models/` |
| `Admin/*` Vue pages | Inertia pages for dashboard, tenants, users, billing, audit log | `resources/js/Pages/Admin/` |

**Data flow for a typical admin action (e.g., "suspend tenant"):**

1. Vue page (`Admin/Tenants/Index.vue`) `POST`s to `/api/admin/tenants/{org}/suspend` via Ziggy.
2. The route group runs `auth` → `super-admin` middleware. `super-admin` calls `TenantManager::clearCurrentTenant()`.
3. The controller method calls `Gate::authorize('access-admin')` (second line of defense) and validates the request.
4. Inside `DB::transaction`:
   - `Organization::find($id)->update(['status' => 'suspended'])`.
   - `Subscription::where('organization_id', $id)->update(['status' => 'canceled'])` (write-through).
   - `AuditLogger::log(actor, 'tenant.suspend', $org, ['reason' => $reason, 'previous_status' => 'active'])`.
5. Response `200` with the updated tenant resource. Vue page refetches the tenant list.

**Data flow for impersonation entry:**

1. Admin clicks "Impersonate" on a user. `ImpersonationController::start` generates a `Str::random(64)` token, inserts a hashed row in `impersonation_tokens`, builds `URL::temporarySignedRoute('admin.impersonation.consume', now()->addMinutes(15), ['token' => $token])`, queues the Mailable, and returns the URL.
2. Admin opens the link. The `signed` middleware validates the signature and expiry.
3. `ImpersonationController::consume` hashes the token, `LockForUpdate()`s the row, asserts `used_at IS NULL AND expires_at > NOW()`, marks `used_at = now()`, calls `TenantManager::setCurrentTenant($org)`, `auth()->login($targetUser)`, sets `session(['impersonation' => [...])`, and writes an audit log entry.
4. `HandleInertiaRequests` exposes `impersonation` to Vue. The persistent banner renders on every page.
5. The admin clicks "Exit impersonation" → `ImpersonationController::exit` logs out, clears the tenant, writes the audit log, and redirects to `/admin/users`.

**External system interactions:** none in MVP. The stubs for Asaas and Stripe throw on every method; no HTTP calls are made. `Mail::to(...)->queue(...)` queues the magic-link email via the configured mail driver (Resend per `composer.json`, but driver-agnostic).

## Implementation Design

### Core Interfaces

#### `BillingProvider` (the primary contract other components depend on)

```php
namespace App\Services\Billing;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use Carbon\Carbon;

interface BillingProvider
{
    /** @return Plan[] */
    public function listPlans(): array;

    public function getCurrentSubscription(Organization $organization): ?Subscription;

    public function startTrial(Organization $organization, Plan $plan, Carbon $trialEndsAt): Subscription;

    public function changePlan(Organization $organization, Plan $plan): Subscription;

    public function cancel(Organization $organization): Subscription;

    public function resume(Organization $organization): Subscription;

    public function extendTrial(Organization $organization, Carbon $newTrialEnd): Subscription;

    public function recordManualEvent(Organization $organization, array $payload): void;

    public function driver(): string;
}
```

Error handling convention: adapters throw domain exceptions (`PlanArchivedException`, `OrganizationSuspendedException`, `NoActiveSubscriptionException`) that map to HTTP 422 in the controllers. The `ManualBillingProvider` enforces "cannot assign an archived plan" and "cannot extend trial on a non-trial subscription" as business invariants.

#### `AuditLogger` (single write path for the audit log)

```php
namespace App\Services\Admin;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    public function log(
        ?User $actor,
        string $action,
        ?Model $target = null,
        array $metadata = [],
    ): \App\Models\AuditLog {
        return \App\Models\AuditLog::create([
            'actor_id'    => $actor?->id,
            'action'      => $action,
            'target_type' => $target ? get_class($target) : null,
            'target_id'   => $target?->getKey(),
            'metadata'    => $metadata + [
                'ip'         => request()?->ip(),
                'user_agent' => request()?->userAgent(),
            ],
        ]);
    }
}
```

The `metadata` array always carries `ip` and `user_agent` for free; callers add `reason`, `before/after` snapshots, etc. Append-only — no `update()` ever called.

#### `PlatformMetricsService::snapshot(string $range): array`

The single function that the dashboard calls. Returns the full payload shape (KPIs + chart data + per-tenant table). Internally uses `DB::transaction`-less read queries, `Cache::remember('admin.metrics.'.$range, 60, fn () => ...)` for the 60-second cache, and an explicit `PlatformMetricsService::invalidate()` method called by any state-changing action that affects the metrics (suspend, change plan, new signup) so the next dashboard load is fresh.

### Data Models

#### New column on `users`

```php
// migration: 2026_06_08_130000_add_is_super_admin_to_users_table.php
Schema::table('users', function (Blueprint $table) {
    $table->boolean('is_super_admin')->default(false)->index();
});
```

`User::$fillable` adds `is_super_admin`. `User::$casts` adds `'is_super_admin' => 'boolean'`. New method:

```php
public function isSuperAdmin(): bool { return (bool) $this->is_super_admin; }
```

`UserFactory` adds a `superAdmin()` state method.

#### `plans` table

```php
Schema::create('plans', function (Blueprint $table) {
    $table->id();
    $table->string('slug', 50)->unique();         // 'basic', 'pro', 'enterprise'
    $table->string('name');
    $table->unsignedBigInteger('price_cents');   // store in cents, display in BRL
    $table->string('currency', 3)->default('BRL');
    $table->text('description')->nullable();
    $table->boolean('is_active')->default(true);
    $table->timestamp('archived_at')->nullable();
    $table->timestamps();
});
```

Seeded with three rows (`basic`, `pro`, `enterprise`) — prices TBD by the founder. **No** `BelongsToOrganization` trait (global catalog).

#### `subscriptions` table

```php
Schema::create('subscriptions', function (Blueprint $table) {
    $table->id();
    $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
    $table->foreignId('plan_id')->constrained('plans');
    $table->string('status', 20);                       // 'trialing', 'active', 'canceled', 'past_due'
    $table->timestamp('trial_ends_at')->nullable();
    $table->timestamp('current_period_start')->nullable();
    $table->timestamp('current_period_end')->nullable();
    $table->string('provider', 20)->default('manual'); // 'manual', 'asaas', 'stripe'
    $table->string('provider_subscription_id')->nullable();
    $table->timestamps();
    $table->index(['organization_id', 'status']);
});
```

`Subscription` model uses `BelongsToOrganization` trait. Relations: `organization()`, `plan()`. Casts: `trial_ends_at` and `current_period_*` to `datetime`, `status` to `string` (PHP 8.1 enums deferred — string cast matches existing `Organization` style).

#### `audit_logs` table

```php
Schema::create('audit_logs', function (Blueprint $table) {
    $table->id();
    $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
    $table->string('action', 80)->index();
    $table->string('target_type', 80)->nullable()->index();
    $table->unsignedBigInteger('target_id')->nullable()->index();
    $table->json('metadata')->nullable();
    $table->string('ip', 45)->nullable();
    $table->text('user_agent')->nullable();
    $table->timestamp('created_at')->useCurrent();
    $table->index(['target_type', 'target_id']);
    $table->index('created_at');
});
```

Append-only — no `updated_at`, no soft deletes. The `AuditLog` model does **not** use `BelongsToOrganization` (global log). Read access is itself logged (F7 from the PRD) by a controller-level audit call.

#### `impersonation_tokens` table

```php
Schema::create('impersonation_tokens', function (Blueprint $table) {
    $table->id();
    $table->string('token_hash', 64)->unique();   // sha256(Str::random(64))
    $table->foreignId('actor_id')->constrained('users')->cascadeOnDelete();
    $table->foreignId('target_user_id')->constrained('users')->cascadeOnDelete();
    $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
    $table->string('reason', 250);
    $table->timestamp('expires_at');
    $table->timestamp('used_at')->nullable();
    $table->timestamp('revoked_at')->nullable();
    $table->timestamp('created_at')->useCurrent();
    $table->index(['target_user_id', 'used_at']);
    $table->index(['actor_id', 'created_at']);
});
```

`ImpersonationToken` model does **not** use `BelongsToOrganization` (global concern). Relations: `actor()`, `targetUser()`, `organization()`. Casts: timestamps to `datetime`.

### API Endpoints

All admin routes are mounted on `routes/api-admin.php` (JSON) and `routes/admin.php` (Inertia pages), both under the `auth` + `super-admin` middleware groups. No `TenantMiddleware` on these route groups.

#### Inertia pages (GET)

| Method | Path | Controller | Returns |
|---|---|---|---|
| GET | `/admin` | `Admin\DashboardController` | `Inertia::render('Admin/Dashboard', $payload)` |
| GET | `/admin/tenants` | `Admin\TenantController@index` | `Inertia::render('Admin/Tenants/Index', $tenants)` |
| GET | `/admin/tenants/{organization}` | `Admin\TenantController@show` | `Inertia::render('Admin/Tenants/Show', $tenant)` |
| GET | `/admin/users` | `Admin\UserController@index` | `Inertia::render('Admin/Users/Index', $users)` |
| GET | `/admin/users/{user}` | `Admin\UserController@show` | `Inertia::render('Admin/Users/Show', $user)` |
| GET | `/admin/billing/plans` | `Admin\Billing\PlanController@index` | `Inertia::render('Admin/Billing/Plans/Index', $plans)` |
| GET | `/admin/billing/subscriptions` | `Admin\Billing\SubscriptionController@index` | `Inertia::render('Admin/Billing/Subscriptions/Index', $subs)` |
| GET | `/admin/billing/invoices` | `Admin\Billing\InvoiceController@index` | `Inertia::render('Admin/Billing/Invoices/Index', $events)` |
| GET | `/admin/audit-log` | `Admin\AuditLogController@index` | `Inertia::render('Admin/AuditLog/Index', $logs)` |
| GET | `/admin/help` | `Admin\HelpController@index` | `Inertia::render('Admin/Help', [...])` (static content) |

#### JSON API (POST/PUT/DELETE) under `/api/admin/*`

| Method | Path | Description |
|---|---|---|
| GET | `/api/admin/metrics?range=30d` | Cached metrics payload for the dashboard |
| POST | `/api/admin/tenants/{organization}/suspend` | Body: `{reason: string}` |
| POST | `/api/admin/tenants/{organization}/reactivate` | Body: `{reason: string}` |
| POST | `/api/admin/tenants/{organization}/change-plan` | Body: `{plan_id: int, reason: string}` |
| POST | `/api/admin/tenants/{organization}/change-status` | Body: `{status: 'active'|'trial'|'suspended', reason: string}` |
| POST | `/api/admin/tenants/{organization}/extend-trial` | Body: `{days: int, reason: string}` |
| POST | `/api/admin/users/{user}/impersonate` | Body: `{reason: string}` → returns `{url, expires_at}` |
| POST | `/api/admin/users/{user}/force-password-reset` | Body: none → queues reset email |
| POST | `/api/admin/users/{user}/revoke-impersonation-token` | Body: `{token_id: int}` |
| POST | `/api/admin/billing/plans` | Body: `{slug, name, price_cents, currency, description}` |
| PUT | `/api/admin/billing/plans/{plan}` | Body: any subset |
| POST | `/api/admin/billing/plans/{plan}/archive` | Body: `{reason}` |
| GET | `/api/admin/billing/subscriptions` | List with filters |
| GET | `/api/admin/audit-log` | Filters: actor_id, action, target_type, target_id, from, to, q (free-text) |
| GET | `/api/admin/audit-log/export.csv` | Same filters, returns `text/csv` stream |
| POST | `/admin/impersonation/exit` | Body: none → log out, clear tenant, redirect to `/admin/users` |

The signed consume route is not in the JSON API; it is a web route on `routes/admin.php` because it performs `auth()->login()` and a redirect:

| Method | Path | Description |
|---|---|---|
| GET | `/admin/impersonation/{token}/consume` | Middleware: `signed`; consumes the token, logs in, redirects to tenant dashboard. |

#### Cross-cutting request/response shapes

- **Validation errors**: standard Laravel 422 with field-level errors (matches existing API).
- **Authorization failures**: 403 with `{message: "Super-admin access required."}`.
- **State-change responses**: 200 with the updated resource (single object) or 200 with `{redirect: '...'}` for actions that should re-navigate.
- **CSV export**: streamed response with `Content-Type: text/csv; charset=UTF-8` and `Content-Disposition: attachment; filename="audit-log-YYYY-MM-DD.csv"`.

## Integration Points

The super-admin console is **internal to the Neezor codebase**. It does not integrate with any external system in the MVP. The integration points below are stubs that Phase 2 will fill in.

- **Email delivery (magic-link, password-reset)**: queues via Laravel's `Mail::to(...)->queue(...)` pattern (see `app/Mail/MonthlyReport.php` and `app/Console/Commands/SendMonthlyReport.php`). The mail driver is configured in `config/mail.php` (default `log` in tests, Resend in production per `composer.json` requires `resend/resend-php`).
- **Payment providers (Asaas, Stripe)**: stubbed classes throw `BadMethodCallException` on every method. Config keys exist in `config/billing.php` for future credentials (`ASAAS_API_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`). No HTTP client is configured in MVP. Phase 2 will add a webhook controller (e.g., `app/Http/Controllers/Admin/Billing/AsaasWebhookController.php`) that the PSP will call.
- **Security audit log (existing)**: the `Gate::after` denial logger in `AppServiceProvider` continues to write to Laravel's `security` log channel. The new `audit_logs` table is **separate** — it tracks successful state changes, not denials.
- **No file storage, no queues beyond Laravel's default DB queue, no third-party APIs**.

## Impact Analysis

| Component | Impact Type | Description and Risk | Required Action |
|---|---|---|---|
| `app/Models/User.php` | modified | Adds `is_super_admin` fillable/cast and `isSuperAdmin()`. Risk: low — additive change, default `false`. | Update model + `UserFactory` |
| `database/factories/UserFactory.php` | modified | Adds `is_super_admin` to definition (default `false`) and a `superAdmin()` state. Risk: low. | Update factory |
| `app/Http/Middleware/HandleInertiaRequests.php` | modified | Adds `is_super_admin` to `auth.user` and a top-level `impersonation` prop. Risk: low — additive, typed in Vue. | Inject the two props |
| `app/Providers/AppServiceProvider.php` | modified | Adds `Gate::define('access-admin', ...)`. Risk: low — single line. | Add the gate |
| `app/Actions/Fortify/CreateNewUser.php` | modified | Refactor to call `BillingProvider::startTrial` instead of writing `organizations.plan = 'trial'` directly. Risk: medium — touches the registration hot path; must preserve existing behavior. | Inject `BillingProvider` and replace the direct write |
| `bootstrap/app.php` | modified | Adds `super-admin` middleware alias and mounts `routes/admin.php` + `routes/api-admin.php`. Risk: low. | Add alias + `then:` callback |
| `bootstrap/providers.php` | modified | Registers `BillingServiceProvider`. Risk: low. | Add the provider |
| `resources/js/Layouts/AppLayout.vue` | modified | Adds a top-bar "Admin Console" link gated on `is_super_admin`. Risk: low. | Add the conditional link |
| `database/seeders/ProductionSeeder.php` | modified | Per ADR-001, does **not** create a super-admin by default. Risk: low. | Confirm no super-admin seeding |
| New tables: `plans`, `subscriptions`, `audit_logs`, `impersonation_tokens` | new | Four new migrations. Risk: low — fresh tables, no FK conflicts. | Add migrations |
| New models: `Plan`, `Subscription`, `AuditLog`, `ImpersonationToken` | new | Four new Eloquent models. Risk: low. | Add models + factories |
| `app/Services/Billing/*` (5 files) | new | Interface + 3 classes + provider. Risk: low. | Add files |
| `app/Services/Admin/*` (2 files) | new | `PlatformMetricsService` + `AuditLogger`. Risk: low. | Add files |
| `app/Http/Controllers/Admin/*` (~10 files) | new | Admin controller tree. Risk: low. | Add files |
| `app/Http/Middleware/EnsureSuperAdmin.php` | new | Middleware. Risk: low. | Add file |
| `app/Console/Commands/MakeSuperAdmin.php` | new | CLI. Risk: low. | Add file |
| `app/Mail/ImpersonationMagicLink.php` | new | Mailable. Risk: low. | Add file |
| `resources/js/Layouts/AdminLayout.vue` | new | Layout. Risk: low. | Add file |
| `resources/js/Pages/Admin/*` (~10 pages) | new | Pages. Risk: low. | Add files |
| `resources/js/Components/Admin/*` (~3 components) | new | Banner + modals. Risk: low. | Add files |
| `resources/views/emails/admin/impersonation-magic-link.blade.php` | new | Email view. Risk: low. | Add file |
| `tests/Feature/Admin/*` + `tests/Unit/*` | new | Test suite. Risk: low. | Add files |
| `config/billing.php` | new | Config. Risk: low. | Add file |
| `routes/admin.php` + `routes/api-admin.php` | new | Route files. Risk: low. | Add files |

**Net blast radius:** 5 modified files, ~35 new files. The largest single change is `app/Actions/Fortify/CreateNewUser.php` (refactor to call `BillingProvider::startTrial`). All other modifications are additive.

## Testing Approach

### Unit Tests

- **`tests/Unit/Services/Billing/ManualBillingProviderTest.php`** — exercises every interface method against an in-memory SQLite, asserts write-through to `organizations.plan` and `organizations.status`, asserts audit log entries are written with correct `action` and `metadata`. Uses `User::factory()->create()` and `Organization::factory()->create()`.
- **`tests/Unit/Services/Admin/PlatformMetricsServiceTest.php`** — seeds 3 organizations with different plans, dates, and activity levels; asserts the payload's KPI counts, MRR sum, and per-tenant table are correct. Asserts `Cache::remember` is invoked.
- **`tests/Unit/Services/Admin/AuditLoggerTest.php`** — asserts the log entry contains actor, action, target, IP, and user agent; asserts `metadata.ip` is sourced from `request()->ip()`.
- **`tests/Unit/ImpersonationTokenTest.php`** — covers used, expired, and revoked states; asserts the hashed token matches `sha256(plaintext)`; asserts `LockForUpdate` is called.

Mocking strategy: `BillingProvider` is bound to a real `ManualBillingProvider` in unit tests (no HTTP, no DB stub). `Mail::fake()` is enabled globally in `tests/TestCase.php`. `Cache::shouldReceive('remember')` is used in the metrics test to assert the cache key.

### Integration Tests

Located under `tests/Feature/Admin/`. Pattern (mirrors `tests/Feature/Api/CustomerApiTest.php`):

```php
class TenantManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        TenantManager::clearCurrentTenant();   // admin mode
        $this->superAdmin = User::factory()->create(['is_super_admin' => true]);
    }

    public function test_super_admin_can_suspend_tenant()
    {
        $org = Organization::factory()->create(['status' => 'active']);
        $response = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$org->id}/suspend", ['reason' => 'test']);
        $response->assertOk();
        $this->assertDatabaseHas('organizations', ['id' => $org->id, 'status' => 'suspended']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'tenant.suspend',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    public function test_tenant_user_gets_403_on_admin_endpoint()
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);
        $this->actingAs($tenantUser)
            ->postJson("/api/admin/tenants/1/suspend", ['reason' => 'test'])
            ->assertForbidden();
    }

    public function test_metrics_endpoint_returns_cross_tenant_aggregation()
    {
        $a = Organization::factory()->create();
        $b = Organization::factory()->create();
        DailyServiceEntry::factory()->count(3)->create(['organization_id' => $a->id]);
        DailyServiceEntry::factory()->count(2)->create(['organization_id' => $b->id]);
        $this->actingAs($this->superAdmin)
            ->getJson('/api/admin/metrics?range=30d')
            ->assertOk()
            ->assertJsonFragment(['organizations' => 2])
            ->assertJsonFragment(['daily_service_entries' => 5]);
    }
}
```

#### Critical integration tests (per ADR risks)

- `AccessControlTest::test_tenant_user_gets_403_on_every_admin_endpoint` — loops over every `/api/admin/*` route and asserts 403.
- `ImpersonationMagicLinkTest` — 6 cases: valid link authenticates, expired link rejects, used link rejects, revoked link rejects, tampered signature rejects, wrong target rejects, concurrent use is safe.
- `AuditLogTest::test_every_state_changing_action_writes_an_audit_log` — one assertion per controller action.
- `BillingWriteThroughTest::test_plan_change_mirrors_to_organization_column` — change plan via `ManualBillingProvider`; assert `organizations.plan` is updated in the same transaction.
- `NoTenantModeTest::test_creating_subscription_requires_explicit_organization_id` — asserts the `BelongsToOrganization` trait does not auto-fill `organization_id` in no-tenant mode (positive safety check that an admin creating a sub does not silently get a NULL FK).

### Test data

Factories: `PlanFactory`, `SubscriptionFactory`, `AuditLogFactory`, `ImpersonationTokenFactory` are added. Each is the minimum needed for the test suite (no overkill). `UserFactory` gains a `superAdmin()` state and the `is_super_admin` field defaulting to `false`.

### Environment

Tests run on SQLite in-memory (per `phpunit.xml` / `TestCase.php`). `Mail::fake()` is set in `TestCase::setUp()`. No new environment dependencies. The `signed` middleware depends on `APP_KEY` — tests inherit this from the existing `.env.testing` (or generated by `php artisan key:generate` in CI).

## Development Sequencing

### Build Order

The build order is strict: each step depends on the previous one. Each step is small enough to ship as a single PR (or a small batch of PRs).

1. **Foundation: `is_super_admin` + `EnsureSuperAdmin` + tenant scope decision** — no dependencies. Adds the `users.is_super_admin` column, the `User::isSuperAdmin()` method, `UserFactory::superAdmin()` state, the `EnsureSuperAdmin` middleware, the `super-admin` alias in `bootstrap/app.php`, the `Gate::define('access-admin', ...)` in `AppServiceProvider`, and the new `routes/admin.php` + `routes/api-admin.php` (initially empty). **Verification:** `php artisan test` still green; `actingAs($superAdmin)->get('/admin')` returns 200 (empty route) and `actingAs($tenantUser)->get('/admin')` returns 403.

2. **Shared props + AdminLayout + minimal Dashboard page** — depends on step 1. Updates `HandleInertiaRequests` to share `is_super_admin` and a placeholder `impersonation` (always null for now). Creates `AdminLayout.vue`, a minimal `Admin/Dashboard.vue` with a "Hello, super-admin" message, and a top-bar link from `AppLayout.vue` to `/admin`. **Verification:** super-admin sees the link and the new page; tenant user does not see the link; existing pages still render unchanged.

3. **`plans` + `Subscription` models + `ManualBillingProvider` (read-only) + seeder** — depends on step 1. Adds the `plans` and `subscriptions` migrations, the two models, the `PlanFactory` and `SubscriptionFactory`, the `BillingProvider` interface, the `ManualBillingProvider` (with `listPlans` and `getCurrentSubscription` only for now), the `BillingServiceProvider`, the `config/billing.php` config, the `AsaasBillingProvider` and `StripeBillingProvider` stubs, and a `PlanSeeder` for the three launch plans. **Verification:** `php artisan tinker` → `app(BillingProvider::class)->driver()` returns `'manual'`; `app(BillingProvider::class)->listPlans()` returns three plans.

4. **`AuditLogger` service + `audit_logs` migration + `AuditLog` model + first audited action (suspend tenant)** — depends on step 1. Adds the `audit_logs` migration and model, the `AuditLogger` service, and the `TenantController::suspend` action with audit log call. **Verification:** suspend a tenant; assert row in `audit_logs`.

5. **Tenant management pages (Index + Show) + suspend / reactivate / change-plan / change-status / extend-trial actions** — depends on steps 2, 3, 4. Builds the tenant list and detail pages and the five state-changing actions. Each action calls `BillingProvider` and `AuditLogger`. **Verification:** every action updates the DB, mirrors to `organizations.plan` / `.status`, writes an audit log entry, and is forbidden for tenant users.

6. **User directory (Index + Show) + force password reset** — depends on step 2. Builds the cross-tenant user list, user detail, and password reset action (uses Fortify's `Password::broker()`). **Verification:** super-admin finds a user across orgs; reset email is queued (asserted via `Mail::assertQueued`).

7. **Impersonation: signed URL + DB-backed single-use token + start/consume/exit flow** — depends on step 2. Adds the `impersonation_tokens` migration and model, `ImpersonationController` (start, consume, exit), the `ImpersonationMagicLink` Mailable, the email view, the impersonation modal in Vue, the `ImpersonationBanner.vue` component, and the `ImpersonationExitController`. Wires `impersonation` into `HandleInertiaRequests`. **Verification:** the 6 magic-link test cases all pass; audit log records start and end.

8. **PlatformMetricsService + cached `/api/admin/metrics` + Dashboard page (KPIs + charts + per-tenant table)** — depends on steps 2 and 5. Builds the service, the cached endpoint, the dashboard payload, and the full Dashboard page (acquisition, MRR, operational health). **Verification:** metrics endpoint returns aggregated counts; cache key is set; cross-tenant aggregation test passes.

9. **Billing pages: Plans CRUD, Subscriptions list, Invoices/events list** — depends on step 5. Builds the three Inertia pages and the `PlanController` actions (`store`, `update`, `archive`). The `BillingProvider` interface gains the write methods (`changePlan`, `cancel`, `extendTrial`, `recordManualEvent`, `startTrial`) — `ManualBillingProvider` implements them, stubs throw. **Verification:** all CRUD actions work; archiving a plan prevents new assignments; the `ManualBillingProvider` is exercised by integration tests.

10. **Audit log page (Index + filters + CSV export)** — depends on step 4. Builds the page, the filters, the CSV stream, and the "view is logged" self-audit call. **Verification:** every filter works; CSV download has correct headers and content.

11. **CLI command `make:super-admin` + final hardening** — depends on step 1. Adds the command (modeled on `SendMonthlyReport.php`), adds a `--revoke` option, and runs the full `php artisan test` + `npm run check:imports` + `vendor/bin/pint` suite. **Verification:** `php artisan make:super-admin founder@example.com` promotes the user; `php artisan make:super-admin founder@example.com --revoke` demotes; lint and tests are green.

12. **Documentation + final UX pass** — depends on step 11. Adds the `/admin/help` static page with the 3-4-sentence help text per area, the empty-state checklist, and the dashboard's "least active tenants" default view. **Verification:** the help page renders; the checklist links resolve; the founder can complete the full user journey from the PRD.

### Technical Dependencies

- **`APP_KEY`** must be set in every environment (already required for the rest of the app; the `signed` middleware depends on it). No new env var in MVP beyond `BILLING_DRIVER` (default `manual`).
- **Mail driver** must be configured (any of `log`, `smtp`, `resend`, `mailgun`, etc.). Tests use `Mail::fake()` and the `log` driver; production uses Resend per `composer.json`.
- **No new Composer packages** in MVP. All primitives (`URL::temporarySignedRoute`, `signed` middleware, `Cache`, `Mail::queue`, `DB::transaction`) are part of Laravel 13 core.
- **No new npm packages** in MVP. The Inertia + Vue 3 + shadcn/ui + ApexCharts stack already supports everything (ApexCharts is used in `resources/js/Pages/Dashboard.vue` and `Reports.vue`).
- **No infrastructure changes** — no DNS, no TLS, no new env vars beyond `BILLING_DRIVER`.

## Monitoring and Observability

- **Audit log table growth**: monitor row count of `audit_logs`. Expected growth: ~10–50 rows/day for a single-user console. If it exceeds 10k rows/month, consider an archival job (out of MVP scope).
- **Impersonation activity**: monitor `audit_logs` for `action = 'user.impersonate.start'`. Any unexpected start (e.g., from an IP not in the founder's known set) is a security tripwire.
- **Magic-link token table**: monitor `impersonation_tokens` for stale `used_at IS NULL AND expires_at < NOW()` rows. A daily artisan command (out of MVP scope) could prune them.
- **Security log channel**: the existing `Gate::after` denial logger in `AppServiceProvider` writes to `Log::channel('security')`. A `403 on /admin/*` for a non-super-admin will produce a log entry. Monitor for a spike in such entries (could indicate probing).
- **Dashboard render time**: target < 3s p95 (per PRD). The 60-second cache keeps load low; a slow query alert on `GET /api/admin/metrics` (e.g., > 1s in production) signals that a new index or query rewrite is needed.
- **Subscription state drift**: a future scheduled command could compare `subscriptions.plan_id` against `organizations.plan` (string) and alert on mismatch. Out of MVP scope.
- **No external APM in MVP** — Laravel's default log channels are sufficient.

## Technical Considerations

### Key Decisions

The architectural decisions live in ADRs 001–004. The summary, with rationale and trade-offs:

- **Decision:** First-class Inertia/Vue admin on `/admin/*`, no new UI stack.
  - **Rationale:** The existing Inertia/Vue 3 + shadcn/ui + ApexCharts stack supports every feature. Adding Nova/Filament/Backpack doubles maintenance and breaks visual consistency.
  - **Trade-offs:** A small amount of layout duplication (AdminLayout vs AppLayout).
  - **Alternatives rejected:** Nova (commercial, version-locked), Filament (admin-first, clashes with tenant-first UX), Backpack (same), subdomain `admin.*` (DNS/TLS overhead for a 1–2 person tool).
- **Decision:** `is_super_admin` boolean on `users`, not a `Role` / `Permission` model.
  - **Rationale:** The codebase has no Spatie. A boolean is the minimum that satisfies "must be promoted explicitly" without introducing a permissions system for a 1–2 person tool.
  - **Trade-offs:** Phase 2 may want a `platform_role` enum (`super_admin`, `support`, `finance`); a refactor would replace the boolean with a string. The change is contained to `User` and the `Gate`.
  - **Alternatives rejected:** Spatie (overkill, not installed), a `platform_admins` pivot table (heavier than a boolean).
- **Decision:** No-tenant mode (clear tenant in `EnsureSuperAdmin`), no `withoutGlobalScopes()` calls in admin code.
  - **Rationale:** The `BelongsToOrganization` global scope's `if ($tenantId)` guard does the right thing automatically. Explicit `withoutGlobalScope` is verbose and easy to forget.
  - **Trade-offs:** A future admin code path that needs to set a tenant temporarily must be reviewed (impersonation is the one structured exception).
  - **Alternatives rejected:** Explicit `withoutGlobalScope` on every query (verbose, easy to forget), an `AdminQuery` base class (YAGNI for a 1–2 person tool), a synthetic wildcard tenant (wrong abstraction).
- **Decision:** Two-layer impersonation (signed URL + DB-backed single-use token).
  - **Rationale:** Transport-layer tamper + expiry (signed URL) and application-layer single-use (DB row) are independent and both required.
  - **Trade-offs:** A new table and lifecycle; the plaintext token is only in the URL and email.
  - **Alternatives rejected:** Sanctum tokens (mixes auth and impersonation), custom signed payload only (no single-use), signed URL only with deterministic token (no single-use).
- **Decision:** `BillingProvider` interface with `ManualBillingProvider` shipping in MVP; Asaas/Stripe are stubs.
  - **Rationale:** Phase 2 is an adapter, not a UI rewrite. The interface cost is small (10 method signatures) and pays for itself when Asaas is integrated.
  - **Trade-offs:** Stubs ship that throw on use; a new provider and config file exist before they are needed.
  - **Alternatives rejected:** No interface (refactor at the worst time), Cashier (locks to one provider, defers Asaas indefinitely), per-method dispatch (bloats controllers).
- **Decision:** Keep `organizations.plan` and `organizations.status` denormalized, write-through from `Subscription`.
  - **Rationale:** No migration needed for existing columns. `CreateNewUser` and seeders keep working. Source of truth is `subscriptions`; the org columns are a write-through cache.
  - **Trade-offs:** Two columns must be kept in sync. Mitigated by always going through `BillingProvider` (the only writer) and by integration tests.
  - **Alternatives rejected:** Drop the columns (larger blast radius — touches seeders, registration, every factory), keep them read-only (inconsistent state).
- **Decision:** Split `routes/admin.php` (Inertia) + `routes/api-admin.php` (JSON).
  - **Rationale:** Mirrors the existing `web.php` + `api.php` split. Keeps Inertia web concerns separate from JSON concerns.
  - **Trade-offs:** One more route file. Worth it for clarity.
  - **Alternatives rejected:** Single `routes/admin.php` (mixes web and api), add to `routes/api.php` (no new file, but mixes with tenant routes).
- **Decision:** Belt-and-suspenders authorization: route middleware + `Gate::authorize('access-admin')` in every controller.
  - **Rationale:** A bug that forgets the middleware should not silently expose data. The existing `Gate::after` denial logger in `AppServiceProvider` trips on every 403.
  - **Trade-offs:** Slight boilerplate in every controller (one extra line).
  - **Alternatives rejected:** Middleware only (single line of defense), per-resource Policies (more ceremony, no extra safety).

### Known Risks

- **`HandleInertiaRequests` shared props bloat**: every Inertia page now carries `auth.user.is_super_admin` and (when impersonating) `impersonation`. The `impersonation` payload includes actor and target names. Inertia serializes this once per request; the cost is negligible (< 1ms). No mitigation needed.
- **CSV export memory**: an unfiltered audit-log export of 1M rows would exhaust memory. Mitigated by Laravel's `StreamedResponse` (chunked write to output). The export endpoint will use a cursor (`->lazy()` or `->cursor()`).
- **Cache stampede on `/api/admin/metrics`**: a cache miss under load could trigger N parallel expensive aggregations. Mitigated by Laravel's `Cache::lock()` around the recompute. Implementation detail: `Cache::lock('admin.metrics.30d', 5)->block(5, function () { return ...; })` (out of MVP if cache is single-instance; the lock is a one-line addition if needed).
- **Impersonation session persistence**: a super-admin who closes the browser without exiting is still impersonating on the next page load. Mitigated by the persistent banner and the explicit-only exit. A future enhancement: re-authentication every N minutes.
- **`is_super_admin` accidentally set during registration**: mitigated by the `MakeSuperAdmin` CLI being the only writer. `CreateNewUser` is refactored to call `BillingProvider::startTrial` and never touches `is_super_admin`. `UserFactory` defaults to `false`; the `superAdmin()` state is opt-in. Tests for the registration flow assert `is_super_admin` is `false` on every created user.
- **`Organization.plan` / `.status` drift**: a bug in `ManualBillingProvider` that updates the subscription but not the org row would leave them out of sync. Mitigated by integration tests that exercise every provider method and assert the org row matches. The source of truth is the subscription; the org row is a write-through cache.
- **Reserved subdomain `admin`**: the existing `config/multitenancy.php` already reserves `admin`. This is a forward-compatibility safety net; no change is required in MVP.
- **Test isolation between admin and tenant tests**: the `TestCase::setUp()` pre-sets a tenant. Admin tests call `TenantManager::clearCurrentTenant()`. If a future test forgets this call, it will silently see tenant-scoped data instead of cross-tenant. Mitigated by an `AdminTestCase` base class in `tests/Feature/Admin/AdminTestCase.php` that calls `clearCurrentTenant()` and creates a super-admin user in its own `setUp()`. All admin tests extend `AdminTestCase`, not the base `TestCase`.
- **Vue type safety on shared props**: `resources/js/Layouts/AppLayout.vue:13-25` has a hand-rolled type for `usePage<{...}>`. The new `is_super_admin` and `impersonation` props must be added to that type (and to a shared `resources/js/types/inertia.d.ts` if one exists). Forgetting causes a TS error in dev but a runtime no-op in prod. Mitigated by `npm run check:imports` (per `AGENTS.md`).

## Architecture Decision Records

- [ADR-001: Pluggable Platform Console for Super-Admin](adrs/adr-001.md) — Build `/admin/*` as a first-class Inertia/Vue console with a `BillingProvider` interface, manual-only billing in MVP, Asaas/Stripe stubbed for Phase 2.
- [ADR-002: No-Tenant Mode for Cross-Tenant Admin Queries](adrs/adr-002.md) — Admin routes run in no-tenant mode (set by `EnsureSuperAdmin`); the `BelongsToOrganization` global scope's `if ($tenantId)` guard makes cross-tenant queries automatic. No `withoutGlobalScopes()` calls in admin code; impersonation is the only structured exception.
- [ADR-003: Signed URL + DB-Backed Single-Use Token for Impersonation Magic Link](adrs/adr-003.md) — `URL::temporarySignedRoute` (15-min expiry, tamper detection) plus an `impersonation_tokens` table with SHA-256-hashed secrets and `used_at` enforcement. Two independent layers.
- [ADR-004: Pluggable Billing via BillingProvider Interface, ManualBillingProvider as MVP Default](adrs/adr-004.md) — Interface in `app/Services/Billing/`, `ManualBillingProvider` ships, Asaas/Stripe are stubs, bound via `BillingServiceProvider` + `config/billing.php` + `BILLING_DRIVER` env var. `organizations.plan` and `.status` are kept as denormalized write-through.
