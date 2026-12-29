<?php

namespace Tests\Feature;

use App\Item;
use App\ItemTag;
use App\SearchInterface;
use App\Setting;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\InstallsAppClasses;
use Tests\Feature\Concerns\InteractsWithRoles;
use Tests\Feature\Concerns\InteractsWithSettings;
use Tests\TestCase;

class PublicFrontTestSearchApp implements SearchInterface
{
    public string $type = 'external';

    public function getResults($query, $providerdetails)
    {
        return 'results';
    }
}

/**
 * The dashboard and tag pages of a user with a password who opened them to
 * everyone (public_front). Without logging in they show the pinned items only,
 * and nothing to arrange them with.
 */
class PublicFrontTest extends TestCase
{
    use InstallsAppClasses;
    use InteractsWithRoles;
    use InteractsWithSettings;
    use RefreshDatabase;

    private const ADMIN_CONTROLS = [
        'id="pinlist"', 'class="sidenav"', 'id="add-item"', 'class="item-edit"',
        'id="config-button"', 'id="dash"', 'id="users"', 'id="items"', 'id="folder"', 'id="settings"',
    ];

    private const LOGIN_LINK = '<a id="login"';

    private User $user;

    private Item $unpinned;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->user = User::find(1);
        $this->user->forceFill(['password' => Hash::make('secret'), 'public_front' => 1])->save();

