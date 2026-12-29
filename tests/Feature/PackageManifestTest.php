<?php

namespace Tests\Feature;

use Illuminate\Foundation\PackageManifest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class PackageManifestTest extends TestCase
{
    use RefreshDatabase;

    /**
     * An install that .env.example set up, with APP_DEBUG turned on.
     */
    private function debugLocally(): void
    {
        $this->app['env'] = 'local';
        config(['app.debug' => true]);
    }

    #[TestWith(['GET', 'health-check'])]
    #[TestWith(['POST', 'execute-solution'])]
    #[TestWith(['POST', 'update-config'])]
    public function test_debug_mode_adds_no_routes(string $method, string $route): void
    {
        $this->debugLocally();

        $this->json($method, '/_ignition/'.$route)->assertNotFound();
    }

    public function test_debug_mode_shows_the_details_of_an_error(): void
    {
        $this->debugLocally();
        Route::get('failing-page', fn () => throw new RuntimeException('The reason it failed'));

        $this->get('/failing-page')->assertInternalServerError()->assertSee('The reason it failed');
    }

    public function test_an_error_has_no_details_outside_debug_mode(): void
    {
        config(['app.debug' => false]);
        Route::get('failing-page', fn () => throw new RuntimeException('The reason it failed'));

        $this->get('/failing-page')->assertInternalServerError()->assertDontSee('The reason it failed');
    }

    /**
     * An install that is updated in place keeps the list of packages that an
     * earlier version has written.
     */
    public function test_a_list_from_an_earlier_version_loads_no_debug_tool(): void
    {
        $manifest = $this->app->make(PackageManifest::class);
        $manifest->manifest = null;
        $manifest->manifestPath = tempnam(sys_get_temp_dir(), 'packages');
        file_put_contents($manifest->manifestPath, '<?php return '.var_export([
            'spatie/laravel-html' => [
                'providers' => ['Spatie\Html\HtmlServiceProvider'],
                'aliases' => ['Html' => 'Spatie\Html\Facades\Html'],
            ],
            'spatie/laravel-ignition' => [
                'providers' => ['Spatie\LaravelIgnition\IgnitionServiceProvider'],
                'aliases' => ['Flare' => 'Spatie\LaravelIgnition\Facades\Flare'],
            ],
        ], true).';');

        try {
            $this->assertSame(['Spatie\Html\HtmlServiceProvider'], $manifest->providers());
            $this->assertSame(['Html' => 'Spatie\Html\Facades\Html'], $manifest->aliases());
        } finally {
            unlink($manifest->manifestPath);
        }
    }
}
