<?php

namespace App\Providers;

use App\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * This namespace is applied to your controller routes.
     *
     * In addition, it is set as the URL generator's root namespace.
     *
     * REMOVED WITH LARAVEL 8 UPGRADE
     */

    /**
     * Define your route model bindings, pattern filters, etc.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        parent::boot();
    }

    /**
     * The named limits of routes that send a request to another server.
     *
     * They count per current user, never per address: a client behind a
     * trusted proxy range can name any address in X-Forwarded-For.
     */
    private function configureRateLimiting(): void
    {
        $perCurrentUser = fn (int $perMinute) => fn () => Limit::perMinute($perMinute)
            ->by(User::currentUser()->getKey());

        RateLimiter::for('websitelookup', $perCurrentUser(10));

        // The search box waits 300 ms for the next letter before it asks, so
        // someone who never stops typing asks 200 times a minute.
        RateLimiter::for('autocomplete', $perCurrentUser(300));
    }

    /**
     * Define the routes for the application.
     */
    public function map(): void
    {
        $this->mapApiRoutes();

        $this->mapWebRoutes();

        //
    }

    /**
     * Define the "web" routes for the application.
     *
     * These routes all receive session state, CSRF protection, etc.
     */
    protected function mapWebRoutes(): void
    {
        Route::middleware('web')
             ->group(base_path('routes/web.php'));
    }

    /**
     * Define the "api" routes for the application.
     *
     * These routes are typically stateless.
     */
    protected function mapApiRoutes(): void
    {
        Route::prefix('api')
             ->middleware('api')
             ->group(base_path('routes/api.php'));
    }
}
