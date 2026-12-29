<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Headers for every response. One that sets its own value keeps it.
 *
 * There is deliberately no header against being framed: Heimdall is often
 * shown inside another dashboard.
 */
class SecurityHeaders
{
    private const HEADERS = [
        // A browser goes by the content type, not by what the content looks like
        'X-Content-Type-Options' => 'nosniff',
        // The addresses of this dashboard are not passed on to other sites
        'Referrer-Policy' => 'same-origin',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        return self::addTo($next($request));
    }

    public static function addTo(Response $response): Response
    {
        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
