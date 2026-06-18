---
provider: manual
pr:
round: 3
round_created_at: 2026-06-09T16:29:32Z
status: resolved
file: resources/js/Pages/Admin/Billing/Plans/Index.vue
line: 102
severity: critical
author: claude-code
provider_ref:
---

# Issue 001: `computeMrrImpact` counts active plans, not active subscriptions

## Review Comment

`Billing/Plans/Index.vue:98-123` computes the MRR-impact preview the user sees before saving a plan price change. The loop is incorrect:

```ts
const activeSubCount = props.plans.data.reduce((count, p) => {
  const activeSubsForPlan = props.plans.data.length;
  return count + (p.is_active ? 1 : 0);
}, 0);

const impactCents = delta * activeSubCount;
```

Two problems:

1. `activeSubCount` is the number of plans whose `is_active` is `true`, not the number of active subscriptions for the plan being edited. The server (`PlanController::update`, `app/Http/Controllers/Admin/Billing/PlanController.php:83-85`) uses `Subscription::where('plan_id', $plan->id)->whereIn('status', ['active', 'trialing'])->count()` — a totally different number.
2. `activeSubsForPlan` is assigned `props.plans.data.length` (the count of *plan rows on the current page*, capped at 20 by pagination) and is never used.

Result: the "MRR Impact Preview" shown in the modal lies. The button is disabled when the **client-side** impact exceeds the threshold, but the **server-side** threshold is computed against a different number. A super-admin may:

- Be told the change is safe, submit, and get a 422 from the server; **or**
- Be told the change is unsafe, but the server would have accepted it.

The client preview must be derived from the same data shape the server validates against — number of `active`+`trialing` subscriptions for the plan being edited, **and** total MRR across the same set of subscriptions.

## Suggested fix

Either:
- (a) Compute the impact on the server and return it via the FormRequest (or a separate `GET /api/admin/billing/plans/{plan}/mrr-impact?price_cents=…` endpoint) so the client displays server-validated numbers; or
- (b) Pass `active_subscriptions_count` and `total_mrr_cents` for the affected plan as Inertia props on the index page (computed once when the page loads, not in the plan row but as a separate payload), and use those in `computeMrrImpact`.

Option (a) is preferred because pricing can change at any time, and the impact is a function of the *current* subscription state, not a snapshot.


## Triage

- Decision: `valid`
- Notes: Confirmed. The `computeMrrImpact()` function in `resources/js/Pages/Admin/Billing/Plans/Index.vue:98-123` is completely wrong:
  1. The variable `activeSubCount` is computed by counting plans whose `is_active === true` (which is the count of *active plans*, not active subscriptions for the edited plan). The server's `PlanController::update` (`app/Http/Controllers/Admin/Billing/PlanController.php:83-85`) uses `Subscription::where('plan_id', $plan->id)->whereIn('status', ['active', 'trialing'])->count()` — a different number entirely.
  2. `activeSubsForPlan` is assigned `props.plans.data.length` (a count of *plan rows on the current page*) and is never read. Dead code.
  3. The `total_mrr_cents` in the preview sums `plans.data.filter(p => p.is_active).sum(p => p.price_cents)`, which is the *sum of plan prices*, not the *sum of active subscription MRR*. The server computes total MRR via `Subscription::whereIn('status', ['active', 'trialing'])->with('plan')->get()->sum(fn ($s) => $s->plan?->price_cents ?? 0)`.
- Root cause: The client preview is computed from the wrong data source (the `plans` paginated collection) instead of from the actual subscription state. The client cannot know how many active subscriptions a plan has or what the real total MRR is without that data.
- Fix approach: Implement option (b) from the review — pass `active_subscriptions_count` and `total_mrr_cents` for the plan being edited through the Inertia `index` page render. The cleanest way is to add a server-computed `mrr_preview` map keyed by plan id, with `{active_subscriptions_count, total_mrr_cents}` per plan. The page already calls `PlanController::index` so we just enrich the response. Then `computeMrrImpact()` reads from the preview map for the currently-edited plan. This avoids making a network round-trip on every keystroke and keeps the client preview aligned with the server's view of the same data.
