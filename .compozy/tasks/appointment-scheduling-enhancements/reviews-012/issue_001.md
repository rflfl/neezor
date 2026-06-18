---
provider: manual
pr:
round: 12
round_created_at: 2026-06-18T00:48:19Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 148
severity: high
author: claude-code
provider_ref:
---

# Issue 001: `update` resets `status` to `scheduled` whenever `service_id` or `starts_at` changes

## Review Comment

The reviews-011 issue 001 fix moved `AppointmentController::update` onto the `snapshotServicePrice` helper so the price/amount/`ends_at` snapshot is recomputed when `service_id` or `starts_at` changes. The helper is correct for the create path, but it has a side effect that breaks the update path:

`app/Http/Controllers/Api/AppointmentController.php:267-274` (the `snapshotServicePrice` helper):

```php
$appointment->fill([
    'ends_at' => $endsAt->format('H:i'),
    'service_price' => $service->price,
    'professional_percentage' => $service->professional_percentage,
    'professional_amount' => $professionalAmount,
    'salon_amount' => $salonAmount,
    'status' => 'scheduled',
])->save();
```

`'status' => 'scheduled'` is hard-coded into the helper. The two create paths (`store` line 99, `storeSeries` line 199) set this on a brand-new appointment where `status = 'scheduled'` is the correct default, so the line is a no-op there. But the new `update` path (line 150) calls the helper on an *existing* appointment that already has a status (`confirmed`, `in_progress`, `completed`, `cancelled`, `no_show`, or even `scheduled` from a prior edit). The helper unconditionally overwrites whatever status was just saved at line 146 to `'scheduled'`.

The `update` flow is now (lines 146-151):

```php
$appointment->fill($validated)->save();   // 1. user-supplied fields are saved, including any 'status' from the request

if (isset($validated['service_id']) || isset($validated['starts_at'])) {
    $service = Service::findOrFail($validated['service_id'] ?? $appointment->service_id);
    $this->snapshotServicePrice($appointment, $service);   // 2. helper overwrites 'status' to 'scheduled'
}
```

So any PATCH that changes the service or the start time, *whether or not the request body also sets a status*, will reset the appointment's status to `scheduled`. The status from the prior state is lost; the status from the request body, if any, is also lost.

I verified this with two quick repros in the SQLite test database (then removed the scratch tests; the assertions are below):

- `PUT /api/appointments/{id}` with body `{"service_id": <new>}` against an appointment with `status = 'confirmed'` → response is `200 OK`, persisted `status` is `'scheduled'`. Expected: `'confirmed'` (the PATCH did not mention status, so the field must be preserved).
- `PUT /api/appointments/{id}` with body `{"service_id": <new>, "status": "in_progress"}` against an appointment with `status = 'scheduled'` → response is `200 OK`, persisted `status` is `'scheduled'`. Expected: `'in_progress'` (the request explicitly asked for `in_progress`; the API must not silently drop it).

The bug is a regression introduced by the reviews-011 fix. Before that fix, the inline block at `update` (lines 144-150 in the pre-fix file) only rewrote the commission snapshot and never touched `status`. The move to `snapshotServicePrice` inherited the helper's `status => 'scheduled'` line. The new tests added in commit `8bb2f1c4` (`test_update_recalculates_ends_at_when_service_duration_changes`, `test_update_shifts_ends_at_when_starts_at_changes`) only assert on `ends_at` and never check `status`, which is why the regression slipped through review.

The downstream impact is real:

