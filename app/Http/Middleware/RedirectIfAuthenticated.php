<?php

namespace App\Http\Middleware;

use Symfony\Component\HttpFoundation\Response;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RedirectIfAuthenticated
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, string $guard = null): Response
    {
        if (Auth::guard($guard)->check()) {
            $response = redirect()->intended();

            // The address was saved as Heimdall saw the request. FORCE_HTTPS
            // counts for links only, so behind a proxy that is not trusted it
            // is still http://.
            if (str_starts_with(url(''), 'https://')) {
                $response->setTargetUrl(preg_replace('~^http://~i', 'https://', $response->getTargetUrl()));
            }

            return $response;
        }

        return $next($request);
    }
}
