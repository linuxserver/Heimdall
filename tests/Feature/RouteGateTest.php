<?php

namespace Tests\Feature;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Every route is either on the public list below or carries both the
 * dashboard gate ("allowed") and the admin role check ("admin"). A route
 * added outside the admin group in routes/web.php fails here until it is
 * gated or deliberately listed as public.
 */
class RouteGateTest extends TestCase
{
    /**
     * Routes outside the admin group, as "METHODS uri" => the gates each
     * one does carry.
     */
    private const PUBLIC_ROUTES = [
        // Every role, scoped to the visitor's roles in roles mode.
        'GET|HEAD /' => ['allowed'],
        'GET|HEAD get_stats/{id}' => ['allowed'],
        'GET|HEAD search/items' => ['allowed'],
        'GET|HEAD tags/{tag}' => ['allowed'],
        'GET|HEAD tag/{slug}' => ['allowed'],

        // Logging in and picking a user.
        'GET|HEAD userselect' => [],
        'GET|HEAD userselect/{user}' => [],
        'GET|HEAD autologin/{uuid}' => [],
        'GET|HEAD login' => [],
        'POST login' => [],
        'POST logout' => [],
        'GET|HEAD password/reset' => [],
        'POST password/email' => [],
        'GET|HEAD password/reset/{token}' => [],
        'POST password/reset' => [],
        'GET|HEAD home' => [],

        // Search providers and app metadata, no stored items.
        'GET|HEAD search' => [],
        'GET|HEAD search/autocomplete' => [],
        'GET|HEAD single/{appid}' => [],
        'GET|HEAD titlecolour' => [],

        // Health checks.
        'GET|HEAD health' => [],
        'GET|HEAD up' => [],
    ];

    /**
     * Routes the framework and packages register, with their own checks.
     */
    private const VENDOR_ROUTE_PREFIXES = [
        '_ignition/',
        'broadcasting/',
    ];

    private const GATES = ['allowed', 'admin'];

    private static function key(RoutingRoute $route): string
    {
        return implode('|', $route->methods()).' '.$route->uri();
    }

    /**
     * @return array<string, RoutingRoute>
     */
    private function appRoutes(): array
    {
        $routes = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! $this->isVendorRoute($route)) {
                $routes[self::key($route)] = $route;
            }
        }

        return $routes;
    }

    private function isVendorRoute(RoutingRoute $route): bool
    {
        foreach (self::VENDOR_ROUTE_PREFIXES as $prefix) {
            if (str_starts_with($route->uri(), $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function gatesOf(RoutingRoute $route): array
    {
        $middleware = array_filter($route->gatherMiddleware(), 'is_string');

        return array_values(array_intersect(self::GATES, $middleware));
    }

    public function test_every_route_is_public_by_name_or_admin_gated(): void
    {
        $ungated = [];
        foreach ($this->appRoutes() as $key => $route) {
            $expected = self::PUBLIC_ROUTES[$key] ?? self::GATES;
            if ($this->gatesOf($route) !== $expected) {
                $ungated[] = $key.' has ['.implode(', ', $this->gatesOf($route)).'], expected ['.implode(', ', $expected).']';
            }
        }

        $this->assertSame([], $ungated);
    }

    public function test_every_public_route_is_still_registered(): void
    {
        $this->assertSame([], array_values(array_diff(array_keys(self::PUBLIC_ROUTES), array_keys($this->appRoutes()))));
    }
}
