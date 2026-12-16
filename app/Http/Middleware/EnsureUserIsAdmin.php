<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    /**
     * Only users flagged is_admin may pass. Runs after auth:api.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('api');

        if ($user === null) {
            return response()->json([
                'message' => 'Unauthenticated.',
                'error_code' => 'UNAUTHENTICATED',
            ], 401);
        }

        if (!$user->is_admin) {
            return response()->json([
                'message' => 'You are not authorized to perform this action.',
                'error_code' => 'UNAUTHORIZED_ACCESS',
            ], 403);
        }

        return $next($request);
    }
}
