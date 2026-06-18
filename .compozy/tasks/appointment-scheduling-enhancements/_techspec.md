# TechSpec: Appointment Scheduling Enhancements

## Executive Summary

This feature delivers four product capabilities on the existing `/agenda` form: category-grouped service picker, a "Use a package session" toggle that binds an appointment to a customer's `ServicePackagePurchase`, atomic inline creation of all N sessions of a package series with conflict flagging, and responsive appointment cards (chip on mobile, full on tablet/desktop, 2-column grid on `xl+`).

The implementation extends the existing `POST /api/appointments` endpoint additively (ADR-004): a new optional `package_purchase_id` + `auto_schedule: true` payload triggers a single-transaction creation loop that calls the existing `PackageService::useSession` once per series. The session-number badge ("2/4") is a runtime-computed model accessor (ADR-005), so reschedules stay consistent without write-amplification. Conflict detection (ADR-006) is server-side at create time and flags only same-professional same-date same-time overlaps, with the receptionist rescheduling flagged sessions after save. The responsive card work extracts a shared `AppointmentCard.vue` component gated by an `isCompact` prop.

**Primary technical trade-off:** extending the existing endpoint with conditional payload fields keeps the diff small and reuses authorization, validation, and commission-snapshot logic, but it makes the endpoint's response shape conditional on `auto_schedule` and requires a Form Request for the series path alongside the existing inline validation. The alternative (a separate `/schedule-series` endpoint) would duplicate roughly 40 lines of validation and the commission-snapshot helper for marginal REST purity.

## System Architecture

### Component Overview

| Component | File | Responsibility |
|-----------|------|----------------|
| `AppointmentController` (extended) | `app/Http/Controllers/Api/AppointmentController.php` | Single-appointment create (unchanged) and new conditional series-create branch. Hosts the commission-snapshot helper. |
| `StoreAppointmentSeriesRequest` (new) | `app/Http/Requests/StoreAppointmentSeriesRequest.php` | Form Request for the `auto_schedule: true` branch: cross-field rules, purchase validation, customer/service/professional/date/time. |
| `Appointment` model (extended) | `app/Models/Appointment.php` | Adds `packagePurchase()` belongsTo, `packageUsages()` hasMany, `sessionNumber`/`sessionsTotal` accessors, and `$appends` registration. |
| `AppointmentSessionNumbers` macro (new) | `app/Providers/AppServiceProvider.php` (or new provider) | Eloquent `Collection` macro that loads session numbers for a collection of appointments in 2 queries (avoids N+1). |
| `ServicePackagePurchaseController` (extended) | `app/Http/Controllers/Api/ServicePackagePurchaseController.php` | Adds `?customer_id=...&active=true` filter to `index()`. |
| `AppointmentCard.vue` (new) | `resources/js/Components/Agenda/AppointmentCard.vue` | Shared card component with `isCompact: boolean` prop. Renders both chip and full variants from the same data. |
| `Appointments.vue` (extended) | `resources/js/Pages/Appointments.vue` | New-appointment form: category-grouped picker, package toggle, auto-schedule preview. Day view container: `xl:grid-cols-2`. |
| `NewAppointmentModal.vue` (new, optional extraction) | `resources/js/Components/Agenda/NewAppointmentModal.vue` | The new-appointment form modal extracted from `Appointments.vue` if its size justifies the split. Conditional on implementation. |

**Data flow (series create):**

```
Browser form submit
    -> POST /api/appointments { auto_schedule: true, package_purchase_id, ... }
    -> AppointmentController::store
        -> $request->boolean('auto_schedule') ? new StoreAppointmentSeriesRequest : inline
        -> DB::transaction
            -> foreach session i in 1..N:
                -> Appointment::create(snapshot)
                -> check conflict
                -> collect $sessions[] = $apt
            -> PackageService::useSession($purchase, $sessions[0]->id) (one call per series)
        -> return 201 { data: $sessions, conflicts: [...] }
    -> Browser: render 4 cards, each with session badge + optional conflict badge
```

