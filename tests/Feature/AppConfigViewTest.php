<?php

namespace Tests\Feature;

use App\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The view/{app}.config route, which the item form loads an app's config
 * fields from.
 */
class AppConfigViewTest extends TestCase
{
    use RefreshDatabase;

    /** Not in the apps list or the database, and with a letter outside ASCII, as a private app may be */
    private const APP = 'AppConfigViewTestЯ';

    private const APP_WITHOUT_VIEW = 'AppConfigViewTestPlain';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $files = [
            self::APP.'/config.blade.php' => 'the config of {{ "an app" }}',
            self::APP.'/livestats.blade.php' => 'other view',
            self::APP.'/'.self::APP.'.php' => 'other view',
            self::APP.'/sub/config.blade.php' => 'other view',
            self::APP_WITHOUT_VIEW.'/config.php' => 'other view',
            'config.blade.php' => 'other view',
        ];
        foreach ($files as $file => $content) {
            File::ensureDirectoryExists(dirname(app_path('SupportedApps/'.$file)));
            File::put(app_path('SupportedApps/'.$file), $content);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(app_path('SupportedApps/'.self::APP));
        File::deleteDirectory(app_path('SupportedApps/'.self::APP_WITHOUT_VIEW));
        File::delete(app_path('SupportedApps/config.blade.php'));

        parent::tearDown();
    }

    public function test_the_config_view_of_an_installed_app_is_shown(): void
    {
        $this->assertNull(Application::where('name', self::APP)->first());

        $response = $this->get('/view/'.rawurlencode(self::APP).'.config');

        $response->assertStatus(200);
        $response->assertSee('the config of an app');
    }

    public static function otherViews(): array
    {
        return [
            'the live stats view' => [self::APP.'.livestats'],
            'the class of the app' => [self::APP.'.'.self::APP],
            'a view in a folder of the app' => [self::APP.'.sub.config'],
            'a file that is not a view' => [self::APP_WITHOUT_VIEW.'.config'],
            'an app that is not installed' => ['AppConfigViewTestMissing.config'],
            'no app' => ['config'],
            'an empty app name' => ['.config'],
            'a parent folder' => ['..config'],
        ];
    }

    #[DataProvider('otherViews')]
    public function test_nothing_else_is_shown(string $view): void
    {
        $response = $this->get('/view/'.rawurlencode($view));

        $response->assertStatus(404);
        $response->assertDontSee('other view');
    }
}
