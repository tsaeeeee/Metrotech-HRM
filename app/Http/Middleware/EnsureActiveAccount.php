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
        abort_unless($user && $user->is_active, 403);

        if ($user->employee()->where('is_active', false)->exists()) {
            abort(403, 'The employee profile is inactive.');
        }

        return $next($request);
    }
}
