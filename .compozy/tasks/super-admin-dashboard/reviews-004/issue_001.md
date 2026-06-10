---
provider: manual
pr:
round: 4
round_created_at: 2026-06-09T18:20:32Z
status: resolved
file: app/Http/Controllers/Admin/TenantController.php
line: 124
severity: high
author: claude-code
provider_ref:
---

# Issue 001: Audit log records wrong `previous_status` for suspend/reactivate

## Review Comment

`TenantController::suspend` (line 124) and `TenantController::reactivate` (line 154) call
`$organization->getOriginal('status')` to capture the pre-mutation status for the audit log.
However, both lines run **inside** the `DB::transaction` *after*
`$this->billing->cancel($organization)` / `$this->billing->resume($organization)` have already
mutated `$organization->status` via `$organization->update([...])`.

Eloquent's `update()` (and `save()`) calls `syncOriginal()` on success, which overwrites the
model's `original` attribute bag to match the new attribute. So after
`$organization->update(['status' => 'suspended'])`, `$organization->getOriginal('status')`
returns `'suspended'` — the **new** value, not the pre-mutation value.

I confirmed this empirically:

```php
$o = new Organization();
$o->status = 'active';
$o->save();
echo $o->getOriginal('status');          // "active"
$o->update(['status' => 'suspended']);
echo $o->getOriginal('status');          // "suspended"  <-- not "active"!
```

Result: the audit log writes `metadata.previous_status: 'suspended'` for a suspend action that
came from `'active'`, or `'active'` for a reactivate that came from `'suspended'`. Any audit
query that filters on `metadata->previous_status` will return the wrong set of entries, and the
historical "what changed" record is broken for these two action types.

Note that `changePlan` (line 177) and `changeStatus` (line 210) capture `$previousPlan` /
`$previousStatus` **before** the billing call, so they are correct. `extendTrial` does not
record a previous trial end, but that is a separate minor gap.

## Suggested fix

Capture the previous status before the mutation, like `changeStatus` already does:

```php
public function suspend(Organization $organization, SuspendTenantRequest $request): JsonResponse
{
    Gate::authorize('access-admin');
    $validated = $request->validated();

    $result = DB::transaction(function () use ($organization, $validated, $request) {
        $previousStatus = $organization->status;            // <-- capture before
        $subscription = $this->billing->cancel($organization);

        $this->auditLogger->log(
            $request->user(),
            'tenant.suspend',
            $organization,
            [
                'reason' => $validated['reason'],
                'previous_status' => $previousStatus,        // <-- correct value
            ]
        );

        return $subscription;
    });

    $this->metrics->invalidate();
    return response()->json([...]);
}
```

Apply the same change to `reactivate()` (line 154). Also consider adding
`previous_trial_ends_at` to the `extendTrial` audit metadata for completeness.


## Triage

- Decision: `valid`
- Notes: Confirmed by reading `TenantController::suspend` (line 116 `$this->billing->cancel($organization)`) and `TenantController::reactivate` (line 146 `$this->billing->resume($organization)`), plus `ManualBillingProvider::cancel` (line 96 `$organization->update(['status' => 'suspended'])`) and `::resume` (line 117 `$organization->update(['status' => 'active'])`). Eloquent's `update()` calls `syncOriginal()` on success, so `$organization->getOriginal('status')` inside the transaction returns the *new* value, not the pre-mutation one. Result: the audit log would have written `previous_status: 'suspended'` for a suspend that came from `'active'`, and `'active'` for a reactivate that came from `'suspended'`.
- Fix approach: Capture `$previousStatus = $organization->status;` *before* the billing call (matching the existing pattern in `changeStatus` at line 210). Applied to both `suspend` and `reactivate`. Also added `previous_trial_ends_at` to `extendTrial`'s audit metadata for completeness (suggested by the review's "Consider" note).
- Tests: Added `test_suspend_audit_log_records_pre_mutation_status`, `test_reactivate_audit_log_records_pre_mutation_status`, and `test_extend_trial_audit_log_records_pre_mutation_trial_ends_at` to `tests/Feature/Admin/TenantManagementTest.php`. Each asserts that the audit log metadata captures the pre-mutation value, not the post-mutation one.
