<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AbsoluteSessionTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        $absoluteTimeout = config('session.absolute_timeout');

        if ($absoluteTimeout && $request->user()) {
            $sessionStarted = session('session_started_at');

            if (! $sessionStarted) {
                session(['session_started_at' => now()->timestamp]);
            } elseif (now()->timestamp - $sessionStarted > $absoluteTimeout * 60) {
                auth()->logout();
                session()->invalidate();
                session()->regenerateToken();

                return redirect('/login')->with('message', 'Sua sessão expirou. Faça login novamente.');
            }
        }

        return $next($request);
    }
}
