---
provider: manual
pr:
round: 14
round_created_at: 2026-06-18T01:40:22Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 150
severity: medium
author: claude-code
provider_ref:
---

# Issue 001: AppointmentController::update issues two UPDATEs for the same row

## Review Comment

In `app/Http/Controllers/Api/AppointmentController.php:150-155`, the `update` flow is:

```php
$appointment->fill($validated)->save();

if (isset($validated['service_id']) || isset($validated['starts_at'])) {
    $service = Service::findOrFail($validated['service_id'] ?? $appointment->service_id);
    $this->snapshotServicePrice($appointment, $service);
}
```

`$appointment` is hydrated from the database, so it already has an `id`. The first `fill($validated)->save()` is an `UPDATE`. `snapshotServicePrice` then does another `fill($payload)->save()` (line 283), which is a second `UPDATE` against the same row in the same request. The two `UPDATE`s are issued sequentially in autocommit mode (the controller does not wrap them in a transaction).

The pattern was preserved by commit `b2e4d87b` ("preserve appointment status when service or starts_at changes on update"), which only added the `$setStatus` opt-in flag to prevent the helper from overwriting the persisted status. It did not address the underlying double-write.

Three concrete consequences:

1. **Wasted work.** Every receptionist edit that changes `service_id` or `starts_at` issues two SQL `UPDATE` statements for one logical change. The second one is fully reconstructible from `$validated` + the fetched `Service`, so the first one is redundant.

2. **Atomicity window.** Between the first and second `UPDATE`, the row is in an intermediate state where the receptionist's intended change is persisted but the derived `ends_at` / `service_price` / `professional_amount` / `salon_amount` values are stale. A concurrent reader (e.g., the agenda reload triggered by another tab) sees the inconsistent snapshot for the few milliseconds between the two writes. A concurrent writer that lands in the window can have its changes overwritten by the second `UPDATE` because `snapshotServicePrice` calls `fill($payload)->save()` on the in-memory model, not the freshly-read row — the helper's `fill` payload does not include the user's own change, so a concurrent PATCH that landed in the window gets reverted to the helper's computed values for `ends_at` / `service_price` / `professional_amount` / `salon_amount`.

3. **Test gap.** The four regression tests added in `tests/Feature/Api/AppointmentApiTest.php:268-394` (`test_update_recalculates_ends_at_when_service_duration_changes`, `test_update_shifts_ends_at_when_starts_at_changes`, `test_update_preserves_status_when_service_changes`, `test_update_preserves_status_when_starts_at_changes`, `test_update_persists_requested_status_alongside_service_change`) all assert on the *end state* of the row, never on the number of `UPDATE` statements. They would have passed against the original double-write as well. The tests pin the status-preservation behavior added by `b2e4d87b` but do not pin the single-write atomicity.

The fix is to consolidate to a single `save()`. The cleanest version is to wrap both fills in one transaction and only `save()` once at the end:

```php
public function update(Request $request, Appointment $appointment)
{
    $this->authorize('update', $appointment);

    $tenantId = TenantManager::getTenantId();

    $validated = $request->validate([
        'customer_id'      => ['sometimes', 'integer', 'exists:customers,id,organization_id,'.$tenantId],
        'professional_id'  => ['sometimes', 'integer', 'exists:professionals,id,organization_id,'.$tenantId],
        'service_id'       => ['sometimes', 'integer', 'exists:services,id,organization_id,'.$tenantId],
        'appointment_date' => 'sometimes|date',
        'starts_at'        => 'sometimes|date_format:H:i',
        'status'           => 'sometimes|string|in:scheduled,confirmed,in_progress,completed,cancelled,no_show',
    ]);

    $oldStatus = $appointment->status;

    DB::transaction(function () use ($appointment, $validated) {
        $appointment->fill($validated);

        if (array_key_exists('service_id', $validated) || array_key_exists('starts_at', $validated)) {
            $service = Service::findOrFail($validated['service_id'] ?? $appointment->service_id);
            $snapshot = $this->snapshotServicePrice($appointment, $service, returnPayloadOnly: true);
            $appointment->fill($snapshot);
        }

        $appointment->save();
    });

    if (isset($validated['status']) && $validated['status'] !== $oldStatus) {
        event(new AppointmentStatusUpdated($appointment, $oldStatus, $validated['status']));
    }

    return response()->json($appointment->load(['customer', 'professional', 'service']));
}
```

`snapshotServicePrice` would be refactored to return the computed payload (`ends_at`, `service_price`, `professional_percentage`, `professional_amount`, `salon_amount`) instead of mutating the model in place. The single `save()` is then issued by the caller inside the transaction, closing the atomicity window and removing the redundant `UPDATE`. The four regression tests continue to pass because they assert the final persisted values; the new behavior is the SQL `UPDATE` count, which can be pinned with a `DB::enableQueryLog()`-based regression test (`test_update_with_service_change_issues_single_update_statement`).

## Suggested fix

Refactor `AppointmentController::update` so the helper returns the snapshot payload (or takes a `&$appointment` and is called from within a single `save()`), wrap the update in a `DB::transaction`, and add a query-count regression test that pins the single-`UPDATE` behavior. The four existing status-preservation tests in `tests/Feature/Api/AppointmentApiTest.php:268-394` are unaffected by the refactor.

## Triage

- Decision: `valid`
- Notes:

  The review is technically accurate against the current code in
  `app/Http/Controllers/Api/AppointmentController.php:150-155` (and the helper
  at line 261-284). Tracing the path:
  - `update()` runs `$appointment->fill($validated)->save();` (line 150) —
    this is a `UPDATE appointments SET ... WHERE id = ?` because the model is
    hydrated with an `id`.
  - When the request includes `service_id` or `starts_at`, `snapshotServicePrice`
    is invoked (line 154). Its body (line 283) does
    `$appointment->fill($payload)->save();`, which issues a second `UPDATE`
    against the same row in the same request.
  - The two `save()` calls are not wrapped in a `DB::transaction`, so they run
    in autocommit mode. The intermediate state (post-first-`UPDATE`,
    pre-second-`UPDATE`) is observable to other connections, and a concurrent
    PATCH that lands in that window will have its
    `ends_at`/`service_price`/`professional_amount`/`salon_amount` silently
    overwritten by the second `UPDATE` (the helper's `fill` payload does not
    include the user's own write).
  - The 4 regression tests at
    `tests/Feature/Api/AppointmentApiTest.php:268-394` assert only the final
    persisted values; they would have passed against the pre-`b2e4d87b`
    double-write as well, so the single-write atomicity is genuinely
    unpinned.

  **Root cause.** The helper `snapshotServicePrice` mutates the model in place
  *and* calls `save()`. The caller also calls `save()`. Two writers, one row,
  no transaction.

  **Fix approach.**
  1. Refactor `snapshotServicePrice` to return a payload array (or accept a
     `returnPayloadOnly` flag) instead of mutating and saving the model.
  2. In `update()`, fill the validated data, then if `service_id`/`starts_at`
     changed, merge the computed snapshot into the in-memory model and call
     `save()` exactly once. Wrap the operation in `DB::transaction` to close
     the atomicity window even if a future refactor re-introduces a
     multi-step write.
  3. Keep `setStatus: true` for `store` (new rows need `status='scheduled'`).
  4. Add a `DB::enableQueryLog()`-based regression test that pins the
     single-`UPDATE` behavior for `update` with a service change.
  5. Existing status-preservation tests remain valid (they assert end state),
     so they continue to pass against the refactored code.
