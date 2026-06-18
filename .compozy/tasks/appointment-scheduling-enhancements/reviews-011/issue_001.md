---
provider: manual
pr:
round: 11
round_created_at: 2026-06-17T21:51:13Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 144
severity: medium
author: claude-code
provider_ref:
---

# Issue 001: `update` does not recalculate `ends_at` when `service_id` or `starts_at` changes

## Review Comment

`AppointmentController::update` (lines 144-150) recalculates the commission snapshot when `service_id` is in the request, but it never recalculates `ends_at`:

```php
if (isset($validated['service_id'])) {
    $service = Service::findOrFail($validated['service_id']);
    $validated['service_price'] = $service->price;
    $validated['professional_percentage'] = $service->professional_percentage;
    $validated['professional_amount'] = round($service->price * $service->professional_percentage / 100, 2);
    $validated['salon_amount'] = $service->price - $validated['professional_amount'];
}
```

The commission snapshot is updated (good — see `test_recalculates_commission_when_service_changes` at `tests/Feature/Api/AppointmentApiTest.php:235`), but `ends_at` keeps whatever value was set at create time. `ends_at` is derived state (`starts_at + service.duration_minutes`) and must be recomputed whenever the upstream changes.

Two concrete bugs flow from this:

1. **Service change with a different `duration_minutes`.** Create an appointment for a 60-minute service at 10:00 → `ends_at = 11:00`. Then update the appointment to a 30-minute service. The commission, price, and percentage are recalculated, but `ends_at` stays at `11:00`. The card on the agenda (`AppointmentCard.vue:255`) shows "10:00 / 11:00" while the actual service is 30 minutes. Receptionists read the end time to set up the next appointment, so a stale `ends_at` causes a real scheduling mistake (the next appointment is placed 60 minutes after the start instead of 30).

2. **Start-time change without a service change.** Create a 60-minute appointment at 10:00 → `ends_at = 11:00`. The receptionist needs to push the appointment to 11:00 (one hour later) for a customer delay. The PATCH updates `starts_at = '11:00'` but `ends_at` stays at `11:00`. The card now shows "11:00 / 11:00" — visually identical to a zero-duration appointment. The receptionist has no visual signal that the duration was preserved.

The fix is to reuse the existing `snapshotServicePrice` helper (`AppointmentController.php:260-278`), which already does this exact calculation correctly for `store` and `storeSeries`. The helper is the single source of truth for the commission + `ends_at` snapshot; `update` should call it whenever the inputs change, instead of re-implementing only the price/amount portion.

The existing `test_recalculates_commission_when_service_changes` does not catch this because it asserts on `service_price`/`professional_amount`/`salon_amount` only — `ends_at` is not part of the assertion. A new test is part of the fix.

## Suggested fix

Replace the inline commission recalculation in `update` with a call to `snapshotServicePrice` whenever the inputs that affect the snapshot change. Two paths:

**Path A (most general — recalculate whenever the snapshot inputs change):** if `service_id` OR `starts_at` is in `$validated`, look up the current service (the new one if `service_id` is in the request, otherwise the existing one), apply the new `starts_at` to the in-memory model, then call `snapshotServicePrice` on it. This unifies all three entry points (`store`, `update`, `storeSeries`) on the same helper.

```php
if (isset($validated['service_id']) || isset($validated['starts_at'])) {
    $service = Service::findOrFail($validated['service_id'] ?? $appointment->service_id);
    if (isset($validated['starts_at'])) {
        $appointment->starts_at = $validated['starts_at'];
    }
    $this->snapshotServicePrice($appointment, $service);
    // snapshotServicePrice already saves; remove the duplicate save below
}

$oldStatus = $appointment->status;
// $appointment->update($validated) — but the snapshot fields were already written
```

`snapshotServicePrice` calls `->save()` internally, so the `update($validated)` call below must be reordered to run *before* `snapshotServicePrice` (or skipped for the snapshot fields). The cleanest shape is:

```php
$oldStatus = $appointment->status;
$appointment->fill($validated)->save();

if (isset($validated['service_id']) || isset($validated['starts_at'])) {
    $service = Service::findOrFail($validated['service_id'] ?? $appointment->service_id);
    $this->snapshotServicePrice($appointment, $service);
}
```

`fill($validated)->save()` persists the user-supplied fields first (including the new `service_id` and `starts_at`), then `snapshotServicePrice` re-reads the now-current `service_id` and `starts_at` and writes the derived snapshot. This preserves the atomicity of the helper and avoids two saves on the path that triggers a recalc.

