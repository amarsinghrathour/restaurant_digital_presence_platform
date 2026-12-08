<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateSchedulerTrigger
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expectedKey = (string) config('scheduler.trigger_key');

        abort_if(strlen($expectedKey) < 64, 503, 'Scheduler trigger is not configured.');
        abort_unless($request->isSecure(), 403, 'HTTPS is required.');

        $providedKey = (string) $request->bearerToken();
        abort_unless(hash_equals($expectedKey, $providedKey), 401, 'Unauthenticated.');

        return $next($request);
    }
}
