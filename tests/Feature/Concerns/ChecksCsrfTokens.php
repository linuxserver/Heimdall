<?php

namespace Tests\Feature\Concerns;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/**
 * Laravel's request-forgery middleware lets everything through while unit
 * tests run. This swaps in a copy that checks the token as it would in
 * production.
 */
trait ChecksCsrfTokens
{
    protected function checkCsrfTokens(): void
    {
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }
}
