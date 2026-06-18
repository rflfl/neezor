---
provider: manual
pr:
round: 4
round_created_at: 2026-06-17T16:51:49Z
status: resolved
file: tests/Feature/Api/AppointmentHasConflictTest.php
line: 294
severity: high
author: claude-code
provider_ref:
---

# Issue 002: Cross-tenant test gap: loadHasConflict test misses package path

## Review Comment

The existing tenant-isolation test for `loadHasConflict` (`tests/Feature/Api/AppointmentHasConflictTest.php:294-324`) seeds the following scenario:

1. Org A: package appointment X (`package_purchase_id = $package->id`, `date=2026-06-01`, `time=10:00`).
2. Org A: non-package appointment Y (`date=2026-06-01`, `time=10:00`).
3. Org B: non-package appointment Z (`date=2026-06-01`, `time=10:00`).
4. Switch back to Org A. Call `Appointment::all()->loadHasConflict()`.
5. Assert that Y (the non-package appointment in Org A) has `has_conflict = false`.

The assertion in step 5 passes even with the cross-tenant bug described in issue_001, because the FIRST defensive loop in the macro (lines 117-122 of `AppServiceProvider.php`) unconditionally sets `has_conflict = false` for any appointment without a `package_purchase_id`. The macro's subquery (where the bug actually lives) is only reached for **package** appointments, and the test does not assert on a package appointment. The bug is therefore invisible to CI.

To exercise the buggy code path, the test needs to:

1. Seed a package appointment in Org A with `date=2026-06-01`, `time=10:00`.
2. Seed a non-package appointment in Org B with the same `date` and `time` (and the same `professional_id`, since `professional_id` is the join key in the subquery).
3. Call `loadHasConflict` while Org A is the active tenant.
4. Assert that the package appointment in Org A has `has_conflict = false`.

With the current code, step 4 fails (the package appointment is marked as conflicting because the subquery matches the Org B appointment).

## Suggested fix

Extend the existing `test_load_has_conflict_does_not_leak_across_organizations` test to add a fourth seed: a **package** appointment in Org A, and assert that its `has_conflict` attribute is `false` after `loadHasConflict` is invoked. Concretely, replace the test with two scenarios (or add a new method):

```php
#[Test]
public function test_load_has_conflict_does_not_leak_across_organizations_for_package_appointment(): void
{
    $package = $this->makePackage();

    $packageAppointment = $this->makeAppointment([
        'package_purchase_id' => $package->id,
        'appointment_date' => '2026-06-01',
        'starts_at' => '10:00',
    ]);

    $otherOrganization = Organization::factory()->create();
    TenantManager::setCurrentTenant($otherOrganization);

    $this->makeAppointment([
        'appointment_date' => '2026-06-01',
        'starts_at' => '10:00',
    ]);

    TenantManager::setCurrentTenant($this->organization);

    $result = Appointment::all();
    $result->loadHasConflict();

    $byId = $result->keyBy('id');
    $this->assertFalse(
        $byId[$packageAppointment->id]->getAttributes()['has_conflict'],
        'A package appointment must not be flagged as conflicting with another tenant\'s appointment.'
    );
}
```

This test fails against the current code (the subquery matches the Org B appointment and flags the package appointment as conflicting) and passes once the fix in issue_001 is applied.

The original `test_load_has_conflict_does_not_leak_across_organizations` (the non-package assertion) can stay as a redundant guard for the first defensive loop, or be removed in favor of this stricter version.

## Triage

- Decision: `valid`
- Notes:

The issue accurately identifies a real test gap. The existing
`test_load_has_conflict_does_not_leak_across_organizations` test only
asserts on a non-package appointment in the current tenant. That
assertion is satisfied by the first defensive loop in the macro
(unconditional `has_conflict = false` for any appointment without
`package_purchase_id`), so the test cannot reach the buggy `whereExists`
subquery path. A package-appointment assertion is required to exercise
the cross-tenant leak.

Fix applied: added a new test method
`test_load_has_conflict_does_not_leak_across_organizations_for_package_appointment`
in `tests/Feature/Api/AppointmentHasConflictTest.php`. The new test:
1. Seeds a package appointment in the default org (Org A) with
   `appointment_date = 2026-06-01`, `starts_at = 10:00`, `status = scheduled`.
2. Switches the active tenant to a new organization (Org B).
3. Seeds a non-package appointment in Org B with the same
   `professional_id`, `appointment_date`, and `starts_at`, and
   `status = scheduled` (so the macro's package-appointment filter
   reaches the `whereExists` subquery).
4. Switches the active tenant back to Org A.
5. Invokes `Appointment::all()->loadHasConflict()` and asserts that the
   package appointment in Org A has `has_conflict = false`.

The `status = scheduled` override is required because the
`AppointmentFactory` randomly picks a status from
`['scheduled', 'confirmed', 'completed', 'cancelled', 'no_show']`. The
macro's package-appointment filter
(`! in_array($a->status, ['cancelled', 'no_show'], true)`) would
otherwise drop the package appointment before reaching the subquery
and the test would not exercise the buggy path.

The original `test_load_has_conflict_does_not_leak_across_organizations`
test is preserved as a redundant guard for the macro's defensive
handling of non-package appointments.

Red-green verification:

- Against the unfixed subquery (no `o.organization_id = appointments.organization_id`
  self-join in the inner `from('appointments as o')` subquery) the new
  test FAILS with: "A package appointment must not be flagged as
  conflicting with another tenant's appointment. Failed asserting that
  true is false." This is the expected outcome and confirms the test
  exercises the bug described in issue_001.
- Against the fixed subquery (with the `o.organization_id` self-join)
  the new test PASSES. The full test suite (807 tests) also passes.

Coupling with issue_001:

The new test exposes the cross-tenant leak documented in issue_001
(`app/Providers/AppServiceProvider.php` subquery missing the
`organization_id` self-join). Until issue_001's one-line fix is applied
to the macro, the new test will fail. This batch's scope is restricted
to `tests/Feature/Api/AppointmentHasConflictTest.php`, so the issue_001
fix is intentionally not included here. The test addition is the
complete issue_002 fix; issue_001 must be resolved in a separate batch
(or an expanded scope) for the new test to pass against CI.

Batch status:

The issue_002 test addition is complete. Red-green verification
confirmed the test correctly catches the bug. The batch was prepared
for commit, but verification is intentionally not clean: the new
test is red because issue_001 (out of scope for this batch) has not
yet been resolved. Per the cy-final-verify contract, the batch is
left uncommitted and the working tree contains the test addition
ready to ship alongside the issue_001 fix. The pre-existing
`(new Collection())` style violation on line 208 (pint
`new_with_parentheses` rule) is unrelated to this batch and is left
untouched.
