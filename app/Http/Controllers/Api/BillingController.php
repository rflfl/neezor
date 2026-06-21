<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePlanRequest;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Billing\BillingProvider;
use App\Services\Billing\PlanEntitlement;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BillingController extends Controller
{
    private const HISTORY_LIMIT = 50;

    public function __construct(
        private readonly BillingProvider $billing,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function snapshot(Request $request): JsonResponse
    {
        $organization = $this->resolveTenant();

        $this->authorize('view', $organization);

        $user = $request->user();
        $subscription = $this->billing->getCurrentSubscription($organization);

        $entitlement = PlanEntitlement::for($organization);

        $usage = [
            'customers' => $entitlement->usage('customers'),
            'professionals' => $entitlement->usage('professionals'),
            'users' => $entitlement->usage('users'),
            'services' => $entitlement->usage('services'),
        ];

        $features = $subscription?->plan?->features;

        $caps = [
            'customers' => $features?->max_customers !== null ? (int) $features->max_customers : null,
            'professionals' => $features?->max_professionals !== null ? (int) $features->max_professionals : null,
            'users' => $features?->max_users !== null ? (int) $features->max_users : null,
            'services' => $features?->max_services !== null ? (int) $features->max_services : null,
        ];

        $canChange = $user !== null && $user->isAdmin($organization->id);

        $history = AuditLog::query()
            ->where('target_type', Organization::class)
            ->where('target_id', $organization->id)
            ->where(function ($q) {
                $q->where('action', 'like', 'subscription.%')
                    ->orWhere('action', 'tenant.change_plan');
            })
            ->with('actor:id,name')
            ->orderByDesc('created_at')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->map(fn (AuditLog $log): array => [
                'at' => optional($log->created_at)->toIso8601String(),
                'action' => $log->action === 'tenant.change_plan'
                    ? 'subscription.plan_changed_by_admin'
                    : $log->action,
                'from' => $log->metadata['from_plan']
                    ?? $log->metadata['previous_plan']
                    ?? null,
                'to' => $log->metadata['to_plan']
                    ?? $log->metadata['new_plan']
                    ?? null,
                'by' => $log->actor?->name ?? 'Sistema',
                'source' => $log->metadata['source'] ?? 'admin',
            ])
            ->all();

        return response()->json([
            'subscription' => $subscription ? $this->serializeSubscription($subscription) : null,
            'usage' => $usage,
            'caps' => $caps,
            'can_change' => $canChange,
            'history' => $history,
        ]);
    }

    public function changePlan(ChangePlanRequest $request): JsonResponse
    {
        $organization = $this->resolveTenant();

        $this->authorize('change', $organization);

        $user = $request->user();
        $plan = Plan::findOrFail($request->input('plan_id'));

        $previousPlanSlug = $organization->plan;

        [$subscription] = DB::transaction(function () use ($organization, $plan, $user, $previousPlanSlug) {
            $subscription = $this->billing->changePlan($organization, $plan, $user);

            $this->auditLogger->log(
                actor: $user,
                action: 'subscription.plan_changed_by_tenant',
                target: $organization,
                metadata: [
                    'from_plan' => $previousPlanSlug,
                    'to_plan' => $plan->slug,
                    'source' => 'self_service',
                    'payment_status' => 'pending_manual',
                    'actor_user_id' => $user?->id,
                ],
            );

            return [$subscription];
        });

        return response()->json([
            'subscription' => $this->serializeSubscription($subscription),
        ]);
    }

    public function scheduleCancel(Request $request): JsonResponse
    {
        $organization = $this->resolveTenant();

        $this->authorize('change', $organization);

        $subscription = $this->billing->getCurrentSubscription($organization);

        if (! $subscription) {
            abort(422, 'No active subscription.');
        }

        if ($subscription->cancel_at_period_end === true) {
            return response()->json([
                'subscription' => $this->serializeSubscription($subscription),
            ]);
        }

        $now = now();
        $deadline = $subscription->current_period_end?->toIso8601String();

        $subscription = DB::transaction(function () use ($organization, $subscription, $now, $deadline, $request) {
            $subscription->update([
                'cancel_at_period_end' => true,
                'cancel_scheduled_at' => $now,
            ]);

            $this->auditLogger->log(
                actor: $request->user(),
                action: 'subscription.cancellation_scheduled',
                target: $organization,
                metadata: [
                    'from_plan' => $organization->plan,
                    'deadline' => $deadline,
                    'scheduled_at' => $now->toIso8601String(),
                ],
            );

            return $subscription->fresh();
        });

        return response()->json([
            'subscription' => $this->serializeSubscription($subscription),
        ]);
    }

    public function cancelScheduledCancel(Request $request): JsonResponse
    {
        $organization = $this->resolveTenant();

        $this->authorize('change', $organization);

        $subscription = $this->billing->getCurrentSubscription($organization);

        if (! $subscription) {
            abort(422, 'No active subscription.');
        }

        if ($subscription->cancel_at_period_end === false) {
            return response()->json([
                'subscription' => $this->serializeSubscription($subscription),
            ]);
        }

        $now = now();

        $subscription = DB::transaction(function () use ($organization, $subscription, $now, $request) {
            $subscription->update([
                'cancel_at_period_end' => false,
                'cancel_scheduled_at' => null,
            ]);

            $this->auditLogger->log(
                actor: $request->user(),
                action: 'subscription.cancellation_reversed',
                target: $organization,
                metadata: [
                    'from_plan' => $organization->plan,
                    'reversed_at' => $now->toIso8601String(),
                ],
            );

            return $subscription->fresh();
        });

        return response()->json([
            'subscription' => $this->serializeSubscription($subscription),
        ]);
    }

    private function resolveTenant(): Organization
    {
        $tenant = TenantManager::getCurrentTenant();

        if (! $tenant) {
            abort(403, 'No active tenant.');
        }

        return $tenant;
    }

    /**
     * Project a subscription to the snapshot response shape.
     *
     * @return array<string, mixed>
     */
    private function serializeSubscription(Subscription $subscription): array
    {
        $plan = $subscription->plan;

        return [
            'id' => $subscription->id,
            'status' => $subscription->status,
            'plan' => $plan ? [
                'id' => $plan->id,
                'slug' => $plan->slug,
                'name' => $plan->name,
                'price_cents' => $plan->price_cents,
                'currency' => $plan->currency,
            ] : null,
            'trial_ends_at' => optional($subscription->trial_ends_at)->toIso8601String(),
            'current_period_start' => optional($subscription->current_period_start)->toIso8601String(),
            'current_period_end' => optional($subscription->current_period_end)->toIso8601String(),
            'cancel_at_period_end' => (bool) $subscription->cancel_at_period_end,
            'cancel_scheduled_at' => optional($subscription->cancel_scheduled_at)->toIso8601String(),
            'plan_changed_by_user_id' => $subscription->plan_changed_by_user_id,
        ];
    }
}
