<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picking a user is not there in roles mode (AUTH_ROLES_ENABLE), where the
 * reverse proxy says who the visitor is.
 */
class RolesModeOff
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(config('app.auth_roles_enable'), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
