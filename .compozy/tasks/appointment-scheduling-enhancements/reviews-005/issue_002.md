---
provider: manual
pr:
round: 5
round_created_at: 2026-06-17T17:50:55Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 218
severity: low
author: claude-code
provider_ref:
---

# Issue 002: sessionHasConflict duplicates Appointment::computeHasConflict

## Review Comment

`AppointmentController::sessionHasConflict` (`app/Http/Controllers/Api/AppointmentController.php:218-233`) re-implements the same conflict-detection query that already lives on the `Appointment` model as `computeHasConflict` (`app/Models/Appointment.php:126-142`). Both methods:

1. Cast `appointment_date` to a `Y-m-d` string (or fall back to string cast for non-`DateTimeInterface` values).
2. Cast `starts_at` to a `H:i` string.
3. Build the same `Appointment::where('professional_id', ...)->whereDate('appointment_date', ...)->where('starts_at', ...)->where('id', '!=', ...)->whereNotIn('status', ['cancelled', 'no_show'])->exists()` query.

The only difference is the call site: `sessionHasConflict` is called inside the `storeSeries` transaction on a freshly created (not-yet-hydrated) model, while `computeHasConflict` is called via the `getHasConflictAttribute` accessor on a hydrated model. The cast-to-string logic exists in both because the freshly created model has string `appointment_date` / `starts_at` attributes from the `new Appointment([...])` constructor, while a hydrated model from the DB has them as `Carbon` instances.

The duplication is a real maintenance hazard. Per ADR-006, the conflict definition (same professional, same date, same time, excluding cancelled/no_show) is the single source of truth for what counts as a conflict. If that definition is ever updated (e.g., to add a status filter for `in_progress` appointments, or to ignore `no_show` instead of `cancelled`), a maintainer would have to update the query in two places. The round-1 fix for the cross-tenant bug (`app/Providers/AppServiceProvider.php:138`) and the round-2 macro consolidation both touched only one of the two copies, which is a sign that future drift is likely.

The duplication is not a correctness bug today. Both copies produce the same result for the same input. But the indirection through two near-identical implementations adds cognitive load and makes the ADR-006 contract harder to keep in sync.

## Suggested fix

Two options:

(a) Have the controller call the model's `computeHasConflict()` directly. To do this, factor the date/time stringification out of `computeHasConflict` and into a small private helper on the model, then call that helper from both the model accessor and the controller's `sessionHasConflict`:

```php
// Appointment model
private function normalizeDateStr(): string
{
    return $this->appointment_date instanceof \DateTimeInterface
        ? $this->appointment_date->format('Y-m-d')
        : (string) $this->appointment_date;
}

private function normalizeStartsAtStr(): string
{
    return $this->starts_at instanceof \DateTimeInterface
        ? $this->starts_at->format('H:i')
        : (string) $this->starts_at;
}

public function computeHasConflict(): bool
{
    return static::query()
        ->where('professional_id', $this->professional_id)
        ->whereDate('appointment_date', $this->normalizeDateStr())
        ->where('starts_at', $this->normalizeStartsAtStr())
        ->where('id', '!=', $this->id)
        ->whereNotIn('status', ['cancelled', 'no_show'])
        ->exists();
}
```

Then in `AppointmentController::storeSeries`, replace `$this->sessionHasConflict($session)` with `$session->computeHasConflict()`. Delete the `sessionHasConflict` method (lines 218-233). The call site has a fresh `$session` model whose attributes are strings, so `normalizeDateStr()` and `normalizeStartsAtStr()` will hit the `(string) $this->appointment_date` and `(string) $this->starts_at` fallbacks, producing the same result the inline code produces today.

(b) Keep the two copies but extract the conflict query into a `Scope` or a `static` helper on `Appointment`, e.g. `Appointment::hasConflictQueryFor(Appointment $candidate): \Illuminate\Database\Eloquent\Builder`. Both the model and the controller would then build their conflict check from the same query builder. This is more refactor-heavy than option (a) and changes the model's public surface.

Option (a) is the smaller change and the more idiomatic Laravel pattern (delegating to a model method). It also means the test suite already in `AppointmentHasConflictTest` continues to exercise the conflict logic without changes.

After the change, run `php artisan test --filter='AppointmentSeriesTest|AppointmentHasConflictTest'` to confirm both suites still pass (specifically `test_creates_conflict_flag_for_overlapping_professional_slot` which exercises the in-transaction conflict path that would now go through `computeHasConflict`). The existing `test_has_conflict_is_true_when_another_appointment_shares_professional_date_time` exercises the accessor path on a hydrated model, which is the same code path. Both should produce the same boolean.

## Triage

- Decision: `valid`
- Notes: Confirmed the duplication. `AppointmentController::sessionHasConflict` (lines 218-233) and `Appointment::computeHasConflict` (app/Models/Appointment.php:126-142) build the exact same Eloquent query (same professional, same date, same `starts_at`, excluding the current id, excluding `cancelled`/`no_show`). The only divergence is the inline stringification of `appointment_date` and `starts_at` to handle both `DateTimeInterface` and raw string values, which exists in both methods for the same reason. Per ADR-006 this conflict definition is the single source of truth and must remain in sync. Applying the suggested fix (option a): factor two small private helpers on the `Appointment` model (`normalizeDateStr`, `normalizeStartsAtStr`) and call `computeHasConflict()` from the controller, then delete the duplicated `sessionHasConflict` method. This is the smallest change that removes the maintenance hazard without touching the model's public surface.

