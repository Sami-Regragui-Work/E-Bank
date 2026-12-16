<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forget cached guards at the start of each API request so authentication is
 * always resolved from this request's own Sanctum bearer token (matters in
 * tests and long-running servers, where a previous user could leak across
 * requests). Class name kept from the earlier token setup.
 */
class ForgetCachedJwtUser
{
    public function handle(Request $request, Closure $next): Response
    {
        Auth::forgetGuards();

        return $next($request);
    }
}
