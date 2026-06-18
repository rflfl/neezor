---
provider: manual
pr:
round: 13
round_created_at: 2026-06-18T01:11:28Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 88
severity: high
author: claude-code
provider_ref:
---

# Issue 001: store and update still use tenant-unscoped `exists:` rules (follow-up to reviews-007 issue 001)

## Review Comment

Reviews-007 issue 001 (file: `app/Http/Requests/StoreAppointmentSeriesRequest.php:20`, resolved) flagged the cross-tenant `exists:` gap. The fix was scoped to `StoreAppointmentSeriesRequest::rules()` and explicitly documented the remaining gaps in the resolution's `## Triage → Out of scope` section:

> Out of scope (open risk — should be filed in a follow-up batch):
> - `AppointmentController::store` inline `exists:customers,id` / `exists:professionals,id` / `exists:services,id` (lines 65–71).
> - `AppointmentController::update` inline `exists:...` rules (lines 112–119).
> - `StoreServicePackagePurchaseRequest:19` `exists:customers,id`.
> - `UsePackageSessionRequest:17-19` `exists:service_package_purchases,id`, `exists:appointments,id`, `exists:daily_service_entries,id`.
> - During test development I confirmed these gaps are real: a foreign-org `service_id` in the single path returns 404 (from `Service::findOrFail` hitting the global scope), a foreign-org `professional_id` returns 201, and a foreign-org `customer_id` returns 500 (`PackageService::getActivePurchaseForCustomer(null)`). All three are pre-existing and reproduce against the current `develop` branch.

This issue is the follow-up batch. I verified the three `store`/`update` paths still reproduce today (commit `b2e4d87b`, the most recent reviews-012 fix, did not touch the validation rules):

- `AppointmentController::store` (lines 88-94):
  ```php
  $validated = $request->validate([
      'customer_id' => 'required|exists:customers,id',
      'professional_id' => 'required|exists:professionals,id',
      'service_id' => 'required|exists:services,id',
      'appointment_date' => 'required|date',
      'starts_at' => 'required|date_format:H:i',
  ]);
  ```
- `AppointmentController::update` (lines 135-142):
  ```php
  $validated = $request->validate([
      'customer_id' => 'sometimes|exists:customers,id',
      'professional_id' => 'sometimes|exists:professionals,id',
      'service_id' => 'sometimes|exists:services,id',
      ...
  ]);
  ```

Three concrete failure modes I confirmed with scratch tests in the in-memory SQLite DB (then removed):

1. **`store` with cross-tenant `customer_id`** — validation passes (the `exists:` rule compiles to raw SQL that bypasses `BelongsToOrganization`), then `store` reaches `PackageService::getActivePurchaseForCustomer($appointment->customer)` at line 102 with `$appointment->customer === null` (the `customer` relation is tenant-scoped, so the lazy load returns null for a foreign-org ID), and the `Customer` type-hint on `getActivePurchaseForCustomer` throws a `TypeError`. The user gets a `500` instead of a clean `422`. The `customer_id` is *not* persisted (the `TypeError` happens before `event()` and `response()->json()`), so the DB is consistent, but the API contract is violated.

2. **`update` with cross-tenant `customer_id`** — validation passes, then `fill($validated)->save()` writes the foreign-org `customer_id` to the row. The appointment is now persisted with a `customer_id` that points to a different tenant's `Customer` row. When the agenda is listed and the `customer` relation is eager-loaded (`AppointmentController::index:25`), the response includes the foreign-org customer's `id` and `name`. **This is a PII leak** — receptionist A in tenant X can read the name of any customer in tenant Y by enumerating `customer_id` values (they are sequential integers) and PATCHing their own appointment to that ID, then reloading the agenda. The same `customer_id` is also returned by `GET /api/appointments/{id}` (the `show` path), and the same `load(['customer', ...])` on the `update` response (line 157) returns the foreign-org `name` directly. Severity: **high** — cross-tenant PII exposure with no auth boundary.

