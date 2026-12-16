<?php

namespace App\Providers;

use App\Application;
use App\Jobs\ProcessApps;
use App\Jobs\UpdateApps;
use App\Setting;
use App\User;
use Barryvdh\LaravelIdeHelper\IdeHelperServiceProvider;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use App\Services\CustomFormBuilder;
use Spatie\Html\Html;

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

        $lang = Setting::fetch('language');
        \App::setLocale($lang);

        // User specific settings need to go here as session isn't available at this point in the app
        view()->composer('*', function ($view) {
            // Only a Basic header carries credentials; anything else (a Bearer
            // token, say) is ignored. Split at the first colon only, as RFC 7617
            // allows colons in the password.
            $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
            if (stripos($authorization, 'Basic ') === 0) {
                $decoded = base64_decode(trim(substr($authorization, 6)));
                if ($decoded !== false && str_contains($decoded, ':')) {
                    [$_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']] = explode(':', $decoded, 2);
                }
            }
            if (! \Auth::check()) {
                if (isset($_SERVER['PHP_AUTH_USER']) && isset($_SERVER['PHP_AUTH_PW'])
                        && ! empty($_SERVER['PHP_AUTH_USER']) && ! empty($_SERVER['PHP_AUTH_PW'])) {
                    $this->attemptBasicAuth($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']);
                } elseif (isset($_SERVER['REMOTE_USER']) && ! empty($_SERVER['REMOTE_USER'])) {
                    $user = User::where('username', $_SERVER['REMOTE_USER'])->first();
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
            if (config('app.auth_roles_enable')) {
                // Anything that reaches Heimdall without passing through the
                // proxy arrives with no roles header: a container healthcheck,
                // a probe on the published port, a proxy that is not set up
                // yet. Reading the key unguarded turns each of those into a
                // 500 for the whole view. Treat it as holding no roles, which
                // fails closed on the admin check below.
                $roles = $_SERVER[config('app.auth_roles_http_header')] ?? '';
                $view->with(
                    'enable_auth_admin_controls',
                    in_array(config('app.auth_roles_admin'), explode(config('app.auth_roles_delimiter'), $roles))
                );
            } else {
                $view->with('enable_auth_admin_controls', true);
            }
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
     * Log in with HTTP Basic credentials, allowing 5 attempts per user per minute.
     *
     * The view composer runs for every rendered view, so without a limit any
     * page would accept unlimited password guesses.
     *
     * The budget is per user, not per IP: the default trusted proxies cover the
     * private ranges a Docker port mapping puts every client in, so the client
     * IP comes from X-Forwarded-For and an attacker could claim a new one on
     * each guess. Keying on the user the name resolves to also stops spellings
     * the database treats as equal (MySQL ignores trailing spaces) from getting
     * separate budgets. The cost is that anyone can use up a user's Basic
     * attempts for a minute; the login form has its own counter and is not
     * affected.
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

        // Count the attempt before checking the password. Checking first would
        // let simultaneous requests all pass the limit while bcrypt runs.
        $throttleKey = 'basic-auth|'.$user->getKey();
        if (RateLimiter::hit($throttleKey, 60) > 5) {
            return;
        }

        if (\Auth::attempt(['username' => $username, 'password' => $password], true)) {
            RateLimiter::clear($throttleKey);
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
