<?php

namespace App\Http\Responses;

use App\Multitenancy\SubdomainUrlBuilder;
use App\Services\TenantManager;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    public function __construct(
        protected SubdomainUrlBuilder $urlBuilder,
    ) {}

    /**
     * Build the post-login redirect. In multi-tenant subdomain mode
     * (APP_PARENT_DOMAIN set), send the user to "https://{slug}.{parent}"
     * so the browser switches to the tenant's own host. Otherwise
     * behave like the default Fortify response and use the intended
     * URL or config('fortify.home').
     */
    public function toResponse($request)
    {
        $subdomainUrl = $this->urlBuilder->buildForCurrent(
            $request,
            $this->intendedPath($request)
        );

        if ($subdomainUrl) {
            return redirect()->away($subdomainUrl);
        }

        return redirect()->intended(config('fortify.home'));
    }

    protected function intendedPath(Request $request): string
    {
        $intended = $request->session()->get('url.intended');

        if (is_string($intended) && $intended !== '') {
            $path = parse_url($intended, PHP_URL_PATH) ?: '/';
            $query = parse_url($intended, PHP_URL_QUERY);

            return $query ? "{$path}?{$query}" : $path;
        }

        return (string) config('fortify.home', '/dashboard');
    }
}
