<?php

namespace App\Http\Responses;

use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\RedirectResponse;

class LoginResponse implements LoginResponseContract
{
    /**
     * Build the post-login redirect. Super admins go to the admin
     * console; everyone else goes to their intended URL or
     * config('fortify.home'). There is a single application host now,
     * so a plain redirect is enough — no cross-host navigation dance.
     */
    public function toResponse($request)
    {
        $user = $request->user();

        if ($user && $user->isSuperAdmin()) {
            return new RedirectResponse('/admin');
        }

        return new RedirectResponse($this->intendedPath($request));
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
