<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class PrivatePayroll
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        // Laravel's routing pipeline renders validation exceptions before returning here.
        // Remove flashed inputs before the outer session middleware persists the session.
        if ($request->hasSession()) $request->session()->forget('_old_input');
        $response->headers->set('Cache-Control','private, no-store, max-age=0');
        $response->headers->set('Pragma','no-cache');
        $response->headers->set('X-Robots-Tag','noindex, nofollow');
        return $response;
    }
}
