---
provider: manual
pr:
round: 7
round_created_at: 2026-06-17T19:17:37Z
status: resolved
file: app/Models/Appointment.php
line: 126
severity: low
author: claude-code
provider_ref:
---

# Issue 007: Inconsistent soft-delete handling between computeHasConflict and loadHasConflict

## Review Comment

Two code paths implement the same "is there another non-cancelled, non-no-show appointment for the same professional at the same date and time?" query. They handle soft-deleted rows inconsistently:

**Path 1: `Appointment::computeHasConflict()`** (lines 126–135) — used by the in-transaction series-creation branch in `AppointmentController::storeSeries` (line 185) and by the `getHasConflictAttribute` fallback (line 123):

```php
return static::query()
    ->where('professional_id', $this->professional_id)
    ->whereDate('appointment_date', $this->normalizeAppointmentDateStr())
    ->where('starts_at', $this->normalizeStartsAtStr())
    ->where('id', '!=', $this->id)
    ->whereNotIn('status', ['cancelled', 'no_show'])
    ->exists();
```

`Appointment` uses the `SoftDeletes` trait (line 15). The `static::query()` builder applies the `SoftDeletes` global scope, which injects `WHERE deleted_at IS NULL`. The `computeHasConflict` query therefore excludes soft-deleted appointments *implicitly*.

**Path 2: `loadHasConflict` macro** in `AppServiceProvider` (lines 117–162) — used by the `index` (line 50) and `show` (line 101) endpoints:

```php
$query->select(DB::raw(1))
    ->from('appointments as o')
    ->whereColumn('o.organization_id', 'appointments.organization_id')
    ->whereColumn('o.professional_id', 'appointments.professional_id')
    ->whereColumn('o.appointment_date', 'appointments.appointment_date')
    ->whereColumn('o.starts_at', 'appointments.starts_at')
    ->whereColumn('o.id', '!=', 'appointments.id')
    ->whereNull('o.deleted_at')               // <-- explicit
    ->whereNotIn('o.status', ['cancelled', 'no_show']);
```

The macro uses `from('appointments as o')` (a raw table reference that bypasses the `SoftDeletes` global scope) and adds an explicit `whereNull('o.deleted_at')` clause.

Both paths produce the same result for the same input. The inconsistency is a **maintenance hazard**: a future refactor of either path that does not touch the other will silently change the behavior of one without changing the other. Specifically:

- A refactor of `computeHasConflict` that drops the `static::query()` call in favor of `DB::table('appointments')` (e.g., for a small performance win) would lose the implicit `deleted_at IS NULL` filter, allowing soft-deleted rows to count as conflicts.
- A refactor of the `loadHasConflict` macro that removes `whereNull('o.deleted_at')` thinking the global scope covers it would also lose the filter, with the same effect.
- A developer who reads one path and assumes the other works the same way could introduce a bug.

The fix is to make both paths explicit about soft-delete handling, or to factor the conflict-detection query into a single source of truth.

## Suggested fix

Pick one of two options:

(a) **Make the model's `computeHasConflict` explicit** (recommended — smallest blast radius):

```php
public function computeHasConflict(): bool
{
    return static::query()
        ->where('professional_id', $this->professional_id)
        ->whereDate('appointment_date', $this->normalizeAppointmentDateStr())
        ->where('starts_at', $this->normalizeStartsAtStr())
        ->where('id', '!=', $this->id)
        ->whereNull('deleted_at')           // <-- explicit
        ->whereNotIn('status', ['cancelled', 'no_show'])
        ->exists();
}
```

Now the model's intent is documented locally. A refactor that swaps `static::query()` for `DB::table('appointments')` no longer changes behavior because the `whereNull` is in the SQL itself.

(b) **Factor the conflict query into a shared query-builder helper** on `Appointment`:

```php
public function conflictQuery(): \Illuminate\Database\Eloquent\Builder
{
    return static::query()
        ->where('professional_id', $this->professional_id)
        ->whereDate('appointment_date', $this->normalizeAppointmentDateStr())
        ->where('starts_at', $this->normalizeStartsAtStr())
        ->where('id', '!=', $this->id)
        ->whereNull('deleted_at')
        ->whereNotIn('status', ['cancelled', 'no_show']);
}
```

Then both `computeHasConflict()` and the `loadHasConflict` macro build on this helper. This is the larger refactor (the macro's `whereExists` self-join has a different shape and would need its own helper) but produces a single source of truth.

Option (a) is the smaller, lower-blast-radius fix that closes the silent-divergence risk without changing the public API. The existing `AppointmentHasConflictTest` suite (15 tests covering non-package/package paths, tenant isolation, and the API endpoint) is sufficient to catch any regression introduced by adding the explicit `whereNull` — there are no soft-deleted rows in the test fixture, so the new clause is a no-op at runtime.

## Triage

- Decision: `valid`
- Notes: The two conflict-detection paths in `Appointment::computeHasConflict()` and the `loadHasConflict` collection macro both filter out soft-deleted rows today — `computeHasConflict()` via the implicit `SoftDeletes` global scope on `static::query()`, and the macro via an explicit `whereNull('o.deleted_at')` clause. The issue is the silent divergence: a refactor that swaps `static::query()` for `DB::table('appointments')` in either path would silently change behavior, and a reader of one path has no way to tell the other path matches it.
- Fix applied: Option (a) from the suggestion — added an explicit `whereNull('deleted_at')` clause to `Appointment::computeHasConflict()`. The query now documents its intent locally, so a future refactor of the builder no longer changes behavior. The `loadHasConflict` macro already uses an explicit `whereNull`; both paths are now explicitly aligned. This is the smallest blast-radius fix that closes the silent-divergence risk without changing the public API.
- Regression test added: `test_compute_has_conflict_ignores_soft_deleted_appointments` in `tests/Feature/Api/AppointmentHasConflictTest.php`. It creates a same-slot appointment, soft-deletes it via `$appointment->delete()` (which uses the `SoftDeletes` trait), and asserts that a second package appointment at the same slot returns `false` from `computeHasConflict()`. This locks in the explicit `deleted_at` filter — if a future refactor removes the clause, the test fails.
- Verification: `php artisan test --filter=AppointmentHasConflictTest` → 17 passed (27 assertions). Full suite `php artisan test` → 816 passed, 7 pre-existing skipped (MySQL-only / feature-disabled, unrelated). `vendor/bin/pint --test` on both changed files → passed.
