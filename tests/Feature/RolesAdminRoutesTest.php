<?php

namespace Tests\Feature;

use App\Application;
use App\EnhancedApps;
use App\Item;
use App\ItemTag;
use App\Jobs\ProcessApps;
use App\Setting;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\InstallsAppClasses;
use Tests\Feature\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Live stats fixture that records whether it was asked for stats. As a private
 * app may, it implements EnhancedApps without extending SupportedApps.
 */
class RolesAdminRoutesStatApp implements EnhancedApps
{
    public static int $calls = 0;

    public $config;

    public function test()
    {
    }

    public function url($endpoint)
    {
        return $endpoint;
    }

    public function livestats()
    {
        self::$calls++;

        return json_encode(['status' => 'active', 'html' => '<b>ok</b>']);
    }
}

/**
 * Roles mode (AUTH_ROLES_ENABLE) on the server side.
 *
 * Every route that reads or changes items, tags, users or settings is for
 * the admin role only. A visitor with any other role, or with no roles
 * header at all, gets 403 from them. The dashboard, tag pages, search and
 * live stats stay open to every role, scoped to the visitor's roles.
 */
class RolesAdminRoutesTest extends TestCase
{
    use InstallsAppClasses;
    use InteractsWithRoles;
    use RefreshDatabase;

    private const SECRET = 'hunter2-api-key';

    private const ENHANCED_APP_ID = 'roles-admin-routes-test-app';

    private const ENHANCED_APP_NAME = 'RolesAdminRoutesTestApp';

    private ?string $roles = null;

    private string $statClass;

    private Item $item;

    private Item $tag;

    private User $otherUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        RolesAdminRoutesStatApp::$calls = 0;
        $this->statClass = $this->installAppClass(RolesAdminRoutesStatApp::class, 'RolesAdminRoutesStatApp');

        // Nothing here should reach the network or the apps list job.
        Bus::fake();
        Http::fake();

        $this->tag = $this->addTag('Infrastructure');
        $this->item = $this->addItemForRole('Unifi Controller', 'admin', attributes: [
            'description' => json_encode(['apikey' => self::SECRET]),
        ]);
        // User 1 cannot be deleted, so users destroy targets this one.
        $this->otherUser = User::factory()->create();

        // A config view for the view/{app}.config route to render.
        File::ensureDirectoryExists(app_path('SupportedApps/'.self::ENHANCED_APP_NAME));
        File::put(app_path('SupportedApps/'.self::ENHANCED_APP_NAME.'/config.blade.php'), '<div>config</div>');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(app_path('SupportedApps/'.self::ENHANCED_APP_NAME));