**Data flow (list with session badges):**

```
GET /api/appointments?date=...
    -> AppointmentController::index
        -> paginate(50) with eager-loaded relations
        -> $appointments->getCollection()->loadSessionNumbers()
    -> JSON includes session_number + sessions_total on every appointment
```

## Implementation Design

### Core Interfaces

```php
// app/Http/Requests/StoreAppointmentSeriesRequest.php
class StoreAppointmentSeriesRequest extends FormRequest
{
    public function authorize(): bool { return true; } // controller handles authorize()

    public function rules(): array
    {
        return [
            'customer_id'        => ['required', 'exists:customers,id'],
            'professional_id'    => ['required', 'exists:professionals,id'],
            'service_id'         => ['required', 'exists:services,id'],
            'appointment_date'   => ['required', 'date'],
            'starts_at'          => ['required', 'date_format:H:i'],
            'package_purchase_id'=> ['required', 'integer', 'exists:service_package_purchases,id'],
            'auto_schedule'      => ['required', 'boolean', 'accepted'],
        ];
    }
}
```

```php
// app/Models/Appointment.php (added methods)
class Appointment extends Model
{
    protected $appends = ['session_number', 'sessions_total'];

    public function packagePurchase(): BelongsTo
    {
        return $this->belongsTo(ServicePackagePurchase::class, 'package_purchase_id');
    }

    public function getSessionNumberAttribute(): ?int
    {
        if (!$this->package_purchase_id) return null;
        $ids = static::where('package_purchase_id', $this->package_purchase_id)
            ->orderBy('appointment_date')->orderBy('starts_at')->orderBy('id')
            ->pluck('id')->all();
        $pos = array_search($this->id, $ids, true);
        return $pos === false ? null : $pos + 1;
    }

    public function getSessionsTotalAttribute(): ?int
    {
        if (!$this->package_purchase_id) return null;
        return $this->packagePurchase?->sessions_total;
    }
}
```

```php
// app/Providers/AppServiceProvider.php (Collection macro registration)
Collection::macro('loadSessionNumbers', function (): Collection {
    $purchaseIds = $this->pluck('package_purchase_id')->filter()->unique()->values();
    if ($purchaseIds->isEmpty()) return $this;
    $grouped = Appointment::whereIn('package_purchase_id', $purchaseIds)
        ->orderBy('appointment_date')->orderBy('starts_at')->orderBy('id')
        ->pluck('id', 'package_purchase_id')
        ->groupBy('package_purchase_id');
    foreach ($this as $apt) {
        if (!$apt->package_purchase_id) continue;
        $orderedIds = $grouped->get($apt->package_purchase_id, collect())->values();
        $pos = $orderedIds->search($apt->id);
        $apt->setAttribute('session_number', $pos === false ? null : $pos + 1);
    }
    return $this;
});
```

### Data Models

**`appointments` table (extended, no migration required):**

The columns `package_purchase_id` (FK, nullOnDelete) and `package_session_used` (bool, default false) already exist from the package-system migration. The new feature writes to them for the first time:

- For each auto-scheduled session: `package_purchase_id = $purchase->id`, `package_session_used = true`.

**No new tables. No new columns.** The session-number computation uses the existing `package_purchase_id` column as a join key.

**`ServicePackageUsage` table (extended usage, no schema change):**

The existing table stores one row per package-credit consumption. For a 4-session series, the receptionist consumes **one** credit at scheduling time (matching the existing `PackageService::useSession` semantics: "the receptionist used one credit to book the series"). The other sessions are *scheduled* but not yet *consumed*. The `daily_entry_id` and additional `appointment_id` references are written when the receptionist finalizes each session through the existing `FinalizeAndChargeModal` flow (out of scope for this TechSpec).

**Relationships added to `Appointment`:**

```
Appointment.packagePurchase  -> BelongsTo ServicePackagePurchase
Appointment.packageUsages    -> HasMany   ServicePackageUsage (via appointment_id)
```