3. **`update` with cross-tenant `professional_id`** — same shape as #2 but the impact is professional identity rather than PII: the appointment now points to a professional in a foreign tenant, and the agenda card shows the foreign professional's name on the receptionist's screen. The receptionist can also trigger double-booking (a foreign professional who happens to have a real slot at the new `starts_at`/`appointment_date` will not be flagged by the `loadHasConflict` macro because the macro only matches the current tenant's `professional_id`s — but the foreign-org customer's view of *their* professional will be inconsistent). Severity: **high** — same shape as #2, same blast radius for cross-tenant data exposure, no auth boundary.

4. **`update` with cross-tenant `service_id`** — validation passes (the `exists:services,id` rule sees the row in another tenant), then `Service::findOrFail($validated['service_id'])` at line 149 throws `ModelNotFoundException` (the `BelongsToOrganization` global scope on `Service` filters it out). But by that point `fill($validated)->save()` at line 146 has *already persisted the cross-tenant `service_id`* to the appointment row. The user gets a `404` for a "missing" service that does exist (just in another tenant), and the DB now holds a `service_id` FK pointing into a different tenant's `Service` row. Same cross-tenant FK leak as #2 and #3, just triggered by a different exception path. Severity: **high** — partial write of a cross-tenant FK before the scope-filtered lookup fails.

The reviews-007 resolution correctly identified the pattern and the fix; it explicitly carved out the `store`/`update` paths as "out of scope" and told the next reviewer to file a follow-up batch. This is that batch.

The fix is mechanical and mirrors the reviews-007 pattern. Apply the canonical `exists:<table>,id,organization_id,` + `TenantManager::getTenantId()` shape (already in use at `StoreMonthlyExpenseRequest:22` and the now-fixed `StoreAppointmentSeriesRequest:22-28`):

```php
// AppointmentController::store
$tenantId = TenantManager::getTenantId();
$validated = $request->validate([
    'customer_id'      => ['required', 'integer', 'exists:customers,id,organization_id,'.$tenantId],
    'professional_id'  => ['required', 'integer', 'exists:professionals,id,organization_id,'.$tenantId],
    'service_id'       => ['required', 'integer', 'exists:services,id,organization_id,'.$tenantId],
    'appointment_date' => 'required|date',
    'starts_at'        => 'required|date_format:H:i',
]);

// AppointmentController::update
$tenantId = TenantManager::getTenantId();
$validated = $request->validate([
    'customer_id'      => ['sometimes', 'integer', 'exists:customers,id,organization_id,'.$tenantId],
    'professional_id'  => ['sometimes', 'integer', 'exists:professionals,id,organization_id,'.$tenantId],
    'service_id'       => ['sometimes', 'integer', 'exists:services,id,organization_id,'.$tenantId],
    'appointment_date' => 'sometimes|date',
    'starts_at'        => 'sometimes|date_format:H:i',
    'status'           => 'sometimes|string|in:scheduled,confirmed,in_progress,completed,cancelled,no_show',
]);
```

The fix also reorders the `update` flow so the cross-tenant `Service::findOrFail` (line 149) is no longer reachable after a cross-tenant `service_id` has already been persisted: the tenant-scoped `exists:` rule will 422 before `fill($validated)->save()` runs, so the partial-write window in failure mode #4 is closed by the validation layer. The `Service::findOrFail` then becomes belt-and-suspenders for the in-memory model (it can no longer be reached with a foreign-org ID because the validation rules reject it first).

Add the regression tests in `tests/Feature/Api/AppointmentApiTest.php`. The four tests below cover the three failure modes above plus the no-leak assertion; they would have caught the original reviews-007 bug if they had been filed then and they pin the corrected behavior for the next refactor:

