<?php

namespace Tests\Feature;

use App\Application;
use App\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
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
 * A stored password never goes back to the item form. Left blank there, it
 * stays in use, but only for the app and the server it was entered for.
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

    /** Press "Test" in the item's edit form, as resources/assets/js/app.js does */
    private function pressTest(
        Item $item,
        string $url,
        ?string $override = null,
        string $password = '',
        string $app = self::APP,
        string $username = 'me'
    ): TestResponse {
        StoredPasswordApp::$tested = null;

        return $this->post('/test_config', ['data' => [
            'type' => $this->appId($app),
            'id' => $item->id,
            'url' => $override ?: $url,
            'username' => $username,
            'password' => $password,
        ]]);
    }

    /** Save the item's edit form. Without $password the app has no such field. */
    private function save(
        Item $item,
        string $url,
        ?string $override = null,
        ?string $password = '',
        string $app = self::APP,
        string $username = 'me'
    ): TestResponse {
        $config = ['enabled' => '1', 'override_url' => (string) $override, 'username' => $username];
        if ($password !== null) {
            $config['password'] = $password;
        }

        return $this->patch(route('items.update', $item->id), [
            'title' => 'Saved',
            'url' => $url,
            'appid' => $this->appId($app),
            'pinned' => 1,
            'tags' => [0],
            'config' => $config,
        ]);
    }

    private function assertTestedWith(?string $password): void
    {
        $this->assertNotNull(StoredPasswordApp::$tested);
        $this->assertSame($password, StoredPasswordApp::$tested->password);
    }

    private function assertAsksForPassword(TestResponse $response): void
    {
        $this->assertNull(StoredPasswordApp::$tested);
        $response->assertStatus(200);
        $this->assertSame(__('app.alert.error.password_again'), $response->getContent());
    }

    private function assertKeeps(?string $password, Item $item, TestResponse $response): void
    {
        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('dash'));
        $this->assertSame('Saved', $item->refresh()->title);
        $this->assertSame($password, $item->getconfig()->password);
    }

    private function assertDropsPassword(Item $item, TestResponse $response, string $username = 'me'): void
    {
        $this->assertNull($item->refresh()->getconfig()->password);
        // Everything else is saved
        $this->assertSame('Saved', $item->title);
        $this->assertSame($username, $item->getconfig()->username);
        $response->assertRedirect(route('items.edit', $item->id));
        $response->assertSessionHas('success', __('app.alert.success.item_updated'));
        $response->assertSessionHasErrors(['password' => __('app.alert.error.password_again')]);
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

    /** The config views of some apps print the password they find in the item */
    private function addConfigView(): void
    {
        File::put($this->appFolder(self::APP).'/config.blade.php', <<<'BLADE'
            {!! Form::text('config[username]', $item->getconfig()->username) !!}
            {!! Form::input('password', 'config[password]', $item->getconfig()->password) !!}
            BLADE);
    }

    public function test_the_edit_page_does_not_hold_the_stored_password(): void
    {
        $this->addConfigView();
        $item = $this->addItem();

        $this->get(route('items.edit', $item->id))
            ->assertStatus(200)
            ->assertSee('name="config[password]"', false)
            ->assertSee('value="me"', false)
            ->assertDontSee(self::PASSWORD);

        // Showing the form changes nothing about the item itself
        $this->assertSame(self::PASSWORD, $item->refresh()->getconfig()->password);
    }

    public function test_a_password_typed_in_is_not_shown_again_after_a_failed_save(): void
    {
        $this->addConfigView();
        $item = $this->addItem();

        $this->from(route('items.edit', $item->id))
            ->save($item, '', password: 'typed-in')
            ->assertRedirect(route('items.edit', $item->id))
            ->assertSessionHasErrors('url');

        $this->assertSame('me', session()->getOldInput('config.username'));
        $this->assertNull(session()->getOldInput('config.password'));
        $this->get(route('items.edit', $item->id))->assertStatus(200)->assertDontSee('typed-in');
    }

    /**
     * Leaving the password blank
     */

    /** Stored url and override_url, then those in the form */
    public static function sameServer(): array
    {
        return [
            'nothing changed' => ['http://nas:8080', null, 'http://nas:8080', null],
            'case of scheme and host' => ['http://nas:8080', null, 'HTTP://NAS:8080', null],
            'default http port added' => ['http://nas', null, 'http://nas:80/', null],
            'default https port removed' => ['https://nas:443', null, 'https://nas', null],
            'another path' => ['http://nas:8080/a', null, 'http://nas:8080/b/?c=d', null],
            'scheme added' => ['nas:8080', null, 'http://nas:8080', null],
            'scheme added, no port' => ['nas/app', null, 'http://nas/app', null],
            'address behind the override changed' => ['http://a.test', 'http://nas', 'http://b.test', 'http://nas'],
            'override of the same server added' => ['http://nas/app', null, 'http://nas/app', 'http://nas/api'],
            'override of the same server emptied' => ['http://nas/app', 'http://nas/api', 'http://nas/app', null],
            'stored with a space' => ['http://nas ', null, 'http://nas', null],
            'not an address, unchanged' => ['http:///nas', null, 'http:///nas', null],
        ];
    }

    /** Stored url and override_url, then those in the form */
    public static function anotherServer(): array
    {
        return [
            'another host' => ['http://nas', null, 'http://other', null],
            'a longer host' => ['http://nas.test', null, 'http://nas.test.example', null],
            'the old host as user name' => ['http://nas', null, 'http://nas@other', null],
            'another port' => ['http://nas:8080', null, 'http://nas:9090', null],
            'port removed' => ['http://nas:8080', null, 'http://nas', null],
            'another scheme' => ['https://nas', null, 'http://nas', null],
            'another scheme on the same port' => ['https://nas:8443', null, 'http://nas:8443', null],
            'override added' => ['http://nas', null, 'http://nas', 'http://other'],
            'override changed' => ['http://nas', 'http://a.test', 'http://nas', 'http://b.test'],
            'override emptied' => ['http://nas', 'http://other', 'http://nas', null],
            'https scheme added' => ['nas', null, 'https://nas', null],
            'another host, no schemes' => ['nas', null, 'other', null],
            'another host and port, no schemes' => ['nas:8080', null, 'other:8080', null],
            'not addresses' => ['http:/nas', null, 'http:/other', null],
            'no longer an address' => ['http://nas', null, 'http://nas:99999', null],
        ];
    }

    #[DataProvider('sameServer')]
    public function test_a_stored_password_is_used_and_kept_for_its_server(
        string $url,
        ?string $override,
        string $newUrl,
        ?string $newOverride
    ): void {
        $item = $this->addItem($url, $override);

        $this->pressTest($item, $newUrl, $newOverride)->assertStatus(200);
        $this->assertTestedWith(self::PASSWORD);

        $this->assertKeeps(self::PASSWORD, $item, $this->save($item, $newUrl, $newOverride));
    }

    #[DataProvider('anotherServer')]
    public function test_a_stored_password_is_asked_for_again_for_another_server(
        string $url,
        ?string $override,
        string $newUrl,
        ?string $newOverride
    ): void {
        $item = $this->addItem($url, $override);

        $this->assertAsksForPassword($this->pressTest($item, $newUrl, $newOverride));

        $this->assertDropsPassword($item, $this->save($item, $newUrl, $newOverride));
    }

    /** Stored user name, then the one in the form */
    public static function userNamesInAnAddress(): array
    {
        return [
            'another name' => ['me', 'you', true],
            'an email address' => ['me', 'you@example.com', true],
            'a Windows domain' => ['me', 'HOME\\me', true],
            'a slash, unchanged' => ['home/me', 'home/me', true],
            'a slash' => ['me', 'other/', false],
            'a slash after a port' => ['me', 'other:80/', false],
            'a question mark' => ['me', 'other?', false],
            'a hash' => ['me', 'other#', false],
        ];
    }

    /** Some apps build their address from the user name as well */
    #[DataProvider('userNamesInAnAddress')]
    public function test_a_user_name_that_would_change_the_server_needs_the_password(
        string $stored,
        string $new,
        bool $keeps
    ): void {
        $item = $this->addItem('http://nas');
        $item->update(['description' => json_encode(['username' => $stored, 'password' => self::PASSWORD])]);

        $tested = $this->pressTest($item, 'http://nas', username: $new);
        if ($keeps) {
            $this->assertTestedWith(self::PASSWORD);
            $this->assertKeeps(self::PASSWORD, $item, $this->save($item, 'http://nas', username: $new));
        } else {
            $this->assertAsksForPassword($tested);
            $this->assertDropsPassword($item, $this->save($item, 'http://nas', username: $new), $new);
        }
    }

    /** The form shows stars, which can come back when the field was edited and restored */
    public function test_the_stars_shown_for_a_password_count_as_blank(): void
    {
        $item = $this->addItem('http://nas');

        $this->pressTest($item, 'http://nas', password: '*****')->assertStatus(200);
        $this->assertTestedWith(self::PASSWORD);
        $this->assertKeeps(self::PASSWORD, $item, $this->save($item, 'http://nas', password: '*****'));

        $this->assertAsksForPassword($this->pressTest($item, 'http://other', password: '*****'));
        $this->assertDropsPassword($item, $this->save($item, 'http://other', password: '*****'));

        // With none stored, the stars are not saved as one
        $this->assertKeeps(null, $item, $this->save($item, 'http://other', password: '*****'));
    }

    public function test_the_connection_test_checks_an_override_sent_next_to_the_address(): void
    {
        $item = $this->addItem('http://nas');
        $data = ['type' => $this->appId(self::APP), 'id' => $item->id, 'url' => 'http://nas', 'password' => ''];

        // "0" is an address too, for an app that uses the override as it is
        foreach (['http://other', '0'] as $override) {
            $this->assertAsksForPassword($this->post('/test_config', [
                'data' => $data + ['override_url' => $override],
            ]));
        }

        $this->post('/test_config', ['data' => $data + ['override_url' => '']])->assertStatus(200);
        $this->assertTestedWith(self::PASSWORD);
    }

    #[TestWith(['url'])]
    #[TestWith(['override_url'])]
    public function test_the_connection_test_refuses_a_list_for_an_address(string $field): void
    {
        $item = $this->addItem('http://nas');
        $data = [$field => ['http://nas']] + [
            'type' => $this->appId(self::APP),
            'id' => $item->id,
            'url' => 'http://nas',
            'password' => '',
        ];

        $this->postJson('/test_config', ['data' => $data])
            ->assertStatus(422)
            ->assertJsonValidationErrors('data.'.$field);

        $this->assertNull(StoredPasswordApp::$tested);
    }

    public function test_the_connection_test_asks_for_the_password_for_another_app(): void
    {
        $item = $this->addItem('http://nas');

        $this->assertAsksForPassword($this->pressTest($item, 'http://nas', app: self::OTHER_APP));
        $this->assertAsksForPassword($this->pressTest($item, '', app: self::OTHER_APP));
    }

    public function test_the_connection_test_uses_a_password_that_was_typed_in(): void
    {
        $this->pressTest($this->addItem('http://nas'), 'http://other', password: 'typed')->assertStatus(200);

        $this->assertTestedWith('typed');
    }

    public function test_the_connection_test_runs_without_a_password_when_none_is_stored(): void
    {
        $item = $this->addItem('http://nas', config: ['password' => null]);

        $this->pressTest($item, 'http://other')->assertStatus(200);

        $this->assertTestedWith(null);
    }

    /** The app the connection test is asked for, when it cannot run one */
    public static function appsWithoutATest(): array
    {
        return [
            'none chosen' => ['null'],
            'left out' => [null],
            'not known' => ['this-app-does-not-exist'],
            'not installed' => ['not-installed-app'],
        ];
    }

    #[DataProvider('appsWithoutATest')]
    public function test_the_connection_test_says_when_the_app_is_not_installed(?string $type): void
    {
        $app = new Application;
        $app->appid = 'not-installed-app';
        $app->name = 'Not Installed App';
        $app->sha = 'not-installed-app';
        $app->save();
        $item = $this->addItem('http://nas');

        $data = ['id' => $item->id, 'url' => 'http://nas', 'password' => ''];
        if ($type !== null) {
            $data['type'] = $type;
        }

        $this->post('/test_config', ['data' => $data])
            ->assertStatus(200)
            ->assertContent(__('app.alert.error.app_not_installed'));

        $this->assertNull(StoredPasswordApp::$tested);
    }

    /** Most translations do not have these messages yet */
    #[TestWith(['app.alert.error.password_again'])]
    #[TestWith(['app.alert.error.app_not_installed'])]
    public function test_the_message_is_readable_in_every_language(string $message): void
    {
        foreach (array_map(basename(...), glob(lang_path('*'), GLOB_ONLYDIR)) as $locale) {
            $this->assertStringContainsString(' ', __($message, [], $locale), $locale);
        }
    }

    public function test_saving_drops_the_stored_password_for_another_app(): void
    {
        $item = $this->addItem('http://nas');

        $response = $this->save($item, 'http://nas', app: self::OTHER_APP);

        $this->assertDropsPassword($item, $response);
    }

    #[TestWith(['url', ['url' => ['http://nas']]])]
    #[TestWith(['config.override_url', ['config' => ['override_url' => ['http://nas'], 'password' => '']]])]
    public function test_saving_refuses_a_list_for_an_address(string $field, array $fields): void
    {
        $item = $this->addItem('http://nas');
        $stored = $item->refresh()->getAttributes();
        $items = Item::count();
        $data = $fields + [
            'title' => 'Saved',
            'url' => 'http://nas',
            'appid' => $this->appId(self::APP),
            'pinned' => 1,
            'tags' => [0],
            'config' => ['password' => ''],
        ];

        $this->patch(route('items.update', $item->id), $data)->assertStatus(302)->assertSessionHasErrors($field);
        $this->patchJson(route('items.update', $item->id), $data)->assertStatus(422);
        $this->post(route('items.store'), $data)->assertStatus(302)->assertSessionHasErrors($field);
        $this->postJson('/api/item', $data)->assertStatus(422);

        $this->assertSame($stored, $item->refresh()->getAttributes());
        $this->assertSame($items, Item::count());
    }

    public function test_saving_an_app_without_a_password_asks_for_none(): void
    {
        $item = $this->addItem('http://nas');

        $this->save($item, 'http://nas', password: null, app: self::OTHER_APP)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dash'));

        $this->assertStringNotContainsString(self::PASSWORD, $item->refresh()->description);
    }

    public function test_saving_stores_a_password_that_was_typed_in(): void
    {
        $item = $this->addItem('http://nas');

        $response = $this->save($item, 'http://other', password: 'typed');

        $this->assertKeeps('typed', $item, $response);
    }

    #[TestWith([null])]
    #[TestWith([''])]
    public function test_saving_asks_for_no_password_when_none_was_stored(?string $stored): void
    {
        $item = $this->addItem('http://nas', config: ['password' => $stored]);

        $response = $this->save($item, 'http://other');

        $this->assertKeeps(null, $item, $response);
    }

    public function test_an_item_without_a_config_can_be_tested_and_saved(): void
    {
        $item = $this->addItem('http://nas', attributes: ['description' => null]);

        $this->pressTest($item, 'http://nas')->assertStatus(200);
        $this->assertTestedWith(null);

        $this->assertKeeps(null, $item, $this->save($item, 'http://nas'));
    }

    /** Items from before app ids only have a class to tell their app by, once stored with a leading backslash */
    #[TestWith([''])]
    #[TestWith(['\\'])]
    public function test_an_item_without_an_app_id_keeps_its_password(string $prefix): void
    {
        $class = $prefix.Application::classFromName(self::APP);
        $item = $this->addItem('http://nas', attributes: ['appid' => null, 'class' => $class]);

        $this->pressTest($item, 'http://nas')->assertStatus(200);
        $this->assertTestedWith(self::PASSWORD);

        $this->assertKeeps(self::PASSWORD, $item, $this->save($item, 'http://nas'));
    }

    /**
     * The edit page finds the app of such an item, so saving it keeps its app
     * and password. The stored class of the app can be missing as well.
     */
    #[TestWith(['', ''])]
    #[TestWith(['\\', ''])]
    #[TestWith(['', '\\'])]
    #[TestWith(['', null])]
    public function test_the_edit_page_selects_the_app_of_an_item_without_an_app_id(
        string $itemPrefix,
        ?string $appPrefix
    ): void {
        $this->addConfigView();
        $class = Application::classFromName(self::APP);
        Application::where('appid', $this->appId(self::APP))
            ->update(['class' => $appPrefix === null ? null : $appPrefix.$class]);
        $item = $this->addItem('http://nas', attributes: ['appid' => null, 'class' => $itemPrefix.$class]);

        $html = $this->get(route('items.edit', $item->id))->assertStatus(200)->getContent();
        $selected = (new \DOMXPath(tap(new \DOMDocument, fn ($dom) => @$dom->loadHTML($html))))
            ->query('//select[@id="apptype"]/option[@selected]');
        $this->assertCount(1, $selected);
        $this->assertSame($this->appId(self::APP), $selected->item(0)->getAttribute('value'));

        $this->assertKeeps(self::PASSWORD, $item, $this->save($item, 'http://nas'));
        $this->assertSame($class, $item->class);
    }

    public function test_an_item_whose_app_is_not_known_does_not_keep_its_password(): void
    {
        $item = $this->addItem('http://nas', attributes: ['appid' => null, 'class' => null]);

        $this->assertAsksForPassword($this->pressTest($item, 'http://nas'));
        $this->assertDropsPassword($item, $this->save($item, 'http://nas'));
    }

    /** The import page creates items through the same logic, with their own password */
    public function test_an_imported_item_keeps_the_password_it_comes_with(): void
    {
        $this->post('/api/item', [
            'title' => 'Imported',
            'url' => 'http://nas',
            'appid' => $this->appId(self::APP),
            'pinned' => 1,
            'tags' => [0],
            'config' => ['enabled' => '1', 'password' => 'imported'],
        ])->assertStatus(200)->assertJson(['status' => 'OK']);

        $item = Item::where('title', 'Imported')->firstOrFail();
        $this->assertSame('imported', $item->getconfig()->password);
    }
}