**Response shape changes:**

`GET /api/appointments` (and `GET /api/appointments/{id}`) now includes on every appointment:

```json
{
  "id": 123,
  "package_purchase_id": 7,
  "session_number": 2,
  "sessions_total": 4,
  ...
}
```

For appointments not linked to a package, `session_number` and `sessions_total` are `null`.

`POST /api/appointments` with `auto_schedule: true` returns:

```json
{
  "data": [
    { "id": 100, "package_purchase_id": 7, "session_number": 1, "has_conflict": false, ... },
    { "id": 101, "package_purchase_id": 7, "session_number": 2, "has_conflict": true, ... },
    { "id": 102, "package_purchase_id": 7, "session_number": 3, "has_conflict": false, ... },
    { "id": 103, "package_purchase_id": 7, "session_number": 4, "has_conflict": false, ... }
  ],
  "conflicts": [
    { "session_index": 2, "appointment_id": 101, "reason": "professional_slot_occupied" }
  ]
}
```

`POST /api/appointments` without `auto_schedule` returns the existing singular `Appointment` response, unchanged.

### API Endpoints

| Method | Path | Change | Description |
|--------|------|--------|-------------|
| POST | `/api/appointments` | **Extended** | Adds `package_purchase_id` + `auto_schedule` optional fields. When `auto_schedule: true`, creates the full series in one transaction and returns the array. |
| GET | `/api/appointments` | **Extended response** | Now includes `session_number` + `sessions_total` on every appointment. |
| GET | `/api/appointments/{id}` | **Extended response** | Same as above. |
| GET | `/api/service-package-purchases` | **Extended query** | Adds `?customer_id=...&active=true` filter for the new toggle. |
| GET | `/api/service-categories/list/all` | Unchanged | Reused for the category-grouped service picker. |
| GET | `/api/services` | Unchanged | Reused for the category-grouped service picker; consumer filters by category client-side. |

## Integration Points

No external services are introduced. Two internal boundaries are touched:

- **`PackageService` (static, `app/Services/PackageService.php`)** — the series-creation loop calls `PackageService::useSession` once per series. No change to `PackageService` itself; reuse only.
- **`AppointmentCreated` event (`app/Events/AppointmentCreated.php`)** — the existing event fires once per `Appointment::create()` call, so a 4-session series fires 4 events. No change to the event; the email/Realtime integrations (future) will receive 4 events. This is acceptable for MVP and matches the existing "one event per appointment" contract.

## Impact Analysis

| Component | Impact Type | Description and Risk | Required Action |
|-----------|-------------|---------------------|-----------------|
| `AppointmentController::store` | modified | Adds conditional branch for `auto_schedule: true`. Risk: regression to the single-appointment path. | Existing `AppointmentApiTest` continues to pass; new `AppointmentSeriesTest` covers the new branch. |
| `Appointment` model | modified | Adds accessors + `$appends` + relationships. Risk: N+1 on the list path; new accessors run on every model hydration. | New `loadSessionNumbers` macro invoked in controller `index` and `show`. |
| `ServicePackagePurchaseController::index` | modified | Adds `?customer_id=...&active=true` filter. Low risk. | Extend the existing tests; add 1 test for the new filter. |
| `Appointments.vue` | modified | Adds category-grouped picker, package toggle, auto-schedule preview. Risk: form complexity. | Optional extraction to `NewAppointmentModal.vue` if file exceeds 800 lines. |
| `AppointmentCard.vue` | new | Shared card with `isCompact` prop. Low risk (new file). | New file; no existing test breaks. |
| `routes/api.php` | unchanged | New request body fields; no new routes. | None. |
| `AppointmentCreated` event | unchanged | Fires N times for an N-session series. Acceptable for MVP. | None. |
| `FinalizeAndChargeModal` | unchanged | Continue to use existing single-appointment flow. | None. |
| `DailyServiceEntryController` | unchanged | Daily entries continue to be created one at a time when each session is finalized. | None. |
| Multi-tenant `organization_id` | unchanged | `BelongsToOrganization` global scope applies to all new queries. Accessor inherits the scope. | Add a multi-tenant isolation test. |

