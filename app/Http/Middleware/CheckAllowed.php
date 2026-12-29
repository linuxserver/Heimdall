<?php

namespace App\Http\Middleware;

use Symfony\Component\HttpFoundation\Response;
use App\Services\ServerLogin;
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
        // Before anything asks for the current user, so that the whole page is
        // that of the user logged in. Not for scripts, as a proxy's own password
        // would count as a wrong guess with every update of the live stats.
        if (! $request->expectsJson()) {
            ServerLogin::attempt($request);
        }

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
        // cookie outlives the session. A search goes on as the user logged in,
        // as the list would lose the query of a browser's search box. So does
        // everything in roles mode, which has no user list to ask with.
        if (config('app.auth_roles_enable') || $request->routeIs('search', 'search.autocomplete')) {
            Auth::user()->makeCurrent();
            // Unless that user has just been deleted: this would repeat forever
            throw_unless(User::currentUser()->is(Auth::user()), AuthenticationException::class);

            return $this->handle($request, $next);
        }

        // A script cannot use the list, and would take it for a success
        throw_if($request->expectsJson(), AuthenticationException::class);

        return redirect()->route('user.select');
    }
}
