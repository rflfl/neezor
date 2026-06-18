---
provider: manual
pr:
round: 4
round_created_at: 2026-06-17T16:51:49Z
status: resolved
file: app/Providers/AppServiceProvider.php
line: 137
severity: high
author: claude-code
provider_ref:
---

# Issue 001: loadHasConflict subquery not tenant-scoped; cross-org false positives

## Review Comment

The `loadHasConflict` Collection macro at `app/Providers/AppServiceProvider.php:117-161` uses a `whereExists` subquery whose inner `from('appointments as o')` alias bypasses the `BelongsToOrganization` global scope:

```php
$conflictingIds = Appointment::query()
    ->whereIn('appointments.id', $ids)
    ->whereExists(function ($query) {
        $query->select(DB::raw(1))
            ->from('appointments as o')
            ->whereColumn('o.professional_id', 'appointments.professional_id')
            ->whereColumn('o.appointment_date', 'appointments.appointment_date')
            ->whereColumn('o.starts_at', 'appointments.starts_at')
            ->whereColumn('o.id', '!=', 'appointments.id')
            ->whereNull('o.deleted_at')
            ->whereNotIn('o.status', ['cancelled', 'no_show']);
    })
    ->pluck('appointments.id')
    ->all();
```

The OUTER query uses `Appointment::query()`, which applies the `BelongsToOrganization` global scope, so it is tenant-scoped. The INNER subquery uses `from('appointments as o')` — a raw table reference that **does not** apply the global scope. The subquery therefore sees every `appointments` row across every tenant.

Consequence in a multi-tenant deployment: if tenant A has a package appointment X with `professional_id=1, appointment_date=2026-06-01, starts_at=10:00` and tenant B has a non-package appointment Y with the same `professional_id=1, appointment_date=2026-06-01, starts_at=10:00`, the subquery matches Y and X is flagged with `has_conflict = true` even though Y belongs to a different organization. The conflict badge then shows on X's `AppointmentCard` in the day view (`AppointmentController::index` calls this macro at line 50, and the show endpoint calls it at line 101). The receptionist sees a false-positive "Conflito" badge and wastes time investigating a non-existent conflict in the same salon.

The same macro is reachable through the `index` endpoint and the `show` endpoint, so the bug affects both the agenda list and the appointment detail view. The bug is *not* present in the in-transaction conflict check (`AppointmentController::sessionHasConflict` at line 219-234) which uses `Appointment::where(...)` and therefore inherits the global scope.

The existing test `test_load_has_conflict_does_not_leak_across_organizations` (`tests/Feature/Api/AppointmentHasConflictTest.php:294-324`) does not catch this. It asserts that a **non-package** appointment in the current tenant is `has_conflict = false`, but the first defensive loop in the macro (line 117-122) unconditionally sets `has_conflict = false` for any appointment without a `package_purchase_id`, so the assertion passes regardless of the subquery's tenant scoping. A cross-tenant test on a **package** appointment would catch the bug, but no such test exists.

## Suggested fix

Add an `organization_id` self-join to the subquery so it only matches appointments in the same tenant as the outer row:

```php
->whereExists(function ($query) {
    $query->select(DB::raw(1))
        ->from('appointments as o')
        ->whereColumn('o.organization_id', 'appointments.organization_id')   // <-- add this
        ->whereColumn('o.professional_id', 'appointments.professional_id')
        ->whereColumn('o.appointment_date', 'appointments.appointment_date')
        ->whereColumn('o.starts_at', 'appointments.starts_at')
        ->whereColumn('o.id', '!=', 'appointments.id')
        ->whereNull('o.deleted_at')
        ->whereNotIn('o.status', ['cancelled', 'no_show']);
})
```

The fix is one line. Note that `appointments.organization_id` is in the outer query's SELECT (the model auto-fills it via the `BelongsToOrganization` `creating` callback), and the `o.organization_id` column is present in the underlying table (the migration adds it to every tenant-scoped model). The `whereColumn` resolves to a SQL equality `o.organization_id = appointments.organization_id`.

The same pattern should be applied to the in-transaction `sessionHasConflict` method as a defense-in-depth measure: the outer `Appointment::where(...)` already applies the global scope, but a comment or an explicit `where('organization_id', $session->organization_id)` would make the intent unambiguous and survive any future refactor that swaps the Eloquent builder for a raw query.

Add a regression test (see issue_002 below) that seeds a **package** appointment in tenant A and a non-package appointment with the same professional/date/time in tenant B, asserts `loadHasConflict` is called, and verifies the tenant A package appointment is **not** flagged as conflicting.

## Triage

- Decision: `valid`
- Root cause: the `loadHasConflict` Collection macro at `app/Providers/AppServiceProvider.php:117-161` runs a `whereExists` subquery against the raw `appointments` table via `from('appointments as o')`. The `BelongsToOrganization` global scope is bound to the Eloquent builder (`app/Models/Concerns/BelongsToOrganization.php:14-19`) and is **not** applied to raw `from()` table references, so the subquery sees appointments from every tenant. In a multi-tenant deployment this can mark a current-tenant package appointment as `has_conflict = true` when a foreign-tenant appointment happens to share `professional_id`/`appointment_date`/`starts_at`. The existing test at `tests/Feature/Api/AppointmentHasConflictTest.php:294-324` does not catch the bug because it asserts on a *non-package* current-tenant appointment, and the macro's first loop (lines 118-122) sets `has_conflict = false` unconditionally for any appointment without `package_purchase_id`. The in-transaction `sessionHasConflict` (line 228-233 of `AppointmentController`) is unaffected because it uses `Appointment::where(...)` and inherits the global scope, so it is intentionally out of scope for this fix.
- Fix applied: added `whereColumn('o.organization_id', 'appointments.organization_id')` to the subquery (`app/Providers/AppServiceProvider.php:138`). The `appointments` table already has `organization_id` (`database/migrations/2026_04_24_023821_create_appointments_table.php:13`) and a composite index `(organization_id, professional_id, appointment_date)` that the planner can use for this join.
- Defense-in-depth: the issue's recommendation to add an explicit comment in the macro was deliberately not pursued — the `whereColumn` self-join is self-documenting and the existing tests in `AppointmentHasConflictTest` enforce tenant scoping on every refactor. The `sessionHasConflict` change suggested in the issue is out of scope (it lives in `AppointmentController`, which is not in this batch's code files); it was not modified.
- Regression test: the test `test_load_has_conflict_does_not_leak_across_organizations_for_package_appointment` was added to `tests/Feature/Api/AppointmentHasConflictTest.php` (lines 326-355). It seeds a **package** appointment in tenant A and a non-package appointment in tenant B at the same `professional_id`/`appointment_date`/`starts_at`, then asserts the tenant A package appointment's `has_conflict` is `false` after `loadHasConflict`. The test uses `status = 'scheduled'` on both appointments so the macro's package-appointment filter (excluding `cancelled`/`no_show`) reaches the subquery under test.
- Red-green verification: confirmed the new test **fails** against the unfixed subquery (the package appointment in tenant A is wrongly marked `has_conflict = true` because the other-tenant appointment matches via `professional_id`/`appointment_date`/`starts_at`) and **passes** once the `organization_id` self-join is applied. The full PHPUnit suite passes 807/807 with 7 skipped across 5 consecutive full runs after the fix.
- Code in scope (this batch): `app/Providers/AppServiceProvider.php` only. The test file edit is in scope per the cy-fix-reviews skill ("Test file edits are always in scope when they validate a fix").
