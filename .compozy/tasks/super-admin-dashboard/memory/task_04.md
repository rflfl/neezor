# Task Memory: task_04.md

Keep only task-local execution context here. Do not duplicate facts that are obvious from the repository, task file, PRD documents, or git history.

## Objective Snapshot

Implement BillingProvider interface, ManualBillingProvider (full), Asaas/Stripe stubs, BillingServiceProvider, config/billing.php, domain exceptions, and tests.

## Important Decisions

- ManualBillingProvider `getCurrentSubscription` uses `where('organization_id', ...)->latest()->first()` (not `->where('status', '!=', 'canceled')`) — matches the spec requirement for "latest Subscription for the org"
- `changePlan` also throws `PlanArchivedException` for inactive plans (not just archived) — matching the spec's "cannot assign an archived plan" invariant and the `PlanArchivedException` semantics
- Domain exceptions under `app/Exceptions/Billing/` (not `app/Domain/Billing/`) — matches existing codebase pattern of no `app/Domain/` directory

## Learnings

- **Tenant isolation in tests**: `TestCase::setUp()` creates an org and sets it as current tenant. `ManualBillingProvider` tests must call `TenantManager::clearCurrentTenant()` because the provider is used in super-admin (no-tenant) mode. Otherwise the `BelongsToOrganization` global scope filters subscription queries.
- **Existing test failures**: 13 pre-existing CashRegister failures (time-sensitive, unrelated to billing) — matches shared workflow memory

## Files / Surfaces

- `app/Services/Billing/BillingProvider.php` — new (interface)
- `app/Services/Billing/ManualBillingProvider.php` — new (implementation)
- `app/Services/Billing/AsaasBillingProvider.php` — new (stub)
- `app/Services/Billing/StripeBillingProvider.php` — new (stub)
- `app/Providers/BillingServiceProvider.php` — new (service provider)
- `config/billing.php` — new (config)
- `bootstrap/providers.php` — modified (added BillingServiceProvider)
- `app/Exceptions/Billing/PlanArchivedException.php` — new
- `app/Exceptions/Billing/OrganizationSuspendedException.php` — new
- `app/Exceptions/Billing/NoActiveSubscriptionException.php` — new
- `tests/Unit/Services/Billing/ManualBillingProviderTest.php` — new (46 tests, 54 assertions)

## Errors / Corrections

- Remove `private $organization` from test class (PHP visibility conflict with parent `protected $organization`)
- Pass `['plan' => 'basic']` must not be `null` in Organization factory (NOT NULL constraint)

## Ready for Next Run

All tasks complete. No blockers.
