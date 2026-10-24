<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
class PrivatePayroll
{
    public function handle(Request $request, Closure $next)
    {
        try { $response = $next($request); }
        catch (ValidationException $e) {
            if ($request->expectsJson()) $response = response()->json(['message'=>'Payroll validation failed.','errors'=>$e->errors()],422);
            else $response = redirect()->back()->withErrors($e->errors()); // Do not flash salary inputs into session storage.
        }
        $response->headers->set('Cache-Control','private, no-store, max-age=0');
        $response->headers->set('Pragma','no-cache');
        $response->headers->set('X-Robots-Tag','noindex, nofollow');
        return $response;
    }
}
