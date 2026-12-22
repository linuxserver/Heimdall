<?php

namespace App\Http\Middleware;

use Symfony\Component\HttpFoundation\Response;
use App\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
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
        // Unnamed routes (the item form's config views) have no name to match.
        $route = (string) Route::currentRouteName();
        $current_user = User::currentUser();

        // Non admin users can't access users management
        if (str_is('users*', $route)) {
            if ($current_user->getId() !== 1) {
                return redirect()->route('dash');
            }
        }

        // Public access to frontpage
        if ($route === 'dash' || $route === 'tags.show') {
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
        return redirect()->route('user.select');
    }
}