```php
public function test_store_rejects_customer_id_from_another_organization(): void
{
    $otherOrganization = Organization::factory()->create();
    TenantManager::setCurrentTenant($otherOrganization);
    $otherCustomer = Customer::factory()->create();
    TenantManager::setCurrentTenant($this->organization);

    $response = $this->actingAs($this->user)
        ->postJson('/api/appointments', [
            'customer_id'      => $otherCustomer->id,
            'professional_id'  => $this->professional->id,
            'service_id'       => $this->service->id,
            'appointment_date' => today()->format('Y-m-d'),
            'starts_at'        => '10:00',
        ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['customer_id']);
    $this->assertDatabaseCount('appointments', 0,
        'No appointment should be persisted when customer_id belongs to another organization.');
}

public function test_update_rejects_customer_id_from_another_organization(): void
{
    $otherOrganization = Organization::factory()->create();
    TenantManager::setCurrentTenant($otherOrganization);
    $otherCustomer = Customer::factory()->create();
    TenantManager::setCurrentTenant($this->organization);

    $appointment = Appointment::factory()->create([
        'customer_id'     => $this->customer->id,
        'professional_id' => $this->professional->id,
        'service_id'      => $this->service->id,
    ]);

    $this->actingAs($this->user)
        ->putJson("/api/appointments/{$appointment->id}", [
            'customer_id' => $otherCustomer->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['customer_id']);

    $this->assertSame($this->customer->id, $appointment->fresh()->customer_id,
        'Cross-tenant customer_id must not be persisted by an update.');
}

public function test_update_rejects_professional_id_from_another_organization(): void
{
    $otherOrganization = Organization::factory()->create();
    TenantManager::setCurrentTenant($otherOrganization);
    $otherProfessional = Professional::factory()->create();
    TenantManager::setCurrentTenant($this->organization);

    $appointment = Appointment::factory()->create([
        'customer_id'     => $this->customer->id,
        'professional_id' => $this->professional->id,
        'service_id'      => $this->service->id,
    ]);

    $this->actingAs($this->user)
        ->putJson("/api/appointments/{$appointment->id}", [
            'professional_id' => $otherProfessional->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['professional_id']);

    $this->assertSame($this->professional->id, $appointment->fresh()->professional_id,
        'Cross-tenant professional_id must not be persisted by an update.');
}

public function test_update_rejects_service_id_from_another_organization(): void
{
    $otherOrganization = Organization::factory()->create();
    TenantManager::setCurrentTenant($otherOrganization);
    $otherService = Service::factory()->create();
    TenantManager::setCurrentTenant($this->organization);

    $appointment = Appointment::factory()->create([
        'customer_id'     => $this->customer->id,
        'professional_id' => $this->professional->id,
        'service_id'      => $this->service->id,
    ]);

    $this->actingAs($this->user)
        ->putJson("/api/appointments/{$appointment->id}", [
            'service_id' => $otherService->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['service_id']);

    $this->assertSame($this->service->id, $appointment->fresh()->service_id,
        'Cross-tenant service_id must not be persisted by an update.');
}
```

## Suggested fix

Apply the tenant-scoped `exists:` pattern in `AppointmentController::store` (lines 88-94) and `AppointmentController::update` (lines 135-142), matching the form already used in `StoreAppointmentSeriesRequest` (the reviews-007 fix) and `StoreMonthlyExpenseRequest:22`. Then add the four regression tests above. The `StoreServicePackagePurchaseRequest:19` and `UsePackageSessionRequest:17-19` gaps are also flagged in the reviews-007 resolution and should be filed in the same batch — the same fix shape applies.

## Verification

- `php artisan test --filter=AppointmentApiTest` continues to pass. The four new tests pin the corrected behavior. The pre-existing `test_recalculates_commission_when_service_changes`, `test_update_recalculates_ends_at_when_service_duration_changes`, `test_update_shifts_ends_at_when_starts_at_changes`, and the three `test_update_preserves_status_*` tests are unaffected — they all use in-tenant IDs and assert on `ends_at`/`status`, not on the tenant-scoping of the `exists:` rules.
- `php artisan test --filter=AppointmentSeriesTest` continues to pass (the reviews-007 fix already covered the `storeSeries` path).
- `vendor/bin/pint --test` on the changed file passes.
- Manual: in two browser windows logged into different tenants, PATCH an appointment in tenant A with a `customer_id` from tenant B. Today the response is `200` and the appointment's `customer.name` in the next reload shows tenant B's customer. After the fix the response is `422` and the appointment is unchanged.

## Triage

