---
provider: manual
pr:
round: 7
round_created_at: 2026-06-17T19:17:37Z
status: resolved
file: database/seeders/DatabaseSeeder.php
line: 71
severity: low
author: claude-code
provider_ref:
---

# Issue 006: Seeder does not create ServicePackageTemplate or ServicePackagePurchase rows

## Review Comment

`database/seeders/DatabaseSeeder.php` is run by `composer run setup` to produce a usable dev database. After the appointment-scheduling-enhancements feature shipped, the seeder still creates only customers, professionals, service categories, services, appointments, cash registers, and daily service entries (lines 56–192). It does **not** create any `ServicePackageTemplate` or `ServicePackagePurchase` rows.

Consequence: a developer running `composer run setup` opens `/agenda`, picks a customer who has no active packages, and the **"Use a package session"** toggle (F2) never appears. The primary journey documented in the PRD —

> "Receptionist opens `/agenda` and clicks 'New appointment.' Form opens. Receptionist picks the customer. Because the customer has an active 4-session package, the 'Use a package session' toggle appears above the service picker..."

— is not exercisable on a fresh install. The first-time-use tooltip (PRD UX consideration) and the auto-schedule preview (F3) are likewise unreachable. The dev environment under-represents the production behavior, which makes the feature look broken on first load and erodes confidence in the new flow.

The seeder's pattern for the other domain entities is straightforward (factory + count + info log). The same pattern applies to packages. The two-step chain (template → purchase) is what the project's `StoreServicePackagePurchaseRequest` requires (template must exist before a purchase references it).

The fix is to seed at minimum one `ServicePackageTemplate` per service (or per category) and one `ServicePackagePurchase` for a handful of the 15 seeded customers. The seeded purchase should be active (`sessions_remaining > 0`) so the toggle's `?active=true` filter surfaces it.

## Suggested fix

Add two new blocks to `DatabaseSeeder::run()`, after the services block (around line 95) and before the appointments block (line 97):

```php
// Criar templates de pacote
$packageTemplates = collect();
foreach ($services->take(6) as $service) {
    $packageTemplates->push(ServicePackageTemplate::factory()->create([
        'name' => "Pacote {$service->name}",
        'service_id' => $service->id,
        'sessions_quantity' => 4,
        'price' => $service->price * 3.5, // 12.5% de desconto sobre 4 sessoes
        'validity_days' => 90,
    ]));
}
$this->command->info("{$packageTemplates->count()} templates de pacote criados");

// Criar compras de pacote ativas para alguns clientes
$packagePurchases = collect();
foreach ($customers->take(5) as $customer) {
    $template = $packageTemplates->random();
    $packagePurchases->push(ServicePackagePurchase::factory()->create([
        'customer_id' => $customer->id,
        'template_id' => $template->id,
        'sessions_total' => $template->sessions_quantity,
        'sessions_remaining' => $template->sessions_quantity,
        'purchase_date' => $today->copy()->subDays(rand(0, 30)),
        'expires_at' => $today->copy()->addDays($template->validity_days),
        'price_paid' => $template->price,
    ]));
}
$this->command->info("{$packagePurchases->count()} compras de pacote criadas");
```

This produces 6 templates and 5 active purchases, so 5 of the 15 customers trigger the F2 toggle. The remaining 10 customers continue to exercise the F1 single-service picker path, so both primary journeys from the PRD are covered on a fresh install.

The `ServicePackageTemplateFactory` and `ServicePackagePurchaseFactory` already exist (per the project's `database/factories/` tree, which the existing test suite exercises). The exact field names must be verified against the actual factory definitions before committing; the snippet above is illustrative.

Add a regression test in `tests/Feature/DatabaseSeederTest.php` asserting that at least one `ServicePackageTemplate` and one active `ServicePackagePurchase` are created.

## Triage

- Decision: `valid`
- Notes: The seeder is missing package data, so the F2 "Use a package session" toggle is unreachable on a fresh `composer run setup`, breaking the primary PRD journey. The suggested fix is valid in intent but its reference snippet is largely wrong about the schema and must be rewritten before applying:
  - `service_package_templates` has no `service_id` column — it is service-agnostic by design (schema: `name`, `sessions_quantity`, `price`, `is_active`; migration `2026_05_28_000001_create_service_package_tables.php:11-21`).
  - `service_package_templates` has no `validity_days` and `service_package_purchases` has no `expires_at` or `price_paid` columns — these fields do not exist anywhere in the schema, factories, models, or the form request (`StoreServicePackagePurchaseRequest.php`). The `packageSessionUsed` flag is stored on `appointments` and `daily_service_entries`, not on the purchase.
  - The pivot key is `package_template_id` (not `template_id`); `ServicePackagePurchase::template()` uses that key (`ServicePackagePurchase.php:35-37`).
  - `StoreServicePackagePurchaseRequest::rules()` (line 20) requires `is_active = true` on the template, so seeded templates must default to active.
  - The `BelongsToOrganization` trait will auto-fill `organization_id` on the creating event, so the seeder only needs to rely on the `TenantManager::setCurrentTenant($organization)` call already made earlier in `run()`.
  - Fix approach: add two new blocks in `DatabaseSeeder::run()` after the services block — create ~6 active `ServicePackageTemplate` rows (4 sessions each, with a discount-style price) and then ~5 active `ServicePackagePurchase` rows for the first 5 customers. The 5 customers with active purchases will trigger F2; the remaining 10 exercise F1 as before. Add a regression test in `DatabaseSeederTest` asserting at least one template and one active purchase exist after seeding.
