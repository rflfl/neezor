<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Models\User;
use App\Multitenancy\UserCurrentOrganizationFinder;
use App\Services\Billing\BillingProvider;
use App\Services\LegalService;
use App\Services\TenantManager;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $needsReconsent = false;
        $reconsentDeadline = null;

        if ($user) {
            $needsReconsent = LegalService::userNeedsReconsent($user);
            if ($needsReconsent) {
                $latestTerms = LegalService::latestConsent($user, 'terms');
                if ($latestTerms && $latestTerms->accepted_at) {
                    $reconsentDeadline = $latestTerms->accepted_at->addDays(7)->toIso8601String();
                }
            }
        }

        $tenant = TenantManager::getCurrentTenant();

        if (! $tenant && $user && ! $user->isSuperAdmin()) {
            $tenant = app(UserCurrentOrganizationFinder::class)->find($request);

            if ($tenant) {
                TenantManager::setCurrentTenant($tenant);
            }
        }

        $impersonation = null;
        $sessionData = session('impersonation');

        if ($sessionData) {
            $actor = User::find($sessionData['actor_id']);
            $targetUser = User::find($sessionData['target_user_id']);
            $org = Organization::find($sessionData['organization_id']);

            $impersonation = [
                'actor_id' => $sessionData['actor_id'],
                'actor_name' => $actor?->name ?? 'Unknown',
                'target_user_id' => $sessionData['target_user_id'],
                'target_user_name' => $targetUser?->name ?? 'Unknown',
                'target_user_email' => $targetUser?->email ?? '',
                'organization_id' => $sessionData['organization_id'],
                'organization_name' => $org?->name ?? 'Unknown',
                'reason' => $sessionData['reason'],
                'started_at' => $sessionData['started_at'],
            ];
        }

        $billing = null;
        if ($user !== null && $tenant !== null) {
            $subscription = app(BillingProvider::class)->getCurrentSubscription($tenant);

            $billing = [
                'snapshot_url' => '/api/billing/snapshot',
                'can_change' => $user->isAdmin($tenant->id),
                'subscription' => $subscription ? [
                    'status' => $subscription->status,
                    'cancel_at_period_end' => (bool) $subscription->cancel_at_period_end,
                    'plan_slug' => $subscription->plan?->slug,
                ] : null,
            ];
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'needs_reconsent' => $needsReconsent,
                    'reconsent_deadline' => $reconsentDeadline,
                    'role' => $user->getRoleForOrganization($tenant),
                    'organization_id' => $tenant?->id,
                    'is_super_admin' => $user->isSuperAdmin(),
                    'organizations' => $user->organizations()
                        ->select('organizations.id', 'organizations.name')
                        ->orderBy('organizations.name')
                        ->get(),
                ] : null,
                'organization' => $tenant ? [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                ] : null,
            ],
            'impersonation' => $impersonation,
            'billing' => $billing,
            'recaptcha' => [
                'site_key' => config('services.recaptcha.site_key'),
            ],
        ];
    }
}