        parent::tearDown();
    }

    /**
     * Helpers
     */

    /**
     * Turn on roles mode and present every following request as coming from
     * a visitor holding $roles, or with no roles header at all for null.
     */
    private function actingWithRoles(?string $roles): void
    {
        $this->enableRolesMode();
        $this->roles = $roles;
    }

    private function send(string $method, string $uri, array $data = [], array $headers = []): TestResponse
    {
        $uri = strtr($uri, [
            '{item}' => $this->item->id,
            '{tag}' => $this->tag->id,
            '{slug}' => $this->tag->url,
            '{user}' => 1,
            '{other_user}' => $this->otherUser->id,
            // A setting the edit form accepts: system settings 404 there.
            '{setting}' => Setting::where('key', 'homepage_search')->value('id'),
            '{url}' => base64_encode('not a url'),
        ]);
        $headers += $this->rolesHeaders($this->roles);

        return $this->call($method, $uri, $data, [], [], $this->transformHeadersToServerVars($headers));
    }

    /**
     * Every row a denied request could have changed, read past the model
     * scopes so soft deletes and other users' rows count too.
     */
    private function storedState(): array
    {
        $state = [];
        foreach (['items', 'item_tag', 'users', 'settings', 'setting_user', 'applications'] as $table) {
            $state[$table] = DB::table($table)->get()->toArray();
        }

        return $state;
    }

    /**
     * An enhanced app that appload() can resolve without fetching its files.
     */
    private function addEnhancedApp(): void
    {
        $app = new Application;
        $app->appid = self::ENHANCED_APP_ID;
        $app->name = self::ENHANCED_APP_NAME;
        $app->sha = 'roles-admin-routes-test-sha';
        $app->icon = 'roles-admin-routes-test.png';
        $app->enhanced = true;
        $app->save();
    }

    /**
     * Every admin route, as [method, uri, data, status the admin gets].
     *
     * The status is what the action itself answers. A few cannot succeed
     * on input a test can give: the api/item actions other than index,
     * create and store are empty stubs (500), websitelookup refuses a URL
     * it cannot parse (400) rather than reach the network, and
     * import/backup without a zip fails validation (302 back).
     */
    public static function adminRoutes(): array
    {
        return [
            'items index' => ['GET', 'items', [], 200],
            'items create' => ['GET', 'items/create', [], 200],
            'items store' => ['POST', 'items', ['title' => 'New', 'url' => 'http://new.test', 'pinned' => 1], 302],
            'items show' => ['GET', 'items/{item}', [], 200],
            'items edit' => ['GET', 'items/{item}/edit', [], 200],
            'items update' => ['PATCH', 'items/{item}', ['title' => 'Renamed', 'url' => 'http://renamed.test'], 302],
            'items destroy' => ['DELETE', 'items/{item}', [], 302],
            'items pin' => ['POST', 'items/pin/{item}', [], 302],
            'items unpin' => ['POST', 'items/unpin/{item}', [], 302],
            'items restore' => ['POST', 'items/restore/{item}', [], 302],
            'items pintoggle' => ['POST', 'items/pintoggle/{item}', [], 302],
            'items websitelookup' => ['GET', 'items/websitelookup/{url}', [], 400],
            'order' => ['POST', 'order', ['order' => []], 200],
            'appload' => ['POST', 'appload', ['app' => 'null'], 200],
            'test_config' => ['POST', 'test_config', ['data' => ['type' => 'null']], 200],
            'check_app_list' => ['POST', 'check_app_list', [], 302],
            'tags index' => ['GET', 'tags', [], 200],
            'tags create' => ['GET', 'tags/create', [], 200],
            'tags store' => ['POST', 'tags', ['title' => 'New Tag', 'pinned' => 1], 302],
            'tags edit' => ['GET', 'tags/{tag}/edit', [], 200],
            'tags update' => ['PATCH', 'tags/{tag}', ['title' => 'Renamed Tag'], 302],
            'tags destroy' => ['DELETE', 'tags/{tag}', [], 302],
            'tag add' => ['POST', 'tag/add/{tag}/{item}', [], 200],
            'tag restore' => ['POST', 'tag/restore/{tag}', [], 302],
            'users index' => ['GET', 'users', [], 200],
            'users create' => ['GET', 'users/create', [], 200],
            'users store' => ['POST', 'users', ['username' => 'someone', 'email' => 'someone@example.test', 'public_front' => 0], 302],
            'users show' => ['GET', 'users/{user}', [], 200],
            'users edit' => ['GET', 'users/{user}/edit', [], 200],
            'users update' => ['PATCH', 'users/{user}', ['username' => 'admin', 'email' => 'admin@example.test', 'public_front' => 0], 302],
            'users destroy' => ['DELETE', 'users/{other_user}', [], 302],
            'settings index' => ['GET', 'settings', [], 200],
            'settings edit' => ['GET', 'settings/edit/{setting}', [], 200],
            'settings update' => ['PATCH', 'settings/edit/{setting}', ['value' => '1'], 302],
            'settings clear' => ['POST', 'settings/clear/{setting}', [], 302],
            'api item index' => ['GET', 'api/item', [], 200],
            'api item store' => ['POST', 'api/item', ['title' => 'New', 'url' => 'http://new.test'], 200],
            'api item create' => ['GET', 'api/item/create', [], 200],
            'api item show' => ['GET', 'api/item/{item}', [], 500],
            'api item edit' => ['GET', 'api/item/{item}/edit', [], 500],
            'api item update' => ['PATCH', 'api/item/{item}', [], 500],
            'api item destroy' => ['DELETE', 'api/item/{item}', [], 500],
            'import' => ['GET', 'import', [], 200],
            'import backup' => ['POST', 'import/backup', [], 302],
            'export backup' => ['GET', 'export/backup', [], 200],
            'app config view' => ['GET', 'view/'.self::ENHANCED_APP_NAME.'.config', [], 200],
        ];
    }

    /**
     * Routes every role keeps, as [method, uri, status].
     */
    public static function publicRoutes(): array
    {
        return [
            'dash' => ['GET', '/', 200],
            'tag page' => ['GET', 'tag/{slug}', 200],
            'tag page by resource route' => ['GET', 'tags/{slug}', 200],
            // Redirects to the search provider.
            'search' => ['GET', 'search?provider=google&q=heimdall', 302],
            'search items' => ['GET', 'search/items', 200],
            'search autocomplete' => ['GET', 'search/autocomplete?provider=google&q=heimdall', 200],
            'get_stats' => ['GET', 'get_stats/{item}', 200],
            'single' => ['GET', 'single/null', 200],
            'titlecolour' => ['GET', 'titlecolour?color=%23ffffff', 200],
            'userselect' => ['GET', 'userselect', 200],
            'health' => ['GET', 'health', 200],
        ];
    }

    /**
     * Denied: any role but admin, and no roles header at all
     */

    #[DataProvider('adminRoutes')]
    public function test_a_non_admin_role_gets_403_from_admin_routes(string $method, string $uri, array $data, int $status): void
    {
        $this->actingWithRoles('media');
        $before = $this->storedState();

        $this->send($method, $uri, $data)->assertStatus(403);

        $this->assertEquals($before, $this->storedState());
        Bus::assertNotDispatched(ProcessApps::class);
    }

    #[DataProvider('adminRoutes')]
    public function test_a_request_without_the_roles_header_gets_403_from_admin_routes(string $method, string $uri, array $data, int $status): void
    {
        $this->actingWithRoles(null);
        $before = $this->storedState();

        $this->send($method, $uri, $data)->assertStatus(403);

        $this->assertEquals($before, $this->storedState());
        Bus::assertNotDispatched(ProcessApps::class);
    }

    /**
     * The admin routes sit behind the dashboard gate as well, so with roles
     * mode off a password-protected user has to log in first.
     */
    #[DataProvider('adminRoutes')]
    public function test_admin_routes_send_a_logged_out_visitor_to_the_login_page(string $method, string $uri, array $data, int $status): void
    {
        User::find(1)->update(['password' => bcrypt('secret')]);
        $before = $this->storedState();

        $this->send($method, $uri, $data)->assertRedirect(route('login'));

        $this->assertEquals($before, $this->storedState());
    }

    public static function blankValues(): array
    {
        return [
            'empty' => [''],
            'null' => [null],
        ];
    }

    /**
     * A blank AUTH_ROLES_ADMIN names no role, so nobody holds it: not a
     * request without the header, and not one whose header has an empty entry.
     */
    #[DataProvider('blankValues')]
    public function test_a_blank_admin_role_setting_lets_nobody_in(?string $admin): void
    {
        $this->actingWithRoles(null);
        config(['app.auth_roles_admin' => $admin]);

        $this->send('GET', 'settings')->assertStatus(403);

        $this->actingWithRoles('media,');
        config(['app.auth_roles_admin' => $admin]);

        $this->send('GET', 'settings')->assertStatus(403);
    }

    /**
     * Roles come from AUTH_ROLES_HEADER only. The default Remote-Groups
     * header is just another request header when a different one is set.
     */
    public function test_the_default_roles_header_grants_nothing_when_another_is_configured(): void
    {
        $this->addItemForRole('Plex', 'admin');
        $this->actingWithRoles(null);
        $spoofed = ['Remote-Groups' => 'admin'];

        $this->send('GET', 'settings', [], $spoofed)->assertStatus(403);
        $this->send('GET', '/', [], $spoofed)
            ->assertStatus(200)
            ->assertDontSee('id="config-buttons"', false)
            ->assertDontSee('Plex');
    }

    public function test_the_configured_roles_header_grants_the_admin_role(): void
    {
        $this->addItemForRole('Plex', 'admin');
        // The dash renders the admin's tiles, and that needs a full config.
        $this->item->update(['description' => json_encode(['enabled' => false])]);
        $this->actingWithRoles('admin');

        $this->send('GET', 'settings')->assertStatus(200);
        $this->send('GET', '/')
            ->assertStatus(200)
            ->assertSee('id="config-buttons"', false)
            ->assertSee('Plex');
    }

    public function test_roles_are_trimmed_for_the_admin_check(): void
    {
        $this->actingWithRoles('media, admin ');

        $this->send('GET', 'settings')->assertStatus(200);
    }

    /**
     * explode() refuses an empty delimiter, so a blank AUTH_ROLES_DELIMITER
     * falls back to the default comma instead of failing every request.
     */
    #[DataProvider('blankValues')]
    public function test_a_blank_delimiter_setting_falls_back_to_a_comma(?string $delimiter): void
    {
        $plex = $this->addItemForRole('Plex', 'media');
        $this->actingWithRoles('media,admin');
        config(['app.auth_roles_delimiter' => $delimiter]);

        $this->send('GET', 'settings')->assertStatus(200);

        $this->actingWithRoles('media,guest');
        config(['app.auth_roles_delimiter' => $delimiter]);

        $this->send('GET', 'settings')->assertStatus(403);
        $this->send('GET', 'search/items')->assertStatus(200)->assertJsonFragment(['title' => $plex->title]);
    }

    /**
     * A blank AUTH_ROLES_HEADER names no header, so nobody holds a role. A
     * null name must not read every header instead.
     */
    #[DataProvider('blankValues')]
    public function test_a_blank_roles_header_setting_grants_no_roles(?string $header): void
    {
        $this->addItemForRole('Plex', 'media');
        $this->actingWithRoles('media,admin');
        config(['app.auth_roles_header' => $header]);

        $this->send('GET', 'settings')->assertStatus(403);
        $this->send('GET', '/')->assertStatus(200)->assertDontSee('Plex');
    }

    public function test_appload_does_not_hand_a_non_admin_role_an_items_config(): void
    {
        $this->addEnhancedApp();
        $this->item->update(['appid' => self::ENHANCED_APP_ID]);
        $this->actingWithRoles('media');

        $response = $this->send('POST', 'appload', [
            'app' => self::ENHANCED_APP_ID,
            'item_id' => $this->item->id,
        ]);

        $response->assertStatus(403);
        $response->assertDontSee(self::SECRET);
    }

    public function test_the_item_api_does_not_hand_a_non_admin_role_any_config(): void
    {
        $this->actingWithRoles('media');

        $response = $this->send('GET', 'api/item');

        $response->assertStatus(403);
        $response->assertDontSee(self::SECRET);
    }

    public function test_a_non_admin_role_cannot_delete_an_item(): void
    {
        $this->actingWithRoles('media');

        $this->send('DELETE', 'items/{item}')->assertStatus(403);

        $this->assertNotSoftDeleted($this->item);
    }

    public function test_a_non_admin_role_cannot_create_an_item(): void
    {
        $this->actingWithRoles('media');

        $this->send('POST', 'items', ['title' => 'Planted', 'url' => 'http://planted.test', 'pinned' => 1])
            ->assertStatus(403);

        $this->assertDatabaseMissing('items', ['title' => 'Planted']);
    }

    /**
     * Routes that look their id up through route-model binding.
     */
    public static function boundRoutes(): array
    {
        return [
            'users edit' => ['GET', 'users/{id}/edit'],
            'users update' => ['PATCH', 'users/{id}'],
            'users destroy' => ['DELETE', 'users/{id}'],
            'api item show' => ['GET', 'api/item/{id}'],
            'api item destroy' => ['DELETE', 'api/item/{id}'],
        ];
    }

    /**
     * The gate runs before the lookup, so a refused visitor cannot tell an
     * id that exists from one that does not.
     */
    #[DataProvider('boundRoutes')]
    public function test_a_non_admin_role_gets_403_for_existing_and_missing_ids_alike(string $method, string $uri): void
    {
        $this->actingWithRoles('media');
        $existing = str_starts_with($uri, 'users') ? 1 : $this->item->id;

        $this->send($method, str_replace('{id}', $existing, $uri))->assertStatus(403);
        $this->send($method, str_replace('{id}', 999999, $uri))->assertStatus(403);
    }

    public function test_the_admin_role_still_gets_404_for_a_missing_id(): void
    {
        $this->actingWithRoles('admin');

        $this->send('GET', 'users/999999/edit')->assertStatus(404);
    }

    /**
     * Refused lookups must not use up the lookup throttle (10 a minute)
     * that the admin's own lookups share.
     */
    public function test_refused_website_lookups_do_not_use_the_throttle(): void
    {
        $this->actingWithRoles('media');
        for ($i = 0; $i < 12; $i++) {
            $this->send('GET', 'items/websitelookup/{url}')->assertStatus(403);
        }

        $this->actingWithRoles('admin');

        // The action's own answer to an unparseable URL, not 429.
        $this->send('GET', 'items/websitelookup/{url}')->assertStatus(400);
    }

    public function test_an_admin_route_answers_a_json_client_with_json(): void
    {
        $this->actingWithRoles('media');

        $response = $this->send('GET', 'api/item', [], ['Accept' => 'application/json']);

        $response->assertStatus(403);
        $response->assertJsonStructure(['message']);
    }

    /**
     * Allowed: the admin role, and roles mode off
     */

    #[DataProvider('adminRoutes')]
    public function test_the_admin_role_can_use_admin_routes(string $method, string $uri, array $data, int $status): void
    {
        $this->actingWithRoles('media,admin');

        $this->send($method, $uri, $data)->assertStatus($status);
    }

    #[DataProvider('adminRoutes')]
    public function test_with_roles_mode_off_admin_routes_are_unchanged(string $method, string $uri, array $data, int $status): void
    {
        $this->send($method, $uri, $data)->assertStatus($status);
    }

    public function test_appload_still_returns_the_items_config_to_the_admin_role(): void
    {
        $this->addEnhancedApp();
        $this->item->update(['appid' => self::ENHANCED_APP_ID]);
        $this->actingWithRoles('admin');

        $response = $this->send('POST', 'appload', [
            'app' => self::ENHANCED_APP_ID,
            'item_id' => $this->item->id,
        ]);

        $response->assertStatus(200);
        $this->assertSame($this->item->description, $response->json('appvalue'));
    }

    public static function editedItems(): array
    {
        $class = Application::classFromName(self::ENHANCED_APP_NAME);

        return [
            'saved for this app' => [['appid' => self::ENHANCED_APP_ID, 'class' => $class], true],
            'saved for this app before app ids' => [['appid' => null, 'class' => $class], true],
            'lost its class' => [['appid' => null, 'class' => null], true],
            'saved for another app' => [
                ['appid' => 'another-app', 'class' => Application::classFromName('Another App')],
                false,
            ],
        ];
    }

    #[DataProvider('editedItems')]
    public function test_appload_returns_an_edited_items_config_only_for_its_own_app(array $attributes, bool $own): void
    {
        $this->addEnhancedApp();
        $this->item->update($attributes);

        $response = $this->send('POST', 'appload', [
            'app' => self::ENHANCED_APP_ID,
            'item_id' => $this->item->id,
        ]);

        $response->assertStatus(200);
        $this->assertNotNull($response->json('custom'));
        $this->assertSame($own ? $this->item->description : null, $response->json('appvalue'));
    }

    public function test_the_admin_role_can_delete_an_item(): void
    {
        $this->actingWithRoles('admin');

        $this->send('DELETE', 'items/{item}')->assertRedirect(route('items.index'));

        $this->assertSoftDeleted($this->item);
    }

    /**
     * What every role keeps
     */

    #[DataProvider('publicRoutes')]
    public function test_a_non_admin_role_keeps_the_public_routes(string $method, string $uri, int $status): void
    {
        // A tag page is only there for a visitor with items in the tag.
        $this->addItemForRole('Plex', 'media', $this->tag->id);
        $this->actingWithRoles('media');

        $this->send($method, $uri)->assertStatus($status);
    }

    public function test_a_non_admin_role_keeps_the_dashboard_and_tag_pages(): void
    {
        $plex = $this->addItemForRole('Plex', 'media');
        ItemTag::factory()->create(['item_id' => $plex->id, 'tag_id' => $this->tag->id]);
        $this->actingWithRoles('media');

        $this->send('GET', '/')->assertStatus(200)->assertSee('Plex');
        $this->send('GET', 'tag/{slug}')->assertStatus(200)->assertSee('Plex');
        $this->send('GET', 'search/items')->assertStatus(200)->assertJsonFragment(['title' => 'Plex']);
    }

    public function test_an_unknown_tag_page_is_not_found(): void
    {
        $this->actingWithRoles('media');

        $this->send('GET', 'tag/no-such-tag')->assertStatus(404);
    }

    public function test_get_stats_serves_an_item_of_the_visitors_role(): void
    {
        $plex = $this->addItemForRole('Plex', 'media', attributes: ['class' => $this->statClass]);
        $this->actingWithRoles('media');

        $response = $this->send('GET', 'get_stats/'.$plex->id);

        $response->assertStatus(200);
        $response->assertJson(['status' => 'active', 'html' => '<b>ok</b>']);
        $this->assertSame(1, RolesAdminRoutesStatApp::$calls);
    }

    public function test_get_stats_treats_another_roles_item_as_missing(): void
    {
        $this->item->update(['class' => $this->statClass]);
        $this->actingWithRoles('media');

        $response = $this->send('GET', 'get_stats/{item}');

        $response->assertStatus(200);
        $response->assertExactJson(['status' => 'inactive', 'html' => '']);
        $this->assertSame(0, RolesAdminRoutesStatApp::$calls);
    }

    public function test_get_stats_without_the_roles_header_serves_nothing(): void
    {
        $this->item->update(['class' => $this->statClass]);
        $this->actingWithRoles(null);

        $response = $this->send('GET', 'get_stats/{item}');

        $response->assertExactJson(['status' => 'inactive', 'html' => '']);
        $this->assertSame(0, RolesAdminRoutesStatApp::$calls);
    }

    public function test_get_stats_treats_an_item_without_a_role_as_missing(): void
    {
        // Roles mode leaves such an item off every dashboard, the admin's too.
        $this->item->update(['class' => $this->statClass, 'role' => null]);
        $this->actingWithRoles('admin,media');

        $response = $this->send('GET', 'get_stats/{item}');

        $response->assertExactJson(['status' => 'inactive', 'html' => '']);
        $this->assertSame(0, RolesAdminRoutesStatApp::$calls);
    }

    public function test_get_stats_with_roles_mode_off_serves_any_item(): void
    {
        $this->item->update(['class' => $this->statClass]);

        $this->send('GET', 'get_stats/{item}')->assertJson(['status' => 'active']);
        $this->assertSame(1, RolesAdminRoutesStatApp::$calls);
    }
}
