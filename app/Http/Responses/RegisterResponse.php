<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Symfony\Component\HttpFoundation\RedirectResponse;

class RegisterResponse implements RegisterResponseContract
{
    /**
     * Build the post-registration redirect. There is a single
     * application host now, so a plain redirect to config('fortify.home')
     * is enough — no cross-host navigation dance.
     */
    public function toResponse($request)
    {
        return new RedirectResponse((string) config('fortify.home', '/dashboard'));
    }
}
