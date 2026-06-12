<?php

namespace App\Http\Responses;

use App\Multitenancy\SubdomainUrlBuilder;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;

class RegisterResponse implements RegisterResponseContract
{
    public function __construct(
        protected SubdomainUrlBuilder $urlBuilder,
    ) {}

    /**
     * Build the post-registration redirect. CreateNewUser sets
     * TenantManager::setCurrentTenant() before Fortify dispatches the
     * response, so we can read the freshly-created organization's slug
     * and bounce the user to their own subdomain in production.
     *
     * In local dev (APP_PARENT_DOMAIN empty) we fall back to the
     * default Fortify redirect (config('fortify.home')).
     */
    public function toResponse($request)
    {
        $subdomainUrl = $this->urlBuilder->buildForCurrent(
            $request,
            (string) config('fortify.home', '/dashboard')
        );

        if ($subdomainUrl) {
            return redirect()->away($subdomainUrl);
        }

        return redirect(config('fortify.home'));
    }
}