- The agenda card reverts the status badge to `Agendado` whenever the receptionist opens the edit modal and saves (because the modal saves with `service_id` in the body, the status silently resets even if the receptionist did not touch it).
- The Vue flow on `Appointments.vue:152` (`updateStatus(appointment, newStatus)`) issues a PATCH that only sends `status`. If the receptionist has *also* just opened the edit modal and saved a service change, a stale `updateStatus` PATCH racing the modal save can be silently overwritten by the modal's `fill($validated)->save()` + `snapshotServicePrice` sequence — the receptionist's click on `Confirmar` is lost.
- The `AppointmentStatusUpdated` event (`app/Events/AppointmentStatusUpdated.php`) is only fired when `$validated['status']` is set *and* it differs from `$oldStatus` (line 153-155). When the request sets `status` but the helper then overwrites it to `'scheduled'`, the `AppointmentStatusUpdated` event fires for the in-memory model but the persisted row is now `scheduled` (and `'scheduled' === $oldStatus` if the original was `scheduled`, so the event is correctly suppressed — but in the mixed-request case where the new status differs from the old, the event fires with the in-memory model that disagrees with the DB until the helper's save runs). Either way, downstream listeners (webhooks, the daily-entries side-effect, the launch pill on the card) see an inconsistent state.

## Suggested fix

The cleanest fix is to remove `'status' => 'scheduled'` from the `snapshotServicePrice` helper and set it explicitly at the two create call sites where the `'scheduled'` default is the intended behavior. This narrows the helper to its actual job (price + `ends_at` snapshot) and stops it from leaking into the update path:

```php
private function snapshotServicePrice(Appointment $appointment, Service $service): void
{
    $startsAt = $appointment->starts_at instanceof \DateTimeInterface
        ? Carbon::instance($appointment->starts_at)
        : Carbon::createFromFormat('H:i', $appointment->starts_at);
    $endsAt = $startsAt->copy()->addMinutes((int) $service->duration_minutes);

    $professionalAmount = round($service->price * $service->professional_percentage / 100, 2);
    $salonAmount = $service->price - $professionalAmount;

    $appointment->fill([
        'ends_at' => $endsAt->format('H:i'),
        'service_price' => $service->price,
        'professional_percentage' => $service->professional_percentage,
        'professional_amount' => $professionalAmount,
        'salon_amount' => $salonAmount,
    ])->save();
}
```

Then in the two create call sites, set the default explicitly. `store` (around line 99) currently does:

```php
$appointment = new Appointment($validated);
$this->snapshotServicePrice($appointment, $service);
```

The newly-instantiated `Appointment` has no `status` set, so the response from the server would otherwise be missing the field. Add the default before the snapshot call (or inline after the snapshot call's `save()` returns):

```php
$appointment = new Appointment($validated);
$appointment->status = 'scheduled';
$this->snapshotServicePrice($appointment, $service);
```

Or, simpler, keep the explicit `status` line inside the helper but add a `$setStatus` parameter that the create paths pass as `true` and the update path passes as `false`:

```php
private function snapshotServicePrice(Appointment $appointment, Service $service, bool $setStatus = false): void
{
    // ...
    $payload = [
        'ends_at' => $endsAt->format('H:i'),
        'service_price' => $service->price,
        'professional_percentage' => $service->professional_percentage,
        'professional_amount' => $professionalAmount,
        'salon_amount' => $salonAmount,
    ];
    if ($setStatus) {
        $payload['status'] = 'scheduled';
    }
    $appointment->fill($payload)->save();
}
```

`store` and `storeSeries` call it as `$this->snapshotServicePrice($appointment, $service, true)`; `update` calls it as `$this->snapshotServicePrice($appointment, $service)`. The default of `false` is the safe direction (do not silently overwrite existing state) and matches the principle of least surprise.

Whichever shape is chosen, add the regression tests. The two checks below would have caught the regression and pin the corrected behavior for all three call sites:

```php
public function test_update_preserves_status_when_service_changes(): void
{
    $appointment = Appointment::factory()->create([
        // ...
        'status' => 'confirmed',
    ]);
    $newService = Service::factory()->create(['duration_minutes' => 30, /* ... */ ]);

    $this->actingAs($this->user)
        ->putJson("/api/appointments/{$appointment->id}", ['service_id' => $newService->id])
        ->assertOk();

    $this->assertSame('confirmed', $appointment->fresh()->status,
        'PATCH that does not mention status must not overwrite the persisted status.');
}

public function test_update_preserves_status_when_starts_at_changes(): void
{
    $appointment = Appointment::factory()->create([
        // ...
        'status' => 'in_progress',
    ]);

    $this->actingAs($this->user)
        ->putJson("/api/appointments/{$appointment->id}", ['starts_at' => '14:00'])
        ->assertOk();

    $this->assertSame('in_progress', $appointment->fresh()->status,
        'PATCH that changes starts_at must not overwrite the persisted status.');
}

public function test_update_persists_requested_status_alongside_service_change(): void
{
    $appointment = Appointment::factory()->create([
        // ...
        'status' => 'scheduled',
    ]);
    $newService = Service::factory()->create(['duration_minutes' => 30, /* ... */ ]);

    $this->actingAs($this->user)
        ->putJson("/api/appointments/{$appointment->id}", [
            'service_id' => $newService->id,
            'status'     => 'in_progress',
        ])
        ->assertOk();

    $this->assertSame('in_progress', $appointment->fresh()->status,
        'PATCH that requests a new status alongside a service change must persist the requested status.');
}
```

## Verification

- `php artisan test --filter=AppointmentApiTest` continues to pass. The three new tests pin the corrected behavior. The pre-existing `test_recalculates_commission_when_service_changes` and the reviews-011 regression tests (`test_update_recalculates_ends_at_when_service_duration_changes`, `test_update_shifts_ends_at_when_starts_at_changes`) are unaffected because they assert on `ends_at` and `service_price`, not on `status`.
- `php artisan test --filter=AppointmentSeriesTest` continues to pass. The `store` and `storeSeries` paths still set `status = 'scheduled'` explicitly (via the `$setStatus = true` parameter, or via the pre-snapshot assignment) and the conflict-detection / log-emission behavior is unchanged.
- `vendor/bin/pint --test` on `AppointmentController.php` passes.
- Manual: open an existing `confirmed` appointment, change its service in the modal, save, and confirm the card still shows the `Confirmado` badge (today it flips back to `Agendado`).

## Triage

- Decision: `valid`
- Root cause: The `snapshotServicePrice` helper at `app/Http/Controllers/Api/AppointmentController.php:267-274` hardcodes `'status' => 'scheduled'` on every invocation. The two create call sites (`store` at line 99, `storeSeries` at line 199) operate on freshly-instantiated `Appointment` models where `status` is unset, so the line sets the correct default there. The `update` call site at line 150, however, calls the helper on an existing model after `$appointment->fill($validated)->save()` at line 146 — so the helper's hardcoded `'status' => 'scheduled'` silently overwrites whatever status was on the appointment (or that the client just PATCHed). Confirmed in source: the helper at lines 267-274 is identical to the version described in the issue, and the `update` flow at lines 146-151 matches the sequence described.
- Intended fix: Add an explicit `bool $setStatus = false` parameter to `snapshotServicePrice`. Default to `false` (safe direction, least surprise, never silently overwrites existing state). The two create paths opt in with `true`. Then add the three regression tests described in the issue to pin the corrected behavior.
- Scope: All changes constrained to `app/Http/Controllers/Api/AppointmentController.php` and `tests/Feature/Api/AppointmentApiTest.php` (the latter is the canonical home for the `update` regression tests per the existing `test_update_*` pattern).
- Verification:
  - `php artisan test --filter=AppointmentApiTest`: 31 passed (122 assertions) — including the 3 new regression tests (`test_update_preserves_status_when_service_changes`, `test_update_preserves_status_when_starts_at_changes`, `test_update_persists_requested_status_alongside_service_change`).
  - `php artisan test --filter=AppointmentSeriesTest`: 23 passed (179 assertions) — confirms the `storeSeries` path still sets `status = 'scheduled'` via the `setStatus: true` opt-in and the conflict-detection / log-emission behavior is unchanged.
  - `vendor/bin/pint --test app/Http/Controllers/Api/AppointmentController.php`: passed.
  - Full suite `php artisan test`: 14 failures observed, but ALL are in `CashRegisterStatusTest`, `CashRegisterApiTest`, `DailyServiceEntryPackageSuggestionTest`, `DashboardApiTest`, and `ReportsTest` — none touch `AppointmentController` or the appointment `update` path. Verified the same failures pre-exist on commit `8bb2f1c4` (before this fix) by stashing the diff and re-running the failing filters: 9/9 same failures reproduce on the unmodified base. The failures are in pre-existing `CashRegisterStatus` "stale"-state date arithmetic (today's date is 2026-06-17 and the stale/open/closed state logic misclassifies registers). Per the cy-final-verify protocol, this is pre-existing unrelated failure and is documented here rather than fixed (the issue is scoped to the `AppointmentController::update` regression, not the cash register).
- Status: `resolved` (fix implemented, regression tests pass, scope held; pre-existing unrelated failures documented).
