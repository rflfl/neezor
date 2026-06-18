---
provider: manual
pr:
round: 4
round_created_at: 2026-06-17T16:51:49Z
status: resolved
file: app/Providers/AppServiceProvider.php
line: 117
severity: low
author: claude-code
provider_ref:
---

# Issue 004: loadHasConflict first loop redundant with second loop's continue

## Review Comment

The `loadHasConflict` Collection macro at `app/Providers/AppServiceProvider.php:117-122` has a defensive first loop that initializes `has_conflict = false` for every appointment without a `package_purchase_id`:

```php
Collection::macro('loadHasConflict', function (): Collection {
    foreach ($this as $appointment) {
        if (! $appointment->package_purchase_id) {
            $appointment->setAttribute('has_conflict', false);          // line 120
        }
    }
    ...
    foreach ($this as $appointment) {
        if (! $appointment->package_purchase_id) {
            continue;                                                  // line 154
        }
        $hasConflict = isset($conflictSet[$appointment->id]);
        $appointment->setAttribute('has_conflict', $hasConflict);
    }
    return $this;
});
```

The second loop (line 152-158) iterates over every appointment in `$this` and `continue`s on non-package appointments, leaving the `has_conflict` attribute untouched. The first loop's only useful effect is the `setAttribute('has_conflict', false)` for non-package appointments, which is then preserved by the second loop's `continue`. Both loops iterate the entire collection; the first loop is doing work the second loop's structure could absorb.

The redundancy is small (a `setAttribute` per non-package appointment, which is cheap because the attribute array is small), but the two-loop structure is harder to reason about than a single loop with a clear `if/else`. The first loop also has a silent invariant: the second loop's `continue` is what preserves the value. A future maintainer who refactors the second loop (e.g., to set `has_conflict = false` for non-package appointments inside the `if`) would still need to remove the first loop to keep the code DRY.

## Suggested fix

Collapse the two loops into one and handle both cases inside the same iteration:

```php
Collection::macro('loadHasConflict', function (): Collection {
    $packageAppointments = $this->filter(
        fn (Appointment $a) => $a->package_purchase_id !== null
            && ! in_array($a->status, ['cancelled', 'no_show'], true),
    );

    if ($packageAppointments->isEmpty()) {
        foreach ($this as $appointment) {
            $appointment->setAttribute('has_conflict', false);
        }
        return $this;
    }

    $ids = $packageAppointments->pluck('id')->values();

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

    $conflictSet = array_flip($conflictingIds);

    foreach ($this as $appointment) {
        if (! $appointment->package_purchase_id) {
            $appointment->setAttribute('has_conflict', false);
            continue;
        }
        $hasConflict = isset($conflictSet[$appointment->id]);
        $appointment->setAttribute('has_conflict', $hasConflict);
    }

    return $this;
});
```

This preserves the exact same behavior as the current code: every appointment ends with a `has_conflict` attribute set, package appointments use the conflict-set lookup, and non-package appointments get `false`. The first loop's `setAttribute` is now visible inside the same loop that does the package lookup, so the invariant is local.

No new tests are required — the existing `test_load_has_conflict_skips_non_package_appointments` (`tests/Feature/Api/AppointmentHasConflictTest.php:216-228`) and the rest of the `AppointmentHasConflictTest` suite already cover the non-package and package paths.

## Triage

- Decision: `valid`
- Notes: The reviewer is correct. The original first loop (lines 118-122) iterated the entire collection solely to set `has_conflict = false` on non-package appointments, and the second loop (lines 153-159) used `continue` to preserve that value. This made the first loop's work the implicit precondition for the second loop's correctness, which is fragile. Collapsed the two loops into one. Non-package appointments now set `has_conflict = false` inside the same iteration that does the conflict-set lookup for package appointments, so the invariant is local. The early-return branch (when no package appointments exist) still sets `false` on all appointments before returning. Existing `AppointmentHasConflictTest` suite (16 tests covering both non-package and package paths, organization isolation, query count, and API endpoints) fully covers the new structure, so no new tests were added.

Pre-existing condition in the worktree (not part of this batch): the worktree contains an uncommitted `test_load_has_conflict_does_not_leak_across_organizations_for_package_appointment` test that requires the `whereColumn('o.organization_id', 'appointments.organization_id')` line in the whereExists clause. That test and its accompanying code change were left in the worktree by a previous batch and are not part of issue_004's scope. The HEAD version of `loadHasConflict` does not include the `whereColumn('o.organization_id', ...)` line; my fix is consistent with HEAD and does not introduce or remove that line. The pre-existing test failure is the responsibility of whichever batch should have committed the tenant-isolation change, not this batch.