## Testing Approach

### Unit Tests

**`tests/Feature/Api/AppointmentSeriesTest.php` (new, end-to-end series):**

- `test_creates_n_sessions_atomically_for_package_purchase` — 4-session package, single POST, asserts 4 appointments + 4 `package_purchase_id` writes + 1 usage row.
- `test_series_creation_is_atomic_on_failure` — force the 3rd iteration to throw (mock `Service::findOrFail` to fail on the 3rd call); assert 0 appointments persist.
- `test_session_number_accessor_returns_chronological_position` — create 4 sessions, assert each `session_number` is 1..4 in date order.
- `test_session_number_updates_after_reschedule` — move session 2 to a date after session 3; assert the accessors renumber to 1, 3, 2, 4.
- `test_creates_conflict_flag_for_overlapping_professional_slot` — pre-create a non-cancelled appointment for the same professional at the proposed slot; assert `has_conflict: true` on the affected session only.
- `test_does_not_flag_conflict_for_different_professional` — pre-create an appointment for a different professional at the same time; assert `has_conflict: false`.
- `test_does_not_flag_conflict_for_cancelled_or_no_show_appointment` — pre-create a cancelled appointment at the same slot; assert `has_conflict: false`.
- `test_multi_tenant_isolation_session_numbers_do_not_leak_across_orgs` — create an appointment in another org; assert its `id` does not appear in the accessor output.
- `test_list_endpoint_uses_load_session_numbers_macro_no_n_plus_one` — `DB::enableQueryLog()`, assert ≤ 4 queries for 20 appointments across 2 packages.

**`tests/Feature/Api/ServicePackagePurchaseControllerTest.php` (extended):**

- `test_index_filters_by_customer_id_and_active` — assert only `customer_id=X` + `sessions_remaining > 0` rows returned.
- `test_index_excludes_zero_session_purchases_when_active_true`.

### Integration Tests

**`tests/Feature/Api/AppointmentApiTest.php` (extended, regression):**

- `test_single_appointment_create_unchanged` — payload without `auto_schedule` produces the same response as before.
- `test_single_appointment_create_still_returns_package_suggestion` — when customer has an active package, the legacy `package_suggestion` dynamic property is still present (proves F2 toggle coexists with the legacy post-create modal).

**`tests/Feature/Api/AppointmentPackageTest.php` (extended, regression):**

- All 10 existing tests continue to pass. The legacy `POST /customers/{id}/use-package` flow is unchanged.

## Development Sequencing

### Build Order

1. **Add `packagePurchase` + `packageUsages` relationships on `Appointment` model** — no dependencies.
2. **Add `sessionNumber` + `sessionsTotal` accessors + `$appends` on `Appointment` model** — depends on step 1.
3. **Add `loadSessionNumbers` collection macro in `AppServiceProvider`** — depends on step 2.
4. **Wire `loadSessionNumbers` into `AppointmentController::index` and `show`** — depends on step 3.
5. **Add `?customer_id=...&active=true` filter to `ServicePackagePurchaseController::index`** — no dependencies on the appointment work.
6. **Create `StoreAppointmentSeriesRequest` Form Request** — depends on step 5 (purchase must exist).
7. **Refactor `AppointmentController::store` to extract `snapshotServicePrice(Appointment, Service)` private helper** — no dependencies.
8. **Add conditional series-creation branch in `AppointmentController::store`** — depends on steps 6 and 7.
9. **Write `AppointmentSeriesTest` (end-to-end)** — depends on steps 1–8.
10. **Create `resources/js/Components/Agenda/AppointmentCard.vue` with `isCompact` prop** — no dependencies on backend.
11. **Update `Appointments.vue` to use the new `AppointmentCard` component for the day view** — depends on step 10.
12. **Add `xl:grid-cols-2` to the day view container in `Appointments.vue`** — depends on step 11.
13. **Replace the flat `<select>` in the new-appointment form with a category-grouped picker** — depends on step 5 (category list).
14. **Add the "Use a package session" toggle + auto-schedule preview panel to the new-appointment form** — depends on steps 5 and 8.
15. **Add session-number badge and conflict badge to `AppointmentCard.vue`** — depends on steps 4 and 8.
16. **Run full test suite + Vue import check** — depends on all previous steps.

