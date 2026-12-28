<?php

namespace Tests\Feature;

use App\Application;
use App\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Fixture app that records the config its connection test was given.
 */
class StoredPasswordApp
{
    public static ?object $tested = null;

    public $config;

    public function test()
    {
        self::$tested = $this->config;
    }
}

/**
 * A stored password never goes back to the item form.
 */
class StoredPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'hunter2';

    private const APP = 'Stored Password App';

    private const OTHER_APP = 'Stored Password Other App';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        // Nothing here should reach the network or the apps list job
        Bus::fake();
        Http::fake();
        StoredPasswordApp::$tested = null;

        foreach ([self::APP, self::OTHER_APP] as $name) {
            $app = new Application;
            $app->appid = $this->appId($name);
            $app->name = $name;
            $app->sha = $app->appid;
            $app->icon = 'stored-password-test.png';
            $app->enhanced = true;
            $app->save();

            $class = Application::classFromName($name);
            if (! class_exists($class, false)) {
                class_alias(StoredPasswordApp::class, $class);
            }
            // With its folder in place the app is not downloaded
            File::ensureDirectoryExists($this->appFolder($name));
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->appFolder(self::APP));
        File::deleteDirectory($this->appFolder(self::OTHER_APP));

        parent::tearDown();
    }

    /**
     * Helpers
     */

    private function appId(string $name): string
    {
        return str_slug($name);
    }

    private function appFolder(string $name): string
    {
        return app_path('SupportedApps/'.className($name));
    }

    private function addItem(
        string $url = 'http://nas:8080',
        ?string $override = null,
        array $attributes = [],
        array $config = ['password' => self::PASSWORD]
    ): Item {
        return Item::factory()->create($attributes + [
            'url' => $url,
            'appid' => $this->appId(self::APP),
            'class' => Application::classFromName(self::APP),
            'description' => json_encode(['enabled' => '1', 'override_url' => $override, 'username' => 'me'] + $config),
        ]);
    }

    /**
     * Filling the form
     */

    public static function noItemId(): array
    {
        return [
            'the create form' => [['item_id' => '']],
            'the import page' => [[]],
        ];
    }

    #[DataProvider('noItemId')]
    public function test_a_new_item_is_not_filled_in_from_another_item(array $itemId): void
    {
        $this->addItem();

        $response = $this->post('/appload', ['app' => $this->appId(self::APP)] + $itemId);

        $response->assertStatus(200);
        $this->assertSame('StoredPasswordApp.config', $response->json('custom'));
        $this->assertNull($response->json('appvalue'));
    }

    public function test_an_edited_item_is_filled_in_without_its_password(): void
    {
        $item = $this->addItem(override: 'http://nas/api', config: ['password' => self::PASSWORD, 'apikey' => 'key']);

        $response = $this->post('/appload', ['app' => $this->appId(self::APP), 'item_id' => $item->id]);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/json');
        $response->assertDontSee(self::PASSWORD);
        // The form's script parses this value itself
        $this->assertSame(
            ['enabled' => '1', 'override_url' => 'http://nas/api', 'username' => 'me', 'apikey' => 'key'],
            json_decode($response->json('appvalue'), true)
        );
    }
}
