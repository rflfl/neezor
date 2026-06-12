<?php

namespace App\Http\Middleware;

use App\Multitenancy\SubdomainUrlBuilder;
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
        $subdomainUrl = app(SubdomainUrlBuilder::class)
            ->buildFor($tenant, $request, '/');

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'needs_reconsent' => $needsReconsent,
                    'reconsent_deadline' => $reconsentDeadline,
                    'role' => $user->getRoleForOrganization($tenant),
                    'organization_id' => $tenant?->id,
                ] : null,
                'organization' => $tenant ? [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'subdomain_url' => $subdomainUrl,
                ] : null,
            ],
        ];
    }
}
