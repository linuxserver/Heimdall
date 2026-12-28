<?php

namespace App\Providers;

use App\Application;
use App\Jobs\ProcessApps;
use App\Jobs\UpdateApps;
use App\Setting;
use App\User;
use Barryvdh\LaravelIdeHelper\IdeHelperServiceProvider;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use App\Services\CustomFormBuilder;
use App\Services\LoginAttempts;
use Spatie\Html\Html;
use Symfony\Component\HttpFoundation\ServerBag;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (! class_exists('ZipArchive')) {
            die('You are missing php-zip');
        }

        $this->createEnvFile();

        $this->setupDatabase();

        // Check the link itself; the Docker image doesn't ship storage/app/public/.gitignore.
        if (! file_exists(public_path('storage'))) {
            Artisan::call('storage:link');
            \Session::put('current_user', null);
        }

        $applications = Application::all();

        if ($applications->count() <= 0) {
            ProcessApps::dispatch();
        }

        // Keep the default for a stored value that cannot be a language, as
        // setLocale() throws on some of those and nothing would load.
        $lang = (string) Setting::fetch('language');
        if (preg_match('/^[\w-]+$/D', $lang)) {
            \App::setLocale($lang);
        }

        // AuthenticateSession ends a session whose stored password hash is no
        // longer the user's. The guard stores none for a user without a
        // password, and the middleware would then take on whichever hash it
        // finds later, so record what the password was at every login.
        Event::listen(function (Login $event) {
            session()->put(
                'password_hash_'.$event->guard,
                \Auth::guard($event->guard)->hashPasswordForCookie($event->user->getAuthPassword())
            );
        });

        // User specific settings need to go here as session isn't available at this point in the app
        view()->composer('*', function ($view) {
            if (! \Auth::check()) {
                // Symfony parses the Basic header (and Apache's REDIRECT_ copy),
                // ignoring other schemes and keeping colons in the password. It
                // would also take a client's own Php-Auth-User/Php-Auth-Pw
                // headers as the credentials, so those are dropped first.
                $server = Arr::except(
                    request()->server->all(),
                    ['HTTP_PHP_AUTH_USER', 'HTTP_PHP_AUTH_PW']
                );
                $auth = (new ServerBag($server))->getHeaders();
                $basicUser = (string) ($auth['PHP_AUTH_USER'] ?? '');
                $basicPassword = (string) ($auth['PHP_AUTH_PW'] ?? '');
                if ($basicUser !== '' && $basicPassword !== '') {
                    $this->attemptBasicAuth($basicUser, $basicPassword);
                } elseif (! $this->hasBasicHeader($server) && ! empty($server['REMOTE_USER'])) {
                    $user = User::where('username', $server['REMOTE_USER'])->first();
                    if ($user) {
                        \Auth::login($user, true);
                        session(['current_user' => $user]);
                    }
                }
            }

            $alt_bg = '';
            $trianglify = 'false';
            $trianglify_seed = null;
            if (Setting::fetch('trianglify')) {
                $trianglify = 'true';
                $trianglify_seed = Setting::fetch('trianglify_seed');
            } elseif ($bg_image = Setting::fetch('background_image')) {
                $alt_bg = ' style="background-image: url(storage/'.$bg_image.')"';
            }

            $allusers = User::all();
            $current_user = User::currentUser();

            $view->with('alt_bg', $alt_bg);
            $view->with('trianglify', $trianglify);
            $view->with('trianglify_seed', $trianglify_seed);
            $view->with('allusers', $allusers);
            $view->with('current_user', $current_user);
            // Anything that reaches Heimdall without passing through the
            // proxy arrives with no roles header: a container healthcheck,
            // a probe on the published port, a proxy that is not set up
            // yet. adminControlsEnabled() treats that as holding no roles,
            // which fails closed.
            //
            // Someone who sees a public dashboard without having logged in
            // gets no admin controls either, as they all lead to the login
            // page. That page keeps them: its home button leads back.
            $auth_page = Route::is('login', 'register', 'password.*');
            $view->with('auth_page', $auth_page);
            $view->with(
                'enable_auth_admin_controls',
                adminControlsEnabled() && ($auth_page || $current_user?->isOpenToVisitor())
            );
        });

        $this->app['view']->addNamespace('SupportedApps', app_path('SupportedApps'));

        if (env('FORCE_HTTPS') === true) {
            \URL::forceScheme('https');
        }

        if (env('APP_URL') != 'http://localhost') {
            \URL::forceRootUrl(env('APP_URL'));
        }
    }

    /**
     * Whether the client sent a Basic Authorization header, readable or not.
     *
     * nginx takes $remote_user from that header without checking a password,
     * and many setups pass it on as REMOTE_USER. So REMOTE_USER only counts as
     * a login made by the web server when there is no such header.
     *
     * A server may also keep the header to itself and pass on PHP_AUTH_USER and
     * PHP_AUTH_PW, which can be empty without one. PHP_AUTH_USER alone says
     * nothing: Apache's PHP module fills it in for any login Apache has made.
     */
    private function hasBasicHeader(array $server): bool
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            if (preg_match('/^\s*basic\b/i', (string) ($server[$key] ?? ''))) {
                return true;
            }
        }

        return ($server['PHP_AUTH_USER'] ?? '') !== '' && isset($server['PHP_AUTH_PW']);
    }

    /**
     * Log in with HTTP Basic credentials, within the LoginAttempts budget.
     *
     * The view composer runs for every rendered view, so without a limit any
     * page would accept unlimited password guesses. The key is the resolved
     * user, which also covers spellings MySQL treats as equal (trailing
     * spaces). Anyone can use up a user's Basic attempts for a minute, and
     * the login form's separate per-user counter just as easily.
     */
    private function attemptBasicAuth(string $username, string $password): void
    {
        // A page renders several views; try the credentials once per request
        // so a single wrong guess is not counted once per view.
        $request = request();
        if ($request->attributes->get('heimdall.basic_auth_attempted')) {
            return;
        }
        $request->attributes->set('heimdall.basic_auth_attempted', true);

        $user = User::where('username', $username)->first();
        if (! $user) {
            return;
        }

        $throttleKey = 'basic-auth|'.$user->getKey();
        if (! LoginAttempts::allow($throttleKey)) {
            return;
        }

        if (\Auth::attempt(['username' => $username, 'password' => $password], true)) {
            LoginAttempts::clear($throttleKey);
            session(['current_user' => \Auth::user()]);
        }
    }

    /**
     * Generate app key if missing and .env exists
     */
    public function genKey(): void
    {
        if (is_file(base_path('.env'))) {
            if (empty(env('APP_KEY'))) {
                Artisan::call('key:generate', ['--force' => true, '--no-interaction' => true]);
            }
        }
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The framework only adds these paths once providers have booted, but
        // an Artisan::call() in boot() loads the console commands before
        // then, which dropped register:app (#1606). Add them up front.
        if ($this->app->runningInConsole()) {
            $this->app->make(ConsoleKernel::class)
                ->addCommandPaths([app_path('Console/Commands')])
                ->addCommandRoutePaths([base_path('routes/console.php')]);
        }

        if ($this->app->isLocal()) {
            $this->app->register(IdeHelperServiceProvider::class);
        }

        $this->app->singleton('custom-form', function ($app) {
            return new CustomFormBuilder($app->make(Html::class));
        });

        $this->app->singleton('settings', function () {
            return new Setting();
        });
    }

    /**
     * Check if database needs an update or do first time database setup
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function setupDatabase(): void
    {
        $db_type = config()->get('database.default');

        if ($db_type == 'sqlite') {
            $db_file = config()->get('database.connections.sqlite.database');
            Log::debug('SQLite Database Path: ' . $db_file);
            // Do not create a file for the in-memory database identifier.
            if ($db_file !== ':memory:' && ! is_file($db_file)) {
                touch($db_file);
            }
        }

        if ($this->needsDBUpdate()) {
            Artisan::call('migrate', ['--path' => 'database/migrations', '--force' => true, '--seed' => true]);
            ProcessApps::dispatchSync();
            $this->updateApps();
        }
    }

    public function createEnvFile(): void
    {
        if (!is_file(base_path('.env'))) {
            copy(base_path('.env.example'), base_path('.env'));
        }

        $this->genKey();
    }

    private function needsDBUpdate(): bool
    {
        if (!Schema::hasTable('settings')) {
            return true;
        }

        $db_version = Setting::_fetch('version');
        $app_version = config('app.version');

        return version_compare($app_version, $db_version) === 1;
    }

    private function updateApps(): void
    {
        // This lock ensures that the job is not invoked multiple times.
        // In 5 minutes all app updates should be finished.
        $lock = Cache::lock('updateApps', 5*60);

        if ($lock->get()) {
            UpdateApps::dispatchAfterResponse();
        }
    }
}