**Path B (minimal — add only the missing lines):** keep the existing inline commission block, add the `ends_at` recalc alongside it.

```php
if (isset($validated['service_id']) || isset($validated['starts_at'])) {
    $service = Service::findOrFail($validated['service_id'] ?? $appointment->service_id);
    $validated['service_price'] = $service->price;
    $validated['professional_percentage'] = $service->professional_percentage;
    $validated['professional_amount'] = round($service->price * $service->professional_percentage / 100, 2);
    $validated['salon_amount'] = $service->price - $validated['professional_amount'];

    $startTime = $validated['starts_at'] ?? $appointment->starts_at;
    $startsAtCarbon = $startTime instanceof \DateTimeInterface
        ? Carbon::instance($startTime)
        : Carbon::createFromFormat('H:i', $startTime);
    $validated['ends_at'] = $startsAtCarbon->copy()->addMinutes((int) $service->duration_minutes)->format('H:i');
}
```

Path A is preferred (uses the existing helper, no duplication of the time-arithmetic formula — which is exactly the kind of duplication reviews-005 issue 001 and reviews-006 issue 001 were guarding against when they fixed the factory and the seeder). Path B is the minimal fix if a larger refactor is out of scope for this round.

Add the regression tests regardless of which path is chosen:

```php
public function test_update_recalculates_ends_at_when_service_duration_changes(): void
{
    $shortService = Service::factory()->create(['duration_minutes' => 30]);
    $longService  = Service::factory()->create(['duration_minutes' => 90]);

    $appointment = Appointment::factory()->create([
        'service_id'  => $longService->id,
        'starts_at'   => '10:00',
        'ends_at'     => '11:30',
    ]);

    $this->actingAs($this->user)
        ->putJson("/api/appointments/{$appointment->id}", ['service_id' => $shortService->id])
        ->assertOk()
        ->assertJsonFragment(['ends_at' => '10:30']);
}

public function test_update_shifts_ends_at_when_starts_at_changes(): void
{
    $appointment = Appointment::factory()->create([
        'starts_at' => '10:00',
        'ends_at'   => '11:00',
    ]);

    $this->actingAs($this->user)
        ->putJson("/api/appointments/{$appointment.id}", ['starts_at' => '13:30'])
        ->assertOk()
        ->assertJsonFragment(['ends_at' => '14:30']);
}
```

## Verification

- `php artisan test --filter=AppointmentApiTest` continues to pass. The two new tests pin the corrected behavior.
- The pre-existing `test_recalculates_commission_when_service_changes` continues to pass — the commission values are unchanged on the new path.
- `php artisan test --filter=AppointmentSeriesTest` continues to pass — `storeSeries` already uses `snapshotServicePrice` and is unaffected.
- `vendor/bin/pint --test` on `AppointmentController.php` passes.
- Manual: create an appointment for a 60-minute service at 10:00, then PATCH `service_id` to a 30-minute service and verify the response shows `ends_at = '10:30'`.

## Triage

- Decision: `valid`
- Root cause: `AppointmentController::update` (lines 144-150) only rewrites the commission snapshot fields (`service_price`, `professional_percentage`, `professional_amount`, `salon_amount`) when `service_id` is in the request, and never touches `ends_at`. Because `ends_at` is derived state (`starts_at + service.duration_minutes`), two failure modes are exposed:
  1. Service change to a service with a different `duration_minutes` → stale `ends_at` (e.g. 10:00 + 60min shows as ends_at 11:00 even after switching to a 30-minute service).
  2. `starts_at` change without a service change → `ends_at` does not shift, so the card shows identical start/end times after a delay.
- Intended fix (Path A from the issue): delegate the recompute to the existing `snapshotServicePrice` helper (`AppointmentController.php:260-278`), which is the single source of truth already used by `store` and `storeSeries`. Reorder the controller so `$appointment->fill($validated)->save()` runs first (to persist user-supplied fields), then `snapshotServicePrice` recomputes the derived snapshot using the now-current `service_id` and `starts_at`. This avoids duplicating the time-arithmetic formula (the same duplication the factory and seeder reviews-005/006 issues were guarding against) and keeps the three entry points (`store`, `update`, `storeSeries`) on the same code path.
- Two new regression tests will pin the corrected behavior: `test_update_recalculates_ends_at_when_service_duration_changes` and `test_update_shifts_ends_at_when_starts_at_changes`.