### Technical Dependencies

- No external services or packages are added.
- `php-sqlite3` (already in dev) and `phpunit.xml` SQLite in-memory remain sufficient.
- The Vue work requires no new npm packages: `@phosphor-icons/vue` is already in `package.json` (`2.2.1`); all required icons (`PhPackage`, `PhWarning`, `PhCaretRight`) are in the same icon set.
- The existing `useApi` composable and `reactive()` form pattern are reused.

## Monitoring and Observability

- **Conflict rate** (operational metric): `Appointment::where('package_purchase_id', '!=', null)->whereNotNull('has_conflict_at_creation')->count() / total` — out of scope for MVP, but a future analytics query is straightforward.
- **Series-creation success rate**: log `info` events with `appointment_count` + `package_purchase_id` + `conflicts_count`. No new logger channels; uses the default `stack` channel.
- **Transaction failures**: the existing `DB::transaction` machinery logs the underlying `QueryException` via Laravel's default exception handler. No change.
- **No external alerting changes.** The PRD's "conflict rate ≤ 20%" success metric is measured at the data layer, not via alerts.

## Technical Considerations

### Key Decisions

- **Decision:** Extend `POST /api/appointments` additively with `package_purchase_id` + `auto_schedule` rather than creating a new endpoint.
  - **Rationale:** Smallest diff; reuses authorization, validation, and commission-snapshot logic. Aligns with the existing `package_suggestion` pattern in the same controller.
  - **Trade-off:** The endpoint's response shape is conditional; the `auto_schedule: true` branch returns `{ data, conflicts }` instead of a single `Appointment`.
  - **Alternatives rejected:** New dedicated `POST /api/service-package-purchases/{id}/schedule-series` (duplicates ~40 lines of validation + the commission helper); generic `POST /api/appointments/bulk` (anticipates Phase 3 needs that the PRD defers).
  - **See:** [ADR-004](adrs/adr-004.md).

- **Decision:** Session-number badge is a runtime-computed model accessor, not a stored column.
  - **Rationale:** Always correct on read; reschedules update the badge automatically; no migration required; no write-amplification.
  - **Trade-off:** Requires the `loadSessionNumbers` collection macro to avoid N+1 on the list endpoint.
  - **Alternatives rejected:** Stored `session_number` column (stale on reschedule; write-amplified); JSON column on `ServicePackagePurchase` (over-engineered); controller-only computation (duplicated across `index`/`show`).
  - **See:** [ADR-005](adrs/adr-005.md).

- **Decision:** Conflict = same professional + same date + same time. Customer-collision and working-hours violations are not flagged.
  - **Rationale:** The codebase has no working-hours data. Customer-side collisions are rare in practice and produce false positives (a customer can have two services on the same day). Matches industry convention.
  - **Trade-off:** Misses "professional is off that day" cases; receptionist must still reschedule manually.
  - **Alternatives rejected:** Same professional OR same customer any time (false positives); adding working-hours tracking in this PRD (out of scope; separate PRD).
  - **See:** [ADR-006](adrs/adr-006.md).

- **Decision:** Extract `resources/js/Components/Agenda/AppointmentCard.vue` with an `isCompact: boolean` prop.
  - **Rationale:** Two variants of the same card from the same data; one shared component reduces duplication. Matches the existing `FinalizeAndChargeModal` pattern of extracted components.
  - **Trade-off:** One new file; one prop-drilled boolean.
  - **Alternatives rejected:** Inline both variants in `Appointments.vue` (larger file; harder to reuse).
  - **See:** [ADR-003](adrs/adr-003.md).

