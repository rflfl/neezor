<?php

namespace App\Http\Controllers\Api;

use App\Domain\Billing\PlanFeaturePolicy;
use App\Enums\Billing\PaymentMethod;
use App\Exceptions\Billing\AsaasValidationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePlanRequest;
use App\Http\Requests\SubscribeRequest;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\BillingProvider;
use App\Services\Billing\PlanEntitlement;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class BillingController extends Controller
{
    private const HISTORY_LIMIT = 50;

    private const ASAAS_POLL_INTERVAL_MS = 3000;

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

        $usage = $entitlement->usageAll();

        $features = $subscription?->plan?->features;

        $caps = [
            'customers' => PlanFeaturePolicy::cap('customers', $features?->max_customers),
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

        $paymentMethod = $this->buildPaymentMethodSection($organization, $subscription);

        return response()->json([
            'subscription' => $subscription ? $this->serializeSubscription($subscription) : null,
            'usage' => $usage,
            'caps' => $caps,
            'can_change' => $canChange,
            'payment_method' => $paymentMethod,
            'history' => $history,
            'plans' => Plan::active()->orderBy('price_cents')->get()->toArray(),
        ]);
    }

    public function changePlan(ChangePlanRequest $request): JsonResponse
    {
        $organization = $this->resolveTenant();

        $this->authorize('change', $organization);

        $user = $request->user();
        $plan = Plan::findOrFail($request->input('plan_id'));

        $previousPlanSlug = $organization->plan;

        try {
            $subscription = $this->billing->changePlan($organization, $plan, $user);
        } catch (AsaasValidationException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => $e->errors,
            ], 422);
        }

        $paymentStatus = $this->resolvePaymentStatusForAudit($organization);

        $this->auditLogger->log(
            actor: $user,
            action: 'subscription.plan_changed_by_tenant',
            target: $organization,
            metadata: [
                'from_plan' => $previousPlanSlug,
                'to_plan' => $plan->slug,
                'source' => 'self_service',
                'payment_status' => $paymentStatus,
                'actor_user_id' => $user?->id,
            ],
        );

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

        $subscription = $subscription->fresh();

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

        $subscription = $subscription->fresh();

        return response()->json([
            'subscription' => $this->serializeSubscription($subscription),
        ]);
    }

    public function subscribe(SubscribeRequest $request): JsonResponse
    {
        $organization = $this->resolveTenant();

        $this->authorize('change', $organization);

        $user = $request->user();
        $document = (string) $request->input('document');
        $email = (string) ($request->input('email') ?? ($user?->email ?? ''));

        // v0.5.1 — Asaas payment methods (Pix | Cartão | Boleto).
        // Pix Automático é o default para preservar chamadas legadas (request
        // sem `payment_method` continua funcionando como antes).
        $method = $request->paymentMethod();
        $creditCard = $method === PaymentMethod::Cartao ? $request->input('credit_card') : null;
        $creditCardHolderInfo = $method === PaymentMethod::Cartao ? $request->input('credit_card_holder_info') : null;

        try {
            $payload = $this->resolveAsaasProvider()->subscribe(
                organization: $organization,
                document: $document,
                email: $email,
                actor: $user,
                method: $method,
                creditCard: is_array($creditCard) ? $creditCard : null,
                creditCardHolderInfo: is_array($creditCardHolderInfo) ? $creditCardHolderInfo : null,
            );
        } catch (AsaasValidationException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => $e->errors,
            ], 422);
        }

        // The provider's payload already carries a `method` discriminant
        // (pix_automatico|cartao|boleto) injected by subscribePix / subscribeCartao /
        // subscribeBoleto. The front-end switches on this key to render the right
        // modal step (QR | card | boleto).
        return response()->json([
            'authorization' => $payload,
        ]);
    }

    public function subscribeStatus(Request $request): JsonResponse
    {
        $organization = $this->resolveTenant();

        $this->authorize('view', $organization);

        $status = $this->resolveAsaasProvider()->getAuthorizationStatus($organization);

        return response()->json([
            'status' => $status,
            'next_poll_in_ms' => self::ASAAS_POLL_INTERVAL_MS,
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
     * Resolve the Asaas billing provider directly. Used by the subscribe
     * flow which must always go through Asaas regardless of the tenant's
     * current provider (manual tenants are switching TO Asaas).
     */
    private function resolveAsaasProvider(): AsaasBillingProvider
    {
        return app(AsaasBillingProvider::class);
    }

    /**
     * Project a subscription to the snapshot response shape.
     *
     * @return array<string, mixed>
     */
    private function serializeSubscription(Subscription $subscription): array
    {
        $plan = $subscription->plan;
        $scheduledPlan = $subscription->scheduledPlan;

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
            'scheduled_plan' => $scheduledPlan ? [
                'id' => $scheduledPlan->id,
                'slug' => $scheduledPlan->slug,
                'name' => $scheduledPlan->name,
                'price_cents' => $scheduledPlan->price_cents,
                'currency' => $scheduledPlan->currency,
            ] : null,
            'scheduled_plan_starts_at' => optional($subscription->scheduled_plan_starts_at)->toIso8601String(),
        ];
    }

    /**
     * Resolve the `payment_status` metadata value written to the
     * `subscription.plan_changed_by_tenant` audit log. Asaas tenants branch on
     * the latest subscription status: `past_due` → `asaas_past_due`,
     * `suspended`/`canceled` → `asaas_suspended`, `trialing` →
     * `pending_manual` (no Asaas interaction has happened yet, nothing to
     * collect), anything else → `asaas_active`. Manual tenants keep the
     * Phase 2 `pending_manual`. The `Subscription.status` is read from the
     * org's latest subscription row, falling back to the global default
     * provider when no subscription exists yet.
     */
    private function resolvePaymentStatusForAudit(Organization $organization): string
    {
        $driver = $this->resolveDriver($organization);

        if ($driver !== 'asaas') {
            return 'pending_manual';
        }

        $status = Subscription::query()
            ->where('organization_id', $organization->id)
            ->latest('id')
            ->value('status');

        return match ($status) {
            'past_due' => 'asaas_past_due',
            'suspended', 'canceled' => 'asaas_suspended',
            'trialing' => 'pending_manual',
            default => 'asaas_active',
        };
    }

    /**
     * Return the driver string for the given organization. Reads the latest
     * subscription's `provider` column, falling back to
     * `config('billing.default_signup_provider')` when no subscription exists.
     */
    private function resolveDriver(Organization $organization): string
    {
        $driver = Subscription::query()
            ->where('organization_id', $organization->id)
            ->latest('id')
            ->value('provider');

        if ($driver === null || $driver === '') {
            $driver = (string) config('billing.default_signup_provider', 'manual');
        }

        return $driver;
    }

    /**
     * Build the `payment_method` section of the snapshot response. For Asaas
     * tenants, returns the full `provider: 'asaas'` shape with the document
     * masked, the next charge date/amount, and a `show_banner` flag. For
     * manual tenants (and orgs without a subscription), returns the collapsed
     * `provider: 'manual'` shape.
     *
     * @return array<string, mixed>
     */
    private function buildPaymentMethodSection(Organization $organization, ?Subscription $subscription): array
    {
        $driver = $this->resolveDriver($organization);

        if ($driver !== 'asaas') {
            return [
                'provider' => 'manual',
                'status' => 'manual',
            ];
        }

        $status = $this->mapSubscriptionStatusToPaymentMethod($subscription?->status);

        $nextChargeAt = null;
        $nextChargeCents = null;
        $showBanner = false;

        if ($subscription) {
            $showBanner = $this->shouldShowFailedPaymentBanner($subscription);

            $nextCharge = $subscription->current_period_end;

            if ($nextCharge !== null) {
                $nextChargeAt = $nextCharge->toIso8601String();
            }

            $nextChargeCents = $subscription->plan?->price_cents !== null
                ? (int) $subscription->plan->price_cents
                : null;
        }

        return [
            'provider' => 'asaas',
            'status' => $status,
            'document_masked' => $this->maskDocument($organization->billing_document),
            'next_charge_at' => $nextChargeAt,
            'next_charge_cents' => $nextChargeCents,
            'show_banner' => $showBanner,
        ];
    }

    /**
     * Map the local `Subscription.status` string to one of the four payment
     * method statuses the front-end understands. Defaults to `none` when the
     * status is not Asaas-meaningful.
     */
    private function mapSubscriptionStatusToPaymentMethod(?string $status): string
    {
        return match ($status) {
            'active' => 'active',
            'trialing' => 'awaiting_authorization',
            'past_due' => 'failed',
            'suspended' => 'suspended',
            'canceled' => 'suspended',
            default => 'none',
        };
    }

    /**
     * The failed-payment banner is shown when the subscription is `past_due`
     * and the most recent failure is within the 7-day retry window. After
     * the 7-day window the org transitions to `suspended` and the banner
     * disappears (replaced by the suspended state).
     */
    private function shouldShowFailedPaymentBanner(Subscription $subscription): bool
    {
        if ($subscription->status !== 'past_due') {
            return false;
        }

        $lastFailure = $subscription->last_payment_failure_at;

        if ($lastFailure === null) {
            return true;
        }

        return $lastFailure->gt(now()->subDays(7));
    }

    /**
     * Mask a CPF or CNPJ document, showing only the last two digits.
     *
     * CPF:  ***.123.456-**
     * CNPJ: **.123.456/7890-**
     */
    private function maskDocument(?string $document): ?string
    {
        if ($document === null || $document === '') {
            return null;
        }

        $digits = preg_replace('/\D/', '', $document);

        if (strlen($digits) === 11) {
            return '***.'.substr($digits, 3, 3).'.'.substr($digits, 6, 3).'-'.substr($digits, 9, 2);
        }

        if (strlen($digits) === 14) {
            return '**.'.substr($digits, 2, 3).'.'.substr($digits, 5, 3).'/'.substr($digits, 8, 4).'-'.substr($digits, 12, 2);
        }

        return str_repeat('*', strlen($document) - 2).substr($document, -2);
    }
}
