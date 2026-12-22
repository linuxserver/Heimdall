<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reject the request unless the visitor may use the admin controls.
 *
 * With roles mode off this lets everything through, so it only bites when
 * AUTH_ROLES_ENABLE is set and the roles header lacks AUTH_ROLES_ADMIN. A
 * missing header holds no roles and is rejected too. Register it after
 * "allowed" so a visitor who still has to log in is sent to the login page.
 */
class RequireAdminRole
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(adminControlsEnabled($request), Response::HTTP_FORBIDDEN);

        return $next($request);
    }
}
