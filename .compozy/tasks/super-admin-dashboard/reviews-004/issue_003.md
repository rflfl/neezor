---
provider: manual
pr:
round: 4
round_created_at: 2026-06-09T18:20:32Z
status: resolved
file: app/Http/Controllers/Admin/Billing/PlanController.php
line: 146
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: MRR change threshold hardcoded at 10% with TODO still open

## Review Comment

`PlanController::update` (line 146) enforces the ±10% MRR change threshold with a literal
constant:

```php
// TODO: make the threshold configurable via config/billing.php
$threshold = (int) round($totalMrr * 0.10);

if (abs($impactCents) > $threshold) {
    return response()->json([
        'message' => 'Price change rejected: the MRR impact exceeds the ±10% threshold.',
        ...
    ], 422);
}
```

The TODO comment above the line explicitly states that the threshold should be
parameterised, but the fix was not applied alongside the rest of the round 3 changes
(`PlatformMetricsService` lock + sliding-window fixes, `ForcePasswordResetRequest`,
`TenantActionModal`, `computeMrrPreview`).

Operational impact:

- The threshold is environment-independent. A founder running a staging clone with 5
  tenants will reject a +R$50 price change that, in production with 500 tenants, is well
  inside bounds.
- A future policy change ("reduce threshold to 5% on prod") requires a code change rather
  than a config flip, which means another deploy and another super-admin review.
- The same threshold is duplicated client-side in `Billing/Plans/Index.vue:117` via
  `Math.round(totalMrrCents * 0.10)`. A config-driven value would need a sync between
  server and client (or move the preview computation server-side as the explore map
  noted).

## Suggested fix

Add a `mrr_change_threshold` key to `config/billing.php` (default 0.10) and read it from the
controller:

```php
// config/billing.php
return [
    'default' => env('BILLING_DRIVER', 'manual'),
    'mrr_change_threshold' => (float) env('BILLING_MRR_CHANGE_THRESHOLD', 0.10),
    ...
];

// PlanController::update
$threshold = (int) round($totalMrr * (float) config('billing.mrr_change_threshold'));
```

Remove the TODO comment. For the client preview, the simplest path is to read the same
config via an Inertia prop (`mrr_threshold` in the index payload) so the JS does not
duplicate the constant. Long-term, consider server-computing the preview as discussed in
the prior round's notes.


## Triage

- Decision: `valid`
- Notes: Confirmed. `PlanController::update` line 146 hard-codes `$totalMrr * 0.10` with an explicit `// TODO: make the threshold configurable via config/billing.php`. The same constant is duplicated in `Billing/Plans/Index.vue:117` (`Math.round(totalMrrCents * 0.10)`), and the user-facing error message at the controller says "the ±10% threshold" — coupling the message to the magic number.
- Fix approach:
  1. Added `mrr_change_threshold` key to `config/billing.php` (defaults to `(float) env('BILLING_MRR_CHANGE_THRESHOLD', 0.10)`).
  2. `PlanController::update` now reads `(float) config('billing.mrr_change_threshold')` and the user-facing error message became "the configured threshold" (no longer hard-codes ±10%).
  3. `PlanController::index` passes `mrr_change_threshold` as an Inertia prop, and `Billing/Plans/Index.vue` reads it from props instead of duplicating the constant.
- Tests: Updated the existing `test_update_plan_price_rejects_impact_exceeding_threshold` to assert against the new generic message. Added `test_update_plan_threshold_is_configurable`, which sets `config(['billing.mrr_change_threshold' => 0.01])` and verifies that an otherwise-acceptable price change is now rejected — proving the threshold is read from config, not from a hard-coded constant.
