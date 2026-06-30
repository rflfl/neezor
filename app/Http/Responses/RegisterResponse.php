<?php

namespace App\Http\Responses;

use App\Multitenancy\SubdomainUrlBuilder;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Symfony\Component\HttpFoundation\RedirectResponse;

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
     *
     * Response shape: explicitly return a 409 with X-Inertia-Location
     * for Inertia requests so the client performs a full
     * window.location navigation. Otherwise the Inertia client follows
     * the 302 via XHR and may end up on the wrong host (subdomain
     * without the session cookie yet) and bounce back to the login
     * page.
     */
    public function toResponse($request)
    {
        $subdomainUrl = $this->urlBuilder->buildForCurrent(
            $request,
            (string) config('fortify.home', '/dashboard')
        );

        $url = $subdomainUrl ?: (string) config('fortify.home', '/dashboard');

        if ($request->header('X-Inertia')) {
            return response('', 409, ['X-Inertia-Location' => $url]);
        }

        return new RedirectResponse($url);
    }
}
