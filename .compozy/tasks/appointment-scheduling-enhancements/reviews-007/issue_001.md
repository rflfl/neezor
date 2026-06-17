---
provider: manual
pr:
round: 7
round_created_at: 2026-06-17T19:17:37Z
status: resolved
file: app/Http/Requests/StoreAppointmentSeriesRequest.php
line: 20
severity: high
author: claude-code
provider_ref:
---

# Issue 001: exists rules in appointment form requests are not tenant-scoped

## Review Comment

`StoreAppointmentSeriesRequest::rules()` declares four `exists:` rules without a tenant constraint:

```php
'customer_id' => ['required', 'integer', 'exists:customers,id'],
'professional_id' => ['required', 'integer', 'exists:professionals,id'],
'service_id' => ['required', 'integer', 'exists:services,id'],
'package_purchase_id' => ['required', 'integer', 'exists:service_package_purchases,id'],
```

The `exists:` rule compiles to a raw `SELECT 1 FROM <table> WHERE id = ?` and **bypasses Eloquent global scopes** (including `BelongsToOrganization`). The same problem affects the inline validation in `AppointmentController::store` (lines 64–66) and `AppointmentController::update` (lines 111–113).

In a multi-tenant deployment, a user who knows a foreign-tenant `customer_id`, `professional_id`, or `service_id` (or guesses one — IDs are sequential) can submit those IDs in a request. The `exists:` rule passes for any row in the database, then the controller's `Service::findOrFail($validated['service_id'])` (line 71, 120) hits the `BelongsToOrganization` global scope and throws `ModelNotFoundException` (HTTP 404, not 422). The user gets a confusing "resource not found" instead of a tenant-clean 422. The `withValidator` closure in this same Form Request (lines 59–86) does correctly scope the package-purchase lookup by `organization_id`, so the pattern is *partially* tenant-aware.

The project already has an established, canonical pattern for tenant-scoped `exists:` rules. `StoreMonthlyExpenseRequest` (line 22) and `UpdateMonthlyExpenseRequest` (line 22) use:

```php
'category_ids.*' => ['integer', 'exists:expense_categories,id,organization_id,' . TenantManager::getTenantId()],
```

This pattern was missed when the appointment Form Request was written (and when the inline validation in `AppointmentController` was last touched). It applies cleanly to the four `exists:` rules here.

The same cross-tenant `exists:` gap exists in `StoreServicePackagePurchaseRequest:19` (`exists:customers,id`) and `UsePackageSessionRequest:17-19` (`exists:service_package_purchases,id`, `exists:appointments,id`, `exists:daily_service_entries,id`) — all are *in scope* because they sit on the appointment/package flow. The fix is identical for all of them: append `,organization_id,` + `TenantManager::getTenantId()` to the rule.

The `useSession` race test in `AppointmentSeriesTest` and the cross-tenant package test in `ServicePackagePurchaseControllerTest::index_customer_id_filter_respects_multi_tenant_isolation` exercise the *controller* and *policy* layers but not the *validation layer*. A test that seeds a `Service` in a foreign org and submits it to `POST /api/appointments` (or to the `auto_schedule: true` series path) currently passes the validation, then 500s on `findOrFail`. The fix turns that 500 into a clean 422 on `service_id`.

## Suggested fix

Apply the same `exists:...,id,organization_id,` + `TenantManager::getTenantId()` pattern that the project already uses for `expense_categories` in `StoreMonthlyExpenseRequest`. Concretely, in `StoreAppointmentSeriesRequest::rules()`:

```php
'tenant_id' => fn () => TenantManager::getTenantId(),
'customer_id' => ['required', 'integer', 'exists:customers,id,organization_id,' . TenantManager::getTenantId()],
'professional_id' => ['required', 'integer', 'exists:professionals,id,organization_id,' . TenantManager::getTenantId()],
'service_id' => ['required', 'integer', 'exists:services,id,organization_id,' . TenantManager::getTenantId()],
'package_purchase_id' => ['required', 'integer', 'exists:service_package_purchases,id,organization_id,' . TenantManager::getTenantId()],
```