- Decision: `valid`
- Root cause: `AppointmentController::store` (lines 88–94) and `AppointmentController::update` (lines 135–142) validate `customer_id`, `professional_id`, and `service_id` with the un-scoped `exists:<table>,id` rule. The rule compiles to raw SQL that bypasses `BelongsToOrganization`, so an ID belonging to a foreign organization passes the validator. Downstream the request hits code paths that trust the validated ID as a same-tenant FK: in `store` a foreign `customer_id` reaches `PackageService::getActivePurchaseForCustomer(null)` and crashes with a `TypeError` (HTTP 500); in `update` the foreign FK is persisted by `$appointment->fill($validated)->save()` and then surfaced to the receptionist via the eager-loaded `customer` / `professional` / `service` relations, leaking PII (customer name) and identity (professional name) across tenants.
- Fix approach: replace the un-scoped `exists:` rules with the tenant-scoped form already used in `StoreAppointmentSeriesRequest::rules()` and `StoreMonthlyExpenseRequest::rules()` — `exists:<table>,id,organization_id,'.TenantManager::getTenantId()`. Add `integer` to be consistent with the canonical pattern. The cross-tenant `Service::findOrFail` in `update` (line 149) becomes a defensive second line of defense — it can no longer be reached with a foreign-org ID because the validation rules now reject it first. Add the four regression tests proposed in the issue (cross-tenant `customer_id` on `store`, cross-tenant `customer_id` / `professional_id` / `service_id` on `update`) to pin the corrected behavior.
- Out of scope (deferred to a follow-up batch, mirroring the reviews-007 carve-out): `StoreServicePackagePurchaseRequest:19` and `UsePackageSessionRequest:17-19` carry the same `exists:`-without-`organization_id` shape and should be filed as their own review. They are not in this batch's `<batch_scope>`.

## Verification

- **Red-green cycle confirmed.** With the controller fix temporarily stashed, the four new tests fail with the exact failure modes the issue documents: 200 from `update` for cross-tenant `customer_id` / `professional_id`, 404 from `update` for cross-tenant `service_id` (because `Service::findOrFail` hits the global scope after the `fill()->save()` partial write), and 500 from `store` for cross-tenant `customer_id`. With the fix restored all four return 422 and assert no row is written. This is the same red-green pattern that pinned the reviews-007 fix.
- **Targeted suite.** `php artisan test --filter='AppointmentApiTest|AppointmentSeriesTest'` → 58 passed, 0 failed (317 assertions). The reviews-007 carve-out (the `storeSeries` path) is unaffected by the change because the relevant `StoreAppointmentSeriesRequest` rules were already tenant-scoped.
- **Full suite.** `php artisan test` → 820 passed, 7 skipped, 14 failed. All 14 failures are pre-existing in `CashRegisterStatusTest`, `CashRegisterApiTest`, `DailyServiceEntryPackageSuggestionTest`, `DashboardApiTest`, and `ReportsTest` — they concern `CashRegisterStatus` business-day logic and are unrelated to `AppointmentController` validation. Verified by stashing the controller + test diff and re-running the same filters against pristine HEAD: same 14 failures with the diff stashed. The failures predate this batch and are tracked separately.
- **Lint.** `vendor/bin/pint --test app/Http/Controllers/Api/AppointmentController.php tests/Feature/Api/AppointmentApiTest.php` → passed.

## Files changed

- `app/Http/Controllers/Api/AppointmentController.php` — `store` validation rules (was lines 88–94) and `update` validation rules (was lines 135–142) now use the tenant-scoped `exists:<table>,id,organization_id,'.TenantManager::getTenantId()` shape with the `integer` rule, matching `StoreAppointmentSeriesRequest::rules()` and `StoreMonthlyExpenseRequest::rules()`.
- `tests/Feature/Api/AppointmentApiTest.php` — added `Organization` and `TenantManager` imports plus four regression tests: `test_store_rejects_customer_id_from_another_organization`, `test_update_rejects_customer_id_from_another_organization`, `test_update_rejects_professional_id_from_another_organization`, `test_update_rejects_service_id_from_another_organization`. The third-argument `assertDatabaseCount(..., 0, 'message')` from the issue's proposed snippet was dropped because Laravel's signature reserves that slot for the connection name — the descriptive failure message is preserved as the final `assertSame(..., '... message ...')` argument on the follow-up assertion.
