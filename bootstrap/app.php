<?php

use App\Helpers\UrlRedactor;
use App\Http\Middleware\SecurityHeaders;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withProviders([
        \Spatie\Html\HtmlServiceProvider::class,
    ])
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Whose password the login page asks for depends on the user picked, so
        // an ended session that opens or uses the user list gets the list, now
        // as a guest. Roles mode does not have it.
        $middleware->redirectGuestsTo(fn (Request $request) => route(
            $request->routeIs('user.*', 'logout') && ! config('app.auth_roles_enable') ? 'user.select' : 'login'
        ));

        // First, so that it also sees what the others answer with.
        $middleware->prepend(SecurityHeaders::class);

        $middleware->append(\Illuminate\Foundation\Http\Middleware\CheckForMaintenanceMode::class);

        $middleware->throttleApi('60,1');

        $middleware->replace(\Illuminate\Http\Middleware\TrustProxies::class, \App\Http\Middleware\TrustProxies::class);

        $middleware->trustHosts();
        $middleware->replace(\Illuminate\Http\Middleware\TrustHosts::class, \App\Http\Middleware\TrustHosts::class);

        // A session ended by one request is not brought back by another.
        $middleware->web(replace: [
            \Illuminate\Session\Middleware\StartSession::class => \App\Http\Middleware\StartSession::class,
        ]);

        // Changing a password ends that user's other sessions.
        $middleware->authenticateSessions();

        // The dashboard gate and the admin check run before throttling and
        // route-model binding: a refused request uses none of a throttle's
        // quota, and gets 403 whether or not the id it names exists.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\ThrottleRequests::class,
            prepend: \App\Http\Middleware\CheckAllowed::class,
        );
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\ThrottleRequests::class,
            prepend: \App\Http\Middleware\RequireAdminRole::class,
        );
        // An ended session is refused before either of them looks at it.
        $middleware->prependToPriorityList(
            before: \App\Http\Middleware\CheckAllowed::class,
            prepend: \Illuminate\Session\Middleware\AuthenticateSession::class,
        );

        $middleware->alias([
            'admin' => \App\Http\Middleware\RequireAdminRole::class,
            'allowed' => \App\Http\Middleware\CheckAllowed::class,
            'bindings' => \Illuminate\Routing\Middleware\SubstituteBindings::class,
            'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Not kept in the session to fill in the item form after a failed save
        $exceptions->dontFlash('config.password');

        // Middleware does not run when starting up fails, as it does without a
        // usable database, so the error page gets its headers here.
        $exceptions->respond(fn (Response $response) => SecurityHeaders::addTo($response));

        // The message of a failed request has its whole URL, and with it the
        // API key of many apps.
        $exceptions->report(function (GuzzleException|MalformedUriException $e) {
            Log::error('Outbound request failed: '.UrlRedactor::message($e), ['exception' => $e::class]);

            return false;
        });
    })->create();

$app->singleton(\Illuminate\Foundation\PackageManifest::class, fn () => new \App\Services\PackageManifest(
    new \Illuminate\Filesystem\Filesystem,
    $app->basePath(),
    $app->getCachedPackagesPath()
));

return $app;