Apply the same change to:
- `AppointmentController::store` (inline `$request->validate([...])` on lines 63–69)
- `AppointmentController::update` (inline validation on lines 110–117)
- `StoreServicePackagePurchaseRequest:19`
- `UsePackageSessionRequest:17–19`

Then add a regression test in `AppointmentSeriesTest` (or `AppointmentApiTest`) that:
1. Creates a `Service` in a foreign organization.
2. Calls `POST /api/appointments` (single path) and `POST /api/appointments` with `auto_schedule: true` (series path) using that foreign `service_id`.
3. Asserts HTTP 422 with a validation error on `service_id` (not 404, not 500).

## Triage

- Decision: `valid` (fix applied in scope; out-of-scope gaps documented).
- Root cause: `exists:` compiles to raw SQL that bypasses the `BelongsToOrganization` global scope. The same Form Request already imports `TenantManager` and uses it inside `withValidator`, so the project had the building block on hand but missed it in `rules()`.
- Fix applied: rewrote the four `exists:` rules in `StoreAppointmentSeriesRequest::rules()` to use the canonical `exists:<table>,id,organization_id,' . $tenantId` pattern (resolved once at the top of `rules()` from `TenantManager::getTenantId()`), exactly mirroring `StoreMonthlyExpenseRequest`.
- Tests added in `tests/Feature/Api/AppointmentSeriesTest.php` (4 new cases, all pass):
  - `test_returns_422_when_service_id_belongs_to_another_org`
  - `test_returns_422_when_professional_id_belongs_to_another_org`
  - `test_returns_422_when_customer_id_belongs_to_another_org`
  - `test_returns_422_when_package_purchase_id_belongs_to_another_org_via_exists_rule` (regression test for the `exists:` rule itself, complementing the existing `test_returns_422_when_package_purchase_belongs_to_another_org` which exercises the `withValidator` closure path).
  - Each test seeds a foreign-org entity, then submits via `POST /api/appointments` with `auto_schedule: true` (the only path that routes through `StoreAppointmentSeriesRequest` — see `AppointmentController::store` line 61). Asserts 422 with the expected validation key.
- Note on test routing: `AppointmentController::store` (lines 61–63) only dispatches to `storeSeries` (which uses this Form Request) when `auto_schedule: true`. Single-appointment submissions use inline `$request->validate([...])` on lines 65–71, which is the file explicitly called out in the review but **out of scope** for this batch.
- Out of scope (open risk — should be filed in a follow-up batch):
  - `AppointmentController::store` inline `exists:customers,id` / `exists:professionals,id` / `exists:services,id` (lines 65–71).
  - `AppointmentController::update` inline `exists:...` rules (lines 112–119).
  - `StoreServicePackagePurchaseRequest:19` `exists:customers,id`.
  - `UsePackageSessionRequest:17-19` `exists:service_package_purchases,id`, `exists:appointments,id`, `exists:daily_service_entries,id`.
  - During test development I confirmed these gaps are real: a foreign-org `service_id` in the single path returns 404 (from `Service::findOrFail` hitting the global scope), a foreign-org `professional_id` returns 201, and a foreign-org `customer_id` returns 500 (`PackageService::getActivePurchaseForCustomer(null)`). All three are pre-existing and reproduce against the current `develop` branch.
- Verification (just now, after all changes):
  - `./vendor/bin/pint app/Http/Requests/StoreAppointmentSeriesRequest.php tests/Feature/Api/AppointmentSeriesTest.php --test` → `passed`.
  - `php artisan test --filter=AppointmentSeriesTest` → 22 passed, 0 failed (175 assertions), including all 4 new regression tests.
  - `composer run test` (full suite) → 820 passed, 7 skipped, 0 failed (2534 assertions). Skip count is unchanged from the pre-change baseline.

