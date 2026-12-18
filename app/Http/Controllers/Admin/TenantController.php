<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Organizations\OrganizationWriteGuard;
use App\Enums\Billing\OrganizationStatus;
use App\Exceptions\Billing\InvalidTrialExtensionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ChangePlanRequest;
use App\Http\Requests\Admin\ChangeStatusRequest;
use App\Http\Requests\Admin\ExtendTrialRequest;
use App\Http\Requests\Admin\ReactivateTenantRequest;
use App\Http\Requests\Admin\SuspendTenantRequest;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Admin\PlatformMetricsService;
use App\Services\Billing\BillingProvider;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function __construct(
        private BillingProvider $billing,
        private AuditLogger $auditLogger,
        private PlatformMetricsService $metrics,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('access-admin');

        $tenants = Organization::query()
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->when($request->plan, fn ($q, $v) => $q->where('plan', $v))
            ->when($request->q, function ($q, $v) {
                $q->where(function ($q) use ($v) {
                    $q->where('name', 'like', "%{$v}%")
                        ->orWhere('slug', 'like', "%{$v}%")
                        ->orWhereHas('users', fn ($q) => $q->where('email', 'like', "%{$v}%"));
                });
            })
            ->withCount('users')
            ->withExists(['users as has_owner' => fn ($q) => $q->where('organization_user.role', 'admin')])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return Inertia::render('Admin/Tenants/Index', [
            'tenants' => $tenants,
        ]);
    }

    public function show(Organization $organization): Response
    {
        Gate::authorize('access-admin');

        $organization->load('users');

        $subscription = Subscription::where('organization_id', $organization->id)
            ->with('plan')
            ->latest()
            ->first();

        $last30Days = Carbon::now()->subDays(30);

        $dailyServiceEntriesTotal = $organization->dailyServiceEntries()
            ->where('service_date', '>=', $last30Days->format('Y-m-d'))
            ->sum('gross_amount');

        $cashTransactionsTotal = $organization->cashTransactions()
            ->where('created_at', '>=', $last30Days)
            ->sum('amount');

        $monthlyExpensesTotal = $organization->monthlyExpenses()
            ->where('expense_date', '>=', $last30Days->format('Y-m-d'))
            ->sum('amount');

        $recentActivity = AuditLog::where('target_type', Organization::class)
            ->where('target_id', $organization->id)
            ->with('actor')
            ->latest('created_at')
            ->limit(20)
            ->get();

        $availablePlans = Plan::query()
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->orderBy('price_cents')
            ->get(['id', 'name', 'slug', 'price_cents']);

        return Inertia::render('Admin/Tenants/Show', [
            'tenant' => $organization,
            'subscription' => $subscription,
            'totals' => [
                'daily_service_entries' => (float) $dailyServiceEntriesTotal,
                'cash_transactions' => (float) $cashTransactionsTotal,
                'monthly_expenses' => (float) $monthlyExpensesTotal,
            ],
            'recent_activity' => $recentActivity,
            'available_plans' => $availablePlans,
        ]);
    }

    public function suspend(Organization $organization, SuspendTenantRequest $request): JsonResponse
    {
        Gate::authorize('access-admin');

        $validated = $request->validated();

        $result = DB::transaction(function () use ($organization, $validated) {
            $previousStatus = $organization->status;

            $subscription = $this->billing->cancel($organization);

            $this->auditLogger->log(
                AuditLogger::superAdminActor(),
                'tenant.suspend',
                $organization,
                [
                    'reason' => $validated['reason'],
                    'previous_status' => $previousStatus,
                ]
            );

            return $subscription;
        });

        $this->metrics->invalidate();

        return response()->json([
            'message' => 'Tenant suspended successfully.',
            'subscription' => $result,
        ]);
    }

    public function reactivate(Organization $organization, ReactivateTenantRequest $request): JsonResponse
    {
        Gate::authorize('access-admin');

        $validated = $request->validated();

        $result = DB::transaction(function () use ($organization, $validated) {
            $previousStatus = $organization->status;

            $subscription = $this->billing->resume($organization);

            $this->auditLogger->log(
                AuditLogger::superAdminActor(),
                'tenant.reactivate',
                $organization,
                [
                    'reason' => $validated['reason'],
                    'previous_status' => $previousStatus,
                ]
            );

            return $subscription;
        });

        $this->metrics->invalidate();

        return response()->json([
            'message' => 'Tenant reactivated successfully.',
            'subscription' => $result,
        ]);
    }

    public function changePlan(Organization $organization, ChangePlanRequest $request): JsonResponse
    {
        Gate::authorize('access-admin');

        $validated = $request->validated();
        $plan = Plan::findOrFail($validated['plan_id']);

        $previousPlan = $organization->plan;

        $subscription = $this->billing->changePlan($organization, $plan, auth()->user());

        $this->auditLogger->log(
            AuditLogger::superAdminActor(),
            'tenant.change_plan',
            $organization,
            [
                'reason' => $validated['reason'],
                'previous_plan' => $previousPlan,
                'new_plan' => $plan->slug,
            ]
        );

        $this->metrics->invalidate();

        return response()->json([
            'message' => 'Plan changed successfully.',
            'subscription' => $subscription,
        ]);
    }

    public function changeStatus(Organization $organization, ChangeStatusRequest $request): JsonResponse
    {
        Gate::authorize('access-admin');

        $validated = $request->validated();

        $previousStatus = $organization->status;

        $subscription = $this->billing->setStatus(
            $organization,
            OrganizationStatus::from($validated['status'])->toSubscriptionStatus(),
        );

        $this->auditLogger->log(
            AuditLogger::superAdminActor(),
            'tenant.change_status',
            $organization,
            [
                'reason' => $validated['reason'],
                'previous_status' => $previousStatus,
                'new_status' => $validated['status'],
            ]
        );

        $this->metrics->invalidate();

        return response()->json([
            'message' => 'Status changed successfully.',
            'subscription' => $subscription,
        ]);
    }

    public function extendTrial(Organization $organization, ExtendTrialRequest $request): JsonResponse
    {
        Gate::authorize('access-admin');

        $validated = $request->validated();
        try {
            // Organization first, as every other writer, so this never deadlocks with an import.
            $subscription = app(OrganizationWriteGuard::class)->runForOrganization($organization, function () use ($organization, $validated) {
                $currentSubscription = Subscription::where('organization_id', $organization->id)
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();
                $previousTrialEndsAt = $currentSubscription?->trial_ends_at;
                $base = $previousTrialEndsAt?->isFuture() ? $previousTrialEndsAt->copy() : Carbon::now();
                $newTrialEnd = $base->addDays((int) $validated['days']);

                $subscription = $this->billing->extendTrial($organization, $newTrialEnd);

                $this->auditLogger->log(
                    AuditLogger::superAdminActor(),
                    'tenant.extend_trial',
                    $organization,
                    [
                        'reason' => $validated['reason'],
                        'days_added' => (int) $validated['days'],
                        'previous_trial_ends_at' => $previousTrialEndsAt?->toDateTimeString(),
                        'new_trial_ends_at' => $subscription->trial_ends_at->toDateTimeString(),
                    ]
                );

                return $subscription;
            });
        } catch (InvalidTrialExtensionException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $this->metrics->invalidate();

        return response()->json([
            'message' => 'Trial extended successfully.',
            'subscription' => $subscription,
        ]);
    }
}
