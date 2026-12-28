<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        // Query current account state, not a potentially stale authenticated model.
        abort_unless($user && \App\Models\User::query()->whereKey($user->id)->where('is_active', true)->exists(), 403);

        if ($user->employee()->where('is_active', false)->exists()) {
            abort(403, 'The employee profile is inactive.');
        }

        $response=$next($request);
        if ($request->routeIs('calendar.*','dashboard.*','access.passwords*','my.profile','face.*','attendance.*')) {
            $response->headers->set('Cache-Control','private, no-store, max-age=0');
            $response->headers->set('Referrer-Policy','no-referrer');
        }
        return $response;
    }
}

