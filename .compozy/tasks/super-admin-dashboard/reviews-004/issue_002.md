---
provider: manual
pr:
round: 4
round_created_at: 2026-06-09T18:20:32Z
status: resolved
file: app/Http/Controllers/Admin/Billing/PlanController.php
line: 140
severity: high
author: claude-code
provider_ref:
---

# Issue 002: `PlanController::update` loads every active subscription into PHP

## Review Comment

`PlanController::update` (lines 140-143) computes the platform-wide total MRR for the
±10% threshold check by loading every active+trialing subscription into memory and summing
in PHP:

```php
$totalMrr = Subscription::whereIn('status', ['active', 'trialing'])
    ->with('plan')
    ->get()                                    // <-- hydrates every row + every plan
    ->sum(fn ($s) => $s->plan?->price_cents ?? 0);
```

`get()` is a hydration query: it executes `SELECT * FROM subscriptions` and materialises
the model graph (including the eager-loaded `plan` relation) in PHP memory. With 500 active
tenants (PRD §"Performance" target) and growing, every plan-price update now performs:

- one full table scan of `subscriptions` filtered by status,
- N additional `SELECT * FROM plans WHERE id IN (...)` queries (one per Eloquent batch),
- a full hydration of the result set in PHP,
- a row-by-row sum in PHP.

The same `Subscription` table is read again at line 135 for the per-plan count, doubling the
load. The whole computation can be done in SQL with a single aggregate.

## Suggested fix

Replace the PHP loop with a single SQL aggregate:

```php
$totalMrr = (int) DB::table('subscriptions')
    ->join('plans', 'subscriptions.plan_id', '=', 'plans.id')
    ->whereIn('subscriptions.status', ['active', 'trialing'])
    ->sum('plans.price_cents');
```

This keeps the work in the database engine and avoids materialising rows in PHP. The
`$activeSubscriptionsCount` query (line 135) is already an aggregate and is fine; it
should also be moved to `DB::table('subscriptions')->where(...)->count()` for consistency.

If the per-plan breakdown is needed elsewhere (e.g., a future dashboard), prefer a single
`SELECT plan_id, COUNT(*) AS c, SUM(plans.price_cents) AS mrr FROM subscriptions JOIN plans
... GROUP BY plan_id` over the current per-row PHP loop.


## Triage

- Decision: `valid`
- Notes: Confirmed by reading `PlanController::update` (lines 140-143) and the matching `computeMrrPreview` (lines 53-88). Both call `Subscription::whereIn(...)->with('plan')->get()` and then `sum(fn ...)` in PHP, which is a hydration that materialises every row + eager-loads every plan in PHP memory. At 500+ tenants this is O(N) PHP work per plan-price update, plus an N+1-style plan SELECT.
- Fix approach: Replaced both `get()` + `sum()` paths with SQL aggregates using `DB::table('subscriptions')->join('plans', ...)`:
  - `update()`: `DB::table('subscriptions')->join('plans', ...)->whereIn('status', ['active','trialing'])->sum('plans.price_cents')`. Also moved the per-plan count from `Subscription::where(...)->count()` to `DB::table('subscriptions')->where(...)->count()` for consistency.
  - `computeMrrPreview()`: replaced the per-row PHP loop with a single `groupBy('subscriptions.plan_id', 'plans.price_cents')->selectRaw('plan_id, COUNT(*), price_cents')->get()` aggregate.
- Tests: Added `test_update_plan_uses_sql_aggregate_for_total_mrr` to `tests/Feature/Admin/BillingPagesTest.php`, asserting that the total MRR is computed across multiple plans (5 subs on plan A + 2 subs on plan B) and that a within-threshold price change succeeds. The existing `test_update_plan_price_rejects_impact_exceeding_threshold` and `test_update_plan_price_accepts_impact_within_threshold` continue to pass against the new SQL-aggregate path.
