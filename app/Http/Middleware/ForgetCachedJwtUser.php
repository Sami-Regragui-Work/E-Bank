<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Tymon\JWTAuth\JWT;
use Tymon\JWTAuth\JWTAuth;

/**
 * Authenticate every API request from its own bearer token.
 *
 * The JWT guard and the tymon.jwt singletons cache the resolved user and
 * token on the instance. That is invisible under PHP-FPM (fresh app per
 * request), but in a long-lived process — feature tests issuing several
 * requests, or Octane — the cached identity would leak into the next
 * request: a request with no token, or another user's token, would still
 * act as the previously authenticated user. Clearing the guard and token
 * caches at the start of each API request (before auth:api runs) forces
 * the guard to parse and validate this request's token.
 */
class ForgetCachedJwtUser
{
    public function __construct(
        private JWT $jwt,
        private JWTAuth $jwtAuth,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        Auth::forgetGuards();
        $this->jwt->unsetToken();
        $this->jwtAuth->unsetToken();

        return $next($request);
    }
}