        $tag = $this->add('Media', ['type' => 1, 'url' => 'media', 'pinned' => 1]);
        $hidden = $this->add('Workshop', ['type' => 1, 'url' => 'workshop', 'pinned' => 0]);
        $this->add('Jellyfin', ['pinned' => 1], [0, $tag->id, $hidden->id]);
        $this->unpinned = $this->add('Router', ['pinned' => 0], [0, $tag->id, $hidden->id]);
    }

    private function add(string $title, array $attributes, array $tags = []): Item
    {
        $item = Item::factory()->create($attributes + ['title' => $title, 'user_id' => 1]);
        foreach ($tags as $tag) {
            ItemTag::factory()->create(['item_id' => $item->id, 'tag_id' => $tag]);
        }

        return $item;
    }

    private function open(string $path, string $mode): TestResponse
    {
        Setting::where('key', 'treat_tags_as')->update(['value' => $mode]);

        return $this->get($path)->assertOk()->assertSee('Jellyfin');
    }

    /**
     * The controls, and the unpinned item and tag wherever the page has them.
     */
    private function assertHasEverything(TestResponse $response, string $path, string $mode): void
    {
        foreach (['class="sidenav"', 'id="config-button"', 'id="settings"', 'class="item-edit"'] as $control) {
            $response->assertSee($control, false);
        }
        $response->assertDontSee(self::LOGIN_LINK, false);
        // Categories have no pin list on the dash
        if ($path !== '/' || $mode !== 'categories') {
            $response->assertSee('id="pinlist"', false)->assertSee('Router');
        }
        if ($path !== '/' && $mode === 'tags') {
            $response->assertSee('data-tag="tag-workshop"', false);
        }
    }

    public static function pages(): array
    {
        $pages = [];
        foreach (['folders', 'tags', 'categories'] as $mode) {
            $pages["dash, $mode"] = ['/', $mode];
            $pages["tag page, $mode"] = ['/tag/media', $mode];
        }

        return $pages;
    }

    #[DataProvider('pages')]
    public function test_a_visitor_only_gets_the_pinned_items(string $path, string $mode): void
    {
        $read = [];
        Item::retrieved(function (Item $item) use (&$read) {
            $read[] = $item->title;
        });

        $response = $this->open($path, $mode);

        $this->assertNotContains('Router', $read);
        foreach (self::ADMIN_CONTROLS as $control) {
            $response->assertDontSee($control, false);
        }
        foreach (['Router', 'Workshop', 'workshop'] as $unpinned) {
            $response->assertDontSee($unpinned);
        }
        $response->assertSee(self::LOGIN_LINK, false)->assertSee('href="'.route('login').'"', false);
        // The home tag is not pinned either, but it is the dashboard itself
        if ($path === '/' && $mode === 'tags') {
            $response->assertSee('data-tag="tag-0-dash"', false)
                ->assertSee('class="item-container tag-0-dash tag-media"', false);
        }
    }

    #[DataProvider('pages')]
    public function test_the_logged_in_user_keeps_the_controls(string $path, string $mode): void
    {
        $this->actingAs($this->user);

        $this->assertHasEverything($this->open($path, $mode), $path, $mode);
    }

    #[DataProvider('pages')]
    public function test_a_user_without_a_password_keeps_the_controls(string $path, string $mode): void
    {
        $this->user->forceFill(['password' => null])->save();

        $this->assertHasEverything($this->open($path, $mode), $path, $mode);
    }

    #[DataProvider('pages')]
    public function test_a_login_made_by_the_web_server_counts_from_the_first_page(string $path, string $mode): void
    {
        $this->withServerVariables(['REMOTE_USER' => $this->user->username]);

        $this->assertHasEverything($this->open($path, $mode), $path, $mode);
    }

    public function test_a_login_made_by_the_web_server_can_have_another_tag_setting(): void
    {
        $other = User::factory()->create(['password' => Hash::make('other')]);
        $this->store('treat_tags_as', 'tags', $other);

        $this->withServerVariables(['REMOTE_USER' => $other->username]);

        foreach (['folders', 'categories'] as $mode) {
            $this->flushSession();
            Setting::where('key', 'treat_tags_as')->update(['value' => $mode]);
            // The page is all theirs, not a mix with that of the public user
            $this->get('/')->assertOk()->assertSee('id="taglist"', false)->assertDontSee('Jellyfin');
            $this->assertAuthenticatedAs($other);
            Auth::logout();
        }
    }

    public function test_a_category_without_pinned_items_is_only_shown_to_the_user(): void
    {
        $tag = $this->add('Basement', ['type' => 1, 'url' => 'basement', 'pinned' => 1]);
        ItemTag::factory()->create(['item_id' => $this->unpinned->id, 'tag_id' => $tag->id]);

        $this->open('/', 'categories')->assertDontSee('Basement');

        // From the first page of a login made by the web server on
        $this->withServerVariables(['REMOTE_USER' => $this->user->username]);
        $this->open('/', 'categories')->assertSee('Basement');
    }

    public function test_a_dash_with_only_such_categories_tells_a_visitor_nothing_is_pinned(): void
    {
        Setting::where('key', 'treat_tags_as')->update(['value' => 'categories']);
        Item::where('type', 0)->update(['pinned' => 0]);

        $this->get('/')->assertOk()->assertSee(__('app.dash.no_apps_visitor'))->assertDontSee('Media');

        $this->actingAs($this->user)->get('/')->assertOk()->assertSee('Media');
    }

    public function test_logging_in_from_the_public_dash_leads_back_to_it(): void
    {
        $this->get('/login')->assertOk()->assertDontSee(self::LOGIN_LINK, false);

        $this->followingRedirects()->from('/login')->post('/login', ['password' => 'secret'])
            ->assertOk()->assertSee('id="settings"', false);

        $this->assertAuthenticatedAs($this->user);
    }

    public function test_in_roles_mode_a_public_dash_has_no_login_link(): void
    {
        $this->enableRolesMode();

        $this->get('/', $this->rolesHeaders('media'))->assertOk()->assertDontSee(self::LOGIN_LINK, false);
    }

    public function test_an_unpinned_default_tag_is_only_named_to_the_user(): void
    {
        Setting::where('key', 'default_tag')->update(['value' => 'workshop']);

        $this->open('/tag/media', 'tags')->assertSee('data-default-tag=""', false)->assertDontSee('workshop');
        $this->open('/', 'tags')->assertSee('data-default-tag=""', false)->assertDontSee('workshop');

        $this->actingAs($this->user);
        $this->open('/tag/media', 'tags')->assertSee('data-default-tag="workshop"', false);

        Setting::where('key', 'default_tag')->update(['value' => 'media']);
        $this->open('/', 'tags')->assertSee('data-default-tag="media"', false);

        // Slugs are compared as text, digits or not
        $this->add('010', ['type' => 1, 'url' => '010', 'pinned' => 1]);
        Setting::where('key', 'default_tag')->update(['value' => '10']);
        $this->open('/', 'tags')->assertSee('data-default-tag=""', false);
    }

    public function test_an_empty_dash_only_offers_the_controls_to_the_user(): void
    {
        Item::where('id', '>', 0)->update(['pinned' => 0]);

        $this->get('/')->assertOk()
            ->assertSee(__('app.dash.no_apps_visitor'))
            ->assertDontSee('id="pin-item"', false);

        $this->actingAs($this->user)->get('/')->assertOk()->assertSee('id="pin-item"', false);
    }

    public function test_the_search_form_only_offers_a_visitor_the_pinned_apps(): void
    {
        Setting::where('key', 'homepage_search')->update(['value' => '1']);
        Setting::where('key', 'search_provider')->update(['value' => 'google']);
        $this->unpinned->update(['class' => $this->installAppClass(PublicFrontTestSearchApp::class, 'PublicFrontTestSearchApp')]);
        $search = route('search', ['provider' => $this->unpinned->id, 'q' => 'q']);

        $this->get('/')->assertOk()->assertSee('Google')->assertDontSee('Router');
        $this->get($search)->assertNotFound();

        $this->unpinned->update(['pinned' => 1]);
        $this->get('/')->assertOk()->assertSee('>Router</option>', false);
        $this->get($search)->assertOk()->assertSee('results');

        $this->unpinned->update(['pinned' => 0]);
        $this->actingAs($this->user);
        $this->get('/')->assertOk()->assertSee('>Router</option>', false);
        $this->get($search)->assertOk()->assertSee('results');
    }

    public function test_a_visitor_searches_a_pinned_app_only_when_its_address_can_be_linked(): void
    {
        Setting::where('key', 'homepage_search')->update(['value' => '1']);
        $class = ['class' => $this->installAppClass(PublicFrontTestSearchApp::class, 'PublicFrontTestSearchApp')];
        $offered = $this->add('Offered', $class + ['pinned' => 1]);
        $unpinned = $this->add('Unpinned', $class + ['pinned' => 0]);
        $unlinked = $this->add('Unlinked', $class + ['pinned' => 1, 'url' => 'javascript:void(0)']);

        $this->get('/')->assertOk()
            ->assertSee('>Offered</option>', false)
            ->assertDontSee('>Unpinned</option>', false)
            ->assertDontSee('>Unlinked</option>', false);
        $this->get(route('search', ['provider' => $offered->id, 'q' => 'q']))->assertOk()->assertSee('results');
        foreach ([$unpinned, $unlinked] as $app) {
            $this->get(route('search', ['provider' => $app->id, 'q' => 'q']))->assertNotFound();
        }
    }

    public function test_the_search_apps_of_a_private_dashboard_are_for_its_user_only(): void
    {
        $this->user->forceFill(['public_front' => 0])->save();
        $this->unpinned->update(['pinned' => 1, 'class' => $this->installAppClass(PublicFrontTestSearchApp::class, 'PublicFrontTestSearchApp')]);
        $search = route('search', ['provider' => $this->unpinned->id, 'q' => 'q']);

        $this->get($search)->assertRedirect(route('login'));

        $this->actingAs($this->user)->get($search)->assertOk()->assertSee('results');
    }

    public static function webServerLogins(): array
    {
        return [
            'REMOTE_USER' => [['REMOTE_USER' => 'admin']],
            'Basic' => [['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'secret']],
        ];
    }

    #[DataProvider('webServerLogins')]
    public function test_a_login_made_by_the_web_server_counts_when_a_search_is_the_first_request(array $server): void
    {
        $this->assertSame('admin', $this->user->username);
        $this->unpinned->update(['class' => $this->installAppClass(PublicFrontTestSearchApp::class, 'PublicFrontTestSearchApp')]);

        $this->withServerVariables($server)
            ->get(route('search', ['provider' => $this->unpinned->id, 'q' => 'q']))
            ->assertOk()->assertSee('results');
    }
}
