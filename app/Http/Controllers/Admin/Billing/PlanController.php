<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Domain\Billing\PlanFeaturePolicy;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Billing\ArchivePlanRequest;
use App\Http\Requests\Admin\Billing\StorePlanRequest;
use App\Http\Requests\Admin\Billing\UpdatePlanRequest;
use App\Models\Plan;
use App\Services\Admin\AuditLogger;
use App\Support\Billing\PlanDefaults;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PlanController extends Controller
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    /**
     * Project a plan to the audited-attribute snapshot used for the
     * `before`/`after` blocks of plan audit rows. Every attribute that the
     * update form can change must be captured here so a super-admin cannot
     * silently change a limit or trial window without a diff being written.
     *
     * @return array<string, mixed>
     */
    private function auditSnapshot(Plan $plan): array
    {
        return [
            'name' => $plan->name,
            'price_cents' => $plan->price_cents,
            'features' => PlanFeaturePolicy::normalize($plan->features),
            'trial_days' => $plan->trial_days,
        ];
    }

    public function index(Request $request): Response
    {
        Gate::authorize('access-admin');

        $plans = Plan::query()
            ->orderBy('price_cents')
            ->paginate(20);

        $planIds = $plans->getCollection()->pluck('id')->all();

        $mrrPreview = $this->computeMrrPreview($planIds);

        return Inertia::render('Admin/Billing/Plans/Index', [
            'plans' => $plans,
            'mrr_preview' => $mrrPreview,
            'mrr_change_threshold' => (float) config('billing.mrr_change_threshold'),
        ]);
    }

    /**
     * Compute per-plan active subscription counts and the platform-wide
     * total MRR (sum of plan price_cents across all active+trialing
     * subscriptions) for the client-side price-change preview. The data
     * shape mirrors what `update()` validates against, so the client
     * preview cannot lie about the threshold.
     *
     * @param  array<int>  $planIds
     * @return array{per_plan: array<int, array{active_subscriptions_count: int, plan_mrr_cents: int}>, total_mrr_cents: int}
     */
    private function computeMrrPreview(array $planIds): array
    {
        $rows = DB::table('subscriptions')
            ->join('plans', 'subscriptions.plan_id', '=', 'plans.id')
            ->whereIn('subscriptions.status', ['active', 'trialing'])
            ->groupBy('subscriptions.plan_id', 'plans.price_cents')
            ->selectRaw('subscriptions.plan_id as plan_id, COUNT(*) as cnt, plans.price_cents as price_cents')
            ->get();

        $perPlanCounts = [];
        $totalMrrCents = 0;
        foreach ($rows as $row) {
            $planId = (int) $row->plan_id;
            $count = (int) $row->cnt;
            $priceCents = (int) $row->price_cents;

            $perPlanCounts[$planId] = [
                'count' => $count,
                'mrr_cents' => $count * $priceCents,
            ];
            $totalMrrCents += $count * $priceCents;
        }

        $perPlan = [];
        foreach ($planIds as $id) {
            $id = (int) $id;
            $perPlan[$id] = [
                'active_subscriptions_count' => $perPlanCounts[$id]['count'] ?? 0,
                'plan_mrr_cents' => $perPlanCounts[$id]['mrr_cents'] ?? 0,
            ];
        }

        return [
            'per_plan' => $perPlan,
            'total_mrr_cents' => $totalMrrCents,
        ];
    }

    public function store(StorePlanRequest $request)
    {
        Gate::authorize('access-admin');

        $validated = $request->validated();

        $plan = DB::transaction(function () use ($validated) {
            $plan = Plan::create([
                'slug' => $validated['slug'],
                'name' => $validated['name'],
                'price_cents' => $validated['price_cents'],
                'currency' => $validated['currency'] ?? 'BRL',
                'description' => $validated['description'] ?? null,
                'features' => $validated['features'] ?? null,
                'trial_days' => $validated['trial_days'] ?? PlanDefaults::BASIC['trial_days'],
                'is_active' => true,
                'archived_at' => null,
            ]);

            $this->auditLogger->log(
                AuditLogger::superAdminActor(),
                'plan.create',
                $plan,
                array_merge(
                    ['slug' => $plan->slug],
                    $this->auditSnapshot($plan),
                )
            );

            return $plan;
        });

        return back(303)->with('success', 'Plan created successfully.');
    }

    public function update(UpdatePlanRequest $request, Plan $plan)
    {
        Gate::authorize('access-admin');

        $validated = $request->validated();

        $result = DB::transaction(function () use ($plan, $validated) {
            $plan = Plan::on($plan->getConnectionName())->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if (isset($validated['price_cents'])) {
                $delta = ($validated['price_cents'] - $plan->price_cents);
                $activeSubscriptionsCount = (int) DB::table('subscriptions')
                    ->where('plan_id', $plan->id)
                    ->whereIn('status', ['active', 'trialing'])
                    ->count();
                $impactCents = $delta * $activeSubscriptionsCount;

                $totalMrr = (int) DB::table('subscriptions')
                    ->join('plans', 'subscriptions.plan_id', '=', 'plans.id')
                    ->whereIn('subscriptions.status', ['active', 'trialing'])
                    ->sum('plans.price_cents');

                $threshold = $totalMrr > 0
                    ? (int) round($totalMrr * (float) config('billing.mrr_change_threshold'))
                    : PHP_INT_MAX;

                if (abs($impactCents) > $threshold) {
                    $this->auditLogger->log(
                        AuditLogger::superAdminActor(),
                        'plan.update_rejected',
                        $plan,
                        [
                            'reason' => 'mrr_threshold_exceeded',
                            'attempted_price_cents' => (int) $validated['price_cents'],
                            'current_price_cents' => (int) $plan->price_cents,
                            'impact_cents' => (int) $impactCents,
                            'threshold_cents' => $threshold,
                            'active_subscriptions_count' => $activeSubscriptionsCount,
                        ]
                    );

                    return ValidationException::withMessages([
                        'price_cents' => 'Price change rejected: the MRR impact exceeds the configured threshold.',
                    ]);
                }
            }

            $before = $this->auditSnapshot($plan);

            $plan->update($validated);

            $after = $plan->fresh();

            $this->auditLogger->log(
                AuditLogger::superAdminActor(),
                'plan.update',
                $plan,
                [
                    'before' => $before,
                    'after' => $this->auditSnapshot($after),
                ]
            );

            return $after;
        });

        if ($result instanceof ValidationException) {
            throw $result;
        }

        return back(303)->with('success', 'Plan updated successfully.');
    }

    public function archive(ArchivePlanRequest $request, Plan $plan)
    {
        Gate::authorize('access-admin');

        if ($plan->archived_at !== null) {
            throw ValidationException::withMessages([
                'plan' => 'Plan is already archived.',
            ]);
        }

        $validated = $request->validated();

        $plan = DB::transaction(function () use ($plan, $validated) {
            $plan->update([
                'archived_at' => now(),
                'is_active' => false,
            ]);

            $this->auditLogger->log(
                AuditLogger::superAdminActor(),
                'plan.archive',
                $plan,
                [
                    'reason' => $validated['reason'],
                ]
            );

            return $plan->fresh();
        });

        return back(303)->with('success', 'Plan archived successfully.');
    }
}