- **Decision:** Auto-schedule calls `PackageService::useSession` **once per series**, not once per session.
  - **Rationale:** Matches the existing "one credit to book the series" semantics. The other sessions are scheduled but not yet consumed. Each session consumes an additional credit at `completion` time via the existing `FinalizeAndChargeModal` flow.
  - **Trade-off:** Counter-intuitive; the receptionist sees `sessions_remaining` decrement by 1 at booking, not by N. The doc comment on `useSession` will be updated to clarify.

### Known Risks

- **Risk:** N+1 on the agenda list (50 appointments × 1 query each for session numbers).
  - **Mitigation:** `loadSessionNumbers` macro issues 2 queries for the whole list. Tested explicitly.
- **Risk:** Stale session badge if a reschedule places two sessions on the same date+time.
  - **Mitigation:** Sort key is `(appointment_date ASC, starts_at ASC, id ASC)` — the `id` tiebreaker is deterministic.
- **Risk:** Transaction size for an 8+ session package (8 INSERTs + 1 UPDATE + 1 INSERT = 10 statements) approaches the SQLite/MySQL batch limit.
  - **Mitigation:** A typical package has ≤12 sessions. Even 14 statements is well under MySQL's defaults.
- **Risk:** Atomicity failure leaves a partial `ServicePackageUsage` row if the transaction commits but the post-commit hook fails.
  - **Mitigation:** `PackageService::useSession` itself uses `DB::transaction` + `lockForUpdate`. The series loop wraps the entire flow (including the `useSession` call) in a single transaction. A failure in `useSession` rolls back all appointments.
- **Risk:** Frontend race: the user clicks "Save" twice quickly, creating two series.
  - **Mitigation:** The `loading` ref in `Appointments.vue` already gates the save button; a second click is a no-op.
- **Risk:** Mobile chip view hides status action buttons (Confirmar, Iniciar, Finalizar); receptionist may not know how to advance status.
  - **Mitigation:** Tapping the chip opens the existing detail modal which has all status actions. The card has a `cursor-pointer` + ripple/tap highlight to signal interactivity.
- **Risk:** 2-column grid on `xl+` produces narrow cards; long service/professional names wrap awkwardly.
  - **Mitigation:** Tailwind `truncate` on name fields; tooltip on hover shows full text. Accepted in the PRD.
- **Risk:** Pre-existing `package_purchase_id` and `package_session_used` columns on `appointments` have been unused; the new feature is the first writer. Any pre-existing data (none in production, per the explore) is migrated forward as `null`/`false`.

## Architecture Decision Records

- [ADR-001: Unified Appointment Form with Package as Payment Option](adrs/adr-001.md) — Single-form approach with the package as a toggle above the service picker.
- [ADR-002: Package Session Series Model](adrs/adr-002.md) — Fixed 7-day interval, same service and professional for all sessions, scheduling-time consumption, per-session reschedule, conflict-flag-and-reschedule, and inline creation of all N sessions.
- [ADR-003: Responsive Appointment Cards](adrs/adr-003.md) — Content-adaptive cards: chip view on mobile (<768px), full card on tablet/desktop (≥768px), 2-column grid on large screens (≥1280px).
- [ADR-004: Extend `POST /api/appointments` for Series Creation](adrs/adr-004.md) — Additive extension of the existing endpoint with `package_purchase_id` + `auto_schedule` instead of a new dedicated endpoint.
- [ADR-005: Session-Number as Runtime-Computed Model Accessor](adrs/adr-005.md) — Computed on read via model accessors + `$appends`, with a `loadSessionNumbers` collection macro to avoid N+1.
- [ADR-006: Conflict Detection Scope — Same Professional + Same Date+Time](adrs/adr-006.md) — Refines ADR-002's conflict definition to the only data the codebase actually has; customer-collision and working-hours are not flagged.
