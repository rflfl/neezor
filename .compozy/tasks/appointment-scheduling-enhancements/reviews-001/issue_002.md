---
provider: manual
pr:
round: 1
round_created_at: 2026-06-17T03:11:57Z
status: resolved
file: app/Models/Appointment.php
line: 77
severity: medium
author: claude-code
provider_ref:
---

# Issue 002: Session-number and sessions-total accessors run queries on every model hydration

## Review Comment

`Appointment::getSessionNumberAttribute()` (line 77) and `Appointment::getSessionsTotalAttribute()` (line 96) do not check `$this->attributes` before falling through to the database. The `loadSessionNumbers` Collection macro in `AppServiceProvider` is designed to pre-compute and `setAttribute` these values for the list endpoint (2 queries for N appointments, per ADR-005), but the accessors re-run on every model hydration during JSON serialization, partially defeating the optimization.

The contrast is clear: `getHasConflictAttribute` (line 105) correctly short-circuits:

```php
if (array_key_exists('has_conflict', $this->attributes) && $this->attributes['has_conflict'] !== null) {
    return (bool) $this->attributes['has_conflict'];
}
```

The session-number accessors lack this guard. Result: `index` paginates 50 appointments, the macro issues 2 batched queries, but each of the 50 accessors then issues 1 query for session_number + 1 lazy-load for `packagePurchase` (sessions_total) = 100 extra queries. The existing test `test_load_session_numbers_on_20_appointments_across_2_packages_issues_exactly_2_extra_queries` only counts the macro's queries, not the accessor's, so this N+1 is invisible to the test suite.

## Suggested fix

Add the same short-circuit to both accessors, mirroring `getHasConflictAttribute`:

```php
public function getSessionNumberAttribute(): ?int
{
    if (array_key_exists('session_number', $this->attributes)) {
        return $this->attributes['session_number'];
    }
    if (! $this->package_purchase_id) {
        return null;
    }
    // ... existing query ...
}

public function getSessionsTotalAttribute(): ?int
{
    if (array_key_exists('sessions_total', $this->attributes)) {
        return $this->attributes['sessions_total'];
    }
    if (! $this->package_purchase_id) {
        return null;
    }
    return $this->packagePurchase?->sessions_total;
}
```

Extend the existing query-count test to enable query logging *before* model hydration (e.g. via `Appointment::all()->toArray()`) and assert the total query count, not just the macro's.

## Triage

- Decision: `valid`
- Notes: Confirmed by reading `app/Models/Appointment.php:77-103` — both
  `getSessionNumberAttribute` and `getSessionsTotalAttribute` run the database
  query (or `packagePurchase` lazy load) on every access, including during
  JSON serialization in `Appointment::toArray()` → `attributesToArray()`.
  The contrast with `getHasConflictAttribute` (which already short-circuits
  via `array_key_exists('has_conflict', $this->attributes) && ... !== null`)
  is the model the issue suggests. Fix: add the same guard to both session
  accessors, returning early when `$this->attributes['<key>']` is a non-null
  precomputed value (typically set by the `loadSessionNumbers` Collection
  macro in `AppServiceProvider`). Guard condition uses `array_key_exists`
  + `!== null` (matching the existing `has_conflict` guard) so that
  precomputation of `null` (e.g. when an appointment is not part of a
  package series) falls through to the recompute path and yields a
  correct result. Regression coverage in
  `AppointmentSessionNumberTest`: (a) accessor returns the precomputed
  value when set, (b) accessor issues zero DB queries in that path,
  (c) accessor falls through to the recompute path when the precomputed
  value is `null`, (d) `toArray()` on a model with both attributes
  precomputed via `setAttribute` issues zero queries. Note (out of
  scope for this batch): the `loadSessionNumbers` macro itself has a
  pre-existing bug where `pluck('id', 'package_purchase_id')` collapses
  to one record per package, so the `setAttribute('session_number', ...)`
  call sets the value to `null` (the `search` never finds the id). The
  fix to the accessor is independent of the macro bug and the new
  accessor short-circuit is correct: it will kick in as soon as the
  macro starts emitting real values. Touching the macro
  (`app/Providers/AppServiceProvider.php`) is outside the batch scope
  and is documented here so the next review round can address it.
