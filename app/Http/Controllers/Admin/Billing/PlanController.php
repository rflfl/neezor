<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Billing\ArchivePlanRequest;
use App\Http\Requests\Admin\Billing\StorePlanRequest;
use App\Http\Requests\Admin\Billing\UpdatePlanRequest;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PlanController extends Controller
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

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

    public function store(StorePlanRequest $request): JsonResponse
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
                'is_active' => true,
                'archived_at' => null,
            ]);

            $this->auditLogger->log(
                AuditLogger::superAdminActor(),
                'plan.create',
                $plan,
                [
                    'slug' => $plan->slug,
                    'name' => $plan->name,
                    'price_cents' => $plan->price_cents,
                ]
            );

            return $plan;
        });

        return response()->json([
            'message' => 'Plan created successfully.',
            'plan' => $plan,
        ], 201);
    }

    public function update(UpdatePlanRequest $request, Plan $plan): JsonResponse
    {
        Gate::authorize('access-admin');

        $validated = $request->validated();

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

            $threshold = (int) round($totalMrr * (float) config('billing.mrr_change_threshold'));

            if (abs($impactCents) > $threshold) {
                return response()->json([
                    'message' => 'Price change rejected: the MRR impact exceeds the configured threshold.',
                    'impact_cents' => $impactCents,
                    'threshold_cents' => $threshold,
                    'total_mrr_cents' => $totalMrr,
                ], 422);
            }
        }

        $plan = DB::transaction(function () use ($plan, $validated) {
            $before = [
                'price_cents' => $plan->price_cents,
                'name' => $plan->name,
            ];

            $plan->update($validated);

            $this->auditLogger->log(
                AuditLogger::superAdminActor(),
                'plan.update_price',
                $plan,
                [
                    'before' => $before,
                    'after' => [
                        'price_cents' => $plan->fresh()->price_cents,
                        'name' => $plan->fresh()->name,
                    ],
                ]
            );

            return $plan->fresh();
        });

        return response()->json([
            'message' => 'Plan updated successfully.',
            'plan' => $plan,
        ]);
    }

    public function archive(ArchivePlanRequest $request, Plan $plan): JsonResponse
    {
        Gate::authorize('access-admin');

        if ($plan->archived_at !== null) {
            return response()->json([
                'message' => 'Plan is already archived.',
            ], 422);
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

        return response()->json([
            'message' => 'Plan archived successfully.',
            'plan' => $plan,
        ]);
    }
}
