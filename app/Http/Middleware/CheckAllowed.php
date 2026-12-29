<?php

namespace App\Http\Middleware;

use Symfony\Component\HttpFoundation\Response;
use App\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Session;

class CheckAllowed
{
    /**
     * Handle an incoming request.
     *
     * @throws AuthenticationException
     */
    public function handle(Request $request, Closure $next): Response
    {
        $current_user = User::currentUser();

        // Non admin users can't access users management
        if ($request->routeIs('users*')) {
            if ($current_user->getId() !== 1) {
                return redirect()->route('dash');
            }
        }

        // Public access to frontpage and its search box
        if ($request->routeIs('dash', 'tags.show', 'search', 'search.autocomplete')) {
            if ((bool)$current_user->public_front === true) {
                return $next($request);
            }
        }

        // Continue with a passwordless user, or one the visitor is logged in as
        if ($current_user->isOpenToVisitor()) {
            return $next($request);
        }

        // Redirect to login
        Auth::authenticate();

        // Logged in as another user than the session says, as when a remember
        // cookie outlives the session. Roles mode has no user list to ask with.
        if (config('app.auth_roles_enable')) {
            Auth::user()->makeCurrent();

            return redirect()->route('dash');
        }

        return redirect()->route('user.select');
    }
}
