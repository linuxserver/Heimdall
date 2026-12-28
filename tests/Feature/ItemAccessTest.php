<?php

namespace Tests\Feature;

use App\Application;
use App\Item;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\InteractsWithRoles;
use Tests\TestCase;
use ZipArchive;

/**
 * Fixture app that records the config its connection test was given.
 */
class ItemAccessTestApp
{
    public static ?object $tested = null;

    public $config;

    public function test()
    {
        self::$tested = $this->config;
    }
}

/**
 * Who may change an item or a tag, and read an item's stored config: users
 * their own, user 1 (or the admin role in roles mode) the shared ones and the
 * home tag too. Nobody deletes the home tag.
 */
class ItemAccessTest extends TestCase
{
    use InteractsWithRoles;
    use RefreshDatabase;

    private const APP_NAME = 'ItemAccessTestApp';

    private const CONFIG = '{"enabled":true,"apikey":"stored-key","password":"stored-password"}';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Http::fake();
        // Passwordless, so the "allowed" middleware lets the requests through.
        $this->user = User::factory()->create(['password' => null]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(app_path('SupportedApps/'.self::APP_NAME));

        parent::tearDown();
    }

    /**
     * Helpers
     */
    private function actAsUser(int $id): void
    {
        $this->withSession(['current_user' => User::find($id)]);
    }

    /**
     * A user other than user 1, whose proxy forwards the admin role.
     */
    private function actAsAdminRole(): void
    {
        $this->actAsUser($this->user->id);
        $this->enableRolesMode();
        $this->withHeaders($this->rolesHeaders('admin'));
    }

    private function addRow(int $userId, array $attributes = []): Item
    {
        return Item::factory()->create($attributes + ['user_id' => $userId, 'pinned' => 1]);
    }

    /**
     * The stored row, read past the model scopes: trashed rows and those of
     * other users count too.
     */
    private function stored(int $id): ?object
    {
        return DB::table('items')->find($id);
    }

    private function trash(int $id): void
    {
        DB::table('items')->where('id', $id)->update(['deleted_at' => now()]);
    }

    private function addApp(): Application
    {
        $class = Application::classFromName(self::APP_NAME);
        if (! class_exists($class, false)) {
            class_alias(ItemAccessTestApp::class, $class);
        }
        File::ensureDirectoryExists(app_path('SupportedApps/'.self::APP_NAME));

        $app = new Application;
        $app->appid = 'item-access-test-app';
        $app->name = self::APP_NAME;
        $app->sha = 'item-access-test-sha';
        $app->icon = 'item-access-test.png';
        $app->enhanced = true;
        $app->save();

        return $app;
    }

    /**
     * Every route that pins an item or tag, as
     * [method, uri, data, type of the row, attributes it starts with].
     */
    public static function pinning(): array
    {
        return [
            'items pin' => ['POST', 'items/pin/{id}', [], 0, ['pinned' => 0]],
            'items unpin' => ['POST', 'items/unpin/{id}', [], 0],
            'items pintoggle' => ['POST', 'items/pintoggle/{id}', [], 0],
            'items pintoggle ajax' => ['POST', 'items/pintoggle/{id}/true/0', [], 0],
            'tags pintoggle' => ['POST', 'items/pintoggle/{id}/true/0', [], 1],
        ];
    }

    /**
     * Every route that deletes an item or tag, listed the same way.
     */
    public static function deletions(): array
    {
        return [
            'items destroy' => ['DELETE', 'items/{id}', [], 0],
            'items destroy for good' => ['DELETE', 'items/{id}', ['force' => 1], 0],
            'tags destroy' => ['DELETE', 'tags/{id}', [], 1],
            'tags destroy for good' => ['DELETE', 'tags/{id}', ['force' => 1], 1],
        ];
    }

    /**
     * Every route that edits or deletes an item or tag.
     */
    public static function edits(): array
    {
        $item = ['title' => 'Changed', 'url' => 'http://changed.test', 'appid' => 'null', 'tags' => [0]];

        return self::deletions() + [
            'items update' => ['PATCH', 'items/{id}', $item, 0],
            'tags update' => ['PATCH', 'tags/{id}', ['title' => 'Changed'], 1],
        ];
    }

    /**
     * Every route that changes one item or tag.
     */
    public static function changes(): array
    {
        return self::pinning() + self::edits();
    }

    /**
     * Every route that brings a row back from the trash.
     */
    public static function restores(): array
    {
        return [
            'items restore' => ['POST', 'items/restore/{id}', [], 0],
            'tags restore' => ['POST', 'tag/restore/{id}', [], 1],
        ];
    }

    /**
     * Every route that changes a row in the trash.
     */
    public static function trashChanges(): array
    {
        return self::restores() + [
            'items destroy for good' => ['DELETE', 'items/{id}', ['force' => 1], 0],
            'tags destroy for good' => ['DELETE', 'tags/{id}', ['force' => 1], 1],
        ];
    }

    private function change(string $method, string $uri, array $data, int $id): TestResponse
    {
        return $this->{strtolower($method)}(str_replace('{id}', $id, $uri), $data);
    }

    private function assertRefused(string $method, string $uri, array $data, int $id, int $status = 403): void
    {
        $before = [DB::table('items')->get()->all(), DB::table('item_tag')->get()->all()];

        $this->change($method, $uri, $data, $id)->assertStatus($status);

        $this->assertEquals($before, [DB::table('items')->get()->all(), DB::table('item_tag')->get()->all()]);
    }

    private function assertChanges(string $method, string $uri, array $data, int $id): void
    {
        $before = $this->stored($id);

        $this->assertContains($this->change($method, $uri, $data, $id)->status(), [200, 302]);

        $this->assertNotEquals($before, $this->stored($id));
    }

    /**
     * The home tag
     */
    #[DataProvider('edits')]
    public function test_other_users_do_not_edit_or_delete_the_home_tag(string $method, string $uri, array $data, int $type): void
    {
        $this->actAsUser($this->user->id);
        $this->assertRefused($method, $uri, $data, 0);

        // Nor when it was once saved as theirs
        DB::table('items')->where('id', 0)->update(['user_id' => $this->user->id]);
        $this->assertRefused($method, $uri, $data, 0);
    }

    #[DataProvider('deletions')]
    public function test_nobody_deletes_the_home_tag(string $method, string $uri, array $data, int $type): void
    {
        $this->actAsUser(1);
        $this->assertRefused($method, $uri, $data, 0);

        $this->actAsAdminRole();
        $this->assertRefused($method, $uri, $data, 0);
    }

    public function test_the_item_form_does_not_edit_the_home_tag(): void
    {
        [$method, $uri, $data] = self::edits()['items update'];

        $this->get('items/0/edit')->assertStatus(404);
        $this->assertRefused($method, $uri, $data, 0, 404);

        $this->actAsAdminRole();
        $this->get('items/0/edit')->assertStatus(404);
        $this->assertRefused($method, $uri, $data, 0, 404);
    }

    public function test_only_the_admin_opens_the_home_tag_in_the_tag_form(): void
    {
        $form = 'action="'.route('tags.update', 0).'"';

        $this->get('tags/0/edit')->assertStatus(200)
            ->assertSee($form, false)
            ->assertSee('value="'.__('app.dashboard').'"', false);

        $this->actAsUser($this->user->id);
        $this->get('tags/0/edit')->assertStatus(403);

        $this->actAsAdminRole();
        $this->get('tags/0/edit')->assertStatus(200)->assertSee($form, false);
    }

    /**
     * Titles for the home tag, with the one that is stored
     */
    public static function homeTitles(): array
    {
        return [
            'a new title' => ['Start', 'Start'],
            'the title of another tag' => ['Media', 'Media'],
            'a title no address can be made from' => ['!!!', '!!!'],
            'a zero' => ['0', '0'],
            'the title the form shows' => ['Home dashboard', 'app.dashboard'],
        ];
    }

    private function editHomeTag(string $title): void
    {
        $form = ['title' => $title, 'colour' => '#112233', 'icon' => 'icons/home.png', 'pinned' => '1'];
        $other = ['url' => 'http://other.test', 'type' => '0', 'user_id' => '1', 'description' => '{"enabled":true}', 'order' => '7'];

        $this->patch('tags/0', $form + $other)->assertRedirect(route('dash'))->assertSessionHasNoErrors();
    }

    /**
     * The home tag has its new look, and the dashboard still finds the items
     * under it in every mode, the ones added after the edit included.
     */
    private function assertHomeTagWorks(string $storedTitle, string $shownTitle): void
    {
        $home = $this->stored(0);
        $this->assertSame(
            [$storedTitle, '#112233', 'icons/home.png', 1, 1, 0, null, 0],
            [$home->title, $home->colour, $home->icon, (int) $home->pinned, (int) $home->type, (int) $home->user_id, $home->description, (int) $home->order]
        );

        $this->post('items', [
            'title' => 'Added Later', 'url' => 'http://later.test', 'appid' => 'null', 'pinned' => 1, 'tags' => ['0'], 'role' => 'admin',
        ])->assertRedirect(route('dash'));
        $filed = $this->addRow(1, ['title' => 'Filed Later', 'role' => 'admin']);
        $this->post('tag/add/0/'.$filed->id)->assertStatus(200)->assertSee('1');

        foreach (['folders', 'tags', 'categories'] as $mode) {
            $this->treatTagsAs($mode);
            $page = $this->get('/')->assertStatus(200);
            foreach (['On Home', 'Added Later', 'Filed Later'] as $title) {
                $page->assertSee('data-name="'.$title.'"', false);
            }
            if ($mode === 'tags') {
                $page->assertSee('data-tag="tag-0-dash">'.$shownTitle.'<', false)
                    ->assertSee('class="item-container tag-0-dash" data-name="On Home"', false);
            } else {
                $page->assertSee('data-name="'.$shownTitle.'"', false);
            }
        }
    }

    #[DataProvider('homeTitles')]
    public function test_the_dashboard_works_after_user_1_edits_the_home_tag(string $title, string $stored): void
    {
        $this->addTag('Media', ['user_id' => 1]);
        $this->addItemForRole('On Home', 'admin');

        $this->editHomeTag($title);

        $this->assertHomeTagWorks($stored, $title);
    }

    public function test_the_dashboard_works_after_the_admin_role_edits_the_home_tag(): void
    {
        $this->addItemForRole('On Home', 'admin', 0, ['user_id' => 0]);
        $this->actAsAdminRole();

        $this->editHomeTag('Start');

        // The rows this adds are those of user 1, who can have the role too
        $this->actAsUser(1);
        $this->assertHomeTagWorks('Start', 'Start');
    }

    public function test_the_item_form_lists_the_home_tag_by_its_title(): void
    {
        $item = $this->addItemForRole('On Home', null, 0, ['user_id' => 1]);
        $pages = ['items/create', 'items/'.$item->id.'/edit'];
        $option = fn (string $title) => '<option value="0" selected="selected">'.$title.'</option>';

        foreach ($pages as $page) {
            $this->get($page)->assertStatus(200)->assertSee($option(__('app.dashboard')), false);
        }

        $this->editHomeTag('Start');
        foreach ($pages as $page) {
            $this->get($page)->assertStatus(200)->assertSee($option('Start'), false);
        }

        // It can be chosen from the trash as well
        $this->trash(0);
        $this->get('items/create')->assertStatus(200)->assertSee($option('Start'), false);
    }

    public function test_a_title_that_is_a_list_is_refused(): void
    {
        $before = $this->stored(0);

        $this->patch('tags/0', ['title' => ['Start'], 'pinned' => '1'])->assertSessionHasErrors('title');
        $this->assertEquals($before, $this->stored(0));

        $this->post('tags', ['title' => ['Start'], 'pinned' => '1'])->assertSessionHasErrors('title');
        $this->assertSame(1, DB::table('items')->where('type', 1)->count());
    }

    public function test_the_home_tag_does_not_take_the_page_of_another_tag(): void
    {
        $tag = $this->addTag('Media', ['user_id' => 1]);
        $this->addItemForRole('In Media', null, $tag->id);
        $this->addItemForRole('On Home', null);

        $this->editHomeTag('Media');
        $this->get('tag/media')->assertStatus(200)
            ->assertSee('data-name="In Media"', false)
            ->assertDontSee('data-name="On Home"', false);

        // With an address of its own it has a page as well
        $this->editHomeTag('Start');
        $this->get('tag/start')->assertStatus(200)->assertSee('data-name="On Home"', false);
    }

    public function test_the_dashboard_offers_only_the_admin_to_edit_the_home_tag(): void
    {
        DB::table('items')->where('id', 0)->update(['pinned' => 1]);
        $tile = 'data-name="'.__('app.dashboard').'"';
        $link = 'href="'.route('tags.edit', 0).'"';

        $this->get('/')->assertSee($tile, false)->assertSee($link, false);

        $this->actAsUser($this->user->id);
        $this->get('/')->assertSee($tile, false)->assertDontSee($link, false);

        $this->addItemForRole('On Home', 'admin', 0, ['user_id' => 0]);
        $this->actAsAdminRole();
        $this->get('/')->assertSee($tile, false)->assertSee($link, false);
    }

    #[DataProvider('pinning')]
    public function test_other_users_do_not_pin_the_home_tag(string $method, string $uri, array $data, int $type, array $attributes = []): void
    {
        DB::table('items')->where('id', 0)->update($attributes + ['pinned' => 1]);
        $this->actAsUser($this->user->id);

        $this->assertRefused($method, $uri, $data, 0);
    }

    #[DataProvider('pinning')]
    public function test_user_1_pins_the_home_tag(string $method, string $uri, array $data, int $type, array $attributes = []): void
    {
        DB::table('items')->where('id', 0)->update($attributes + ['pinned' => 1]);

        $this->assertChanges($method, $uri, $data, 0);
    }

    #[DataProvider('pinning')]
    public function test_the_admin_role_pins_the_home_tag(string $method, string $uri, array $data, int $type, array $attributes = []): void
    {
        DB::table('items')->where('id', 0)->update($attributes + ['pinned' => 1]);
        $this->actAsAdminRole();

        $this->assertChanges($method, $uri, $data, 0);
    }

    #[DataProvider('trashChanges')]
    public function test_other_users_leave_a_trashed_home_tag_in_the_trash(string $method, string $uri, array $data, int $type): void
    {
        $this->trash(0);
        $this->actAsUser($this->user->id);

        $this->assertRefused($method, $uri, $data, 0);
    }

    #[DataProvider('restores')]
    public function test_the_admin_restores_a_trashed_home_tag(string $method, string $uri, array $data, int $type): void
    {
        $this->trash(0);
        $this->change($method, $uri, $data, 0)->assertStatus(302);
        $this->assertNull($this->stored(0)->deleted_at);

        $this->trash(0);
        $this->actAsAdminRole();
        $this->change($method, $uri, $data, 0)->assertStatus(302);
        $this->assertNull($this->stored(0)->deleted_at);
    }

    public function test_an_update_leaves_a_trashed_home_tag_in_the_trash(): void
    {
        $this->trash(0);

        // What an update runs on the first request
        $this->seed();

        $this->assertNotNull($this->stored(0)->deleted_at);
        $this->assertSame(1, DB::table('items')->where('type', 1)->count());
    }

    public function test_nobody_deletes_a_trashed_home_tag_for_good(): void
    {
        $this->trash(0);

        foreach (['items/{id}', 'tags/{id}'] as $uri) {
            $this->actAsUser(1);
            $this->assertRefused('DELETE', $uri, ['force' => 1], 0);
        }

        $this->actAsAdminRole();
        foreach (['items/{id}', 'tags/{id}'] as $uri) {
            $this->assertRefused('DELETE', $uri, ['force' => 1], 0);
        }
    }

    /**
     * The routes already refuse a visitor without the admin role, so this asks
     * the rule itself, which the pages every role sees go by.
     */
    public function test_in_roles_mode_only_the_admin_role_changes_or_deletes_a_row(): void
    {
        $this->actAsUser(1);
        $home = Item::find(0);
        $own = $this->addRow(1);
        $this->enableRolesMode();

        foreach (['media' => false, 'media,admin' => true] as $roles => $admin) {
            request()->headers->set(self::ROLES_HEADER, $roles);
            $this->assertSame($admin, $home->isChangeable());
            $this->assertFalse($home->isDeletable());
            $this->assertSame($admin, $own->isChangeable());
            $this->assertSame($admin, $own->isDeletable());
        }
    }

    public function test_only_the_admin_gets_the_home_tag_in_the_pin_list(): void
    {
        $link = 'data-url="'.route('items.pintoggle', [0, 'true', 0]).'"';
        $page = fn () => (string) $this->withViewErrors([])->view('layouts.app', ['all_apps' => Item::whereKey(0)->get()]);

        $this->assertStringContainsString($link, $page());

        $this->actAsUser($this->user->id);
        $this->assertStringNotContainsString($link, $page());
    }

    public function test_the_trash_offers_only_the_admin_to_restore_the_home_tag(): void
    {
        $this->get('tags?trash=1')->assertStatus(200)->assertDontSee(route('tags.restore', 0), false);
        $this->trash(0);

        foreach ([$this->user->id => false, 1 => true] as $user => $admin) {
            $this->actAsUser($user);
            $response = $this->get('tags?trash=1')->assertStatus(200)
                ->assertDontSee('"'.route('tags.destroy', 0).'"', false);
            $admin
                ? $response->assertSee(route('tags.restore', 0), false)
                : $response->assertDontSee(route('tags.restore', 0), false);
        }
    }

    public function test_users_file_their_items_under_the_home_tag(): void
    {
        $this->actAsUser($this->user->id);
        $item = $this->addRow($this->user->id);

        $this->post('tag/add/0/'.$item->id)->assertStatus(200)->assertSee('1');
        $this->assertDatabaseHas('item_tag', ['item_id' => $item->id, 'tag_id' => 0]);

        $this->post('items', ['title' => 'On Home', 'url' => 'http://home.test', 'appid' => 'null', 'tags' => [0]])
            ->assertRedirect(route('dash'));
        $created = DB::table('items')->where('title', 'On Home')->value('id');
        $this->assertDatabaseHas('item_tag', ['item_id' => $created, 'tag_id' => 0]);
    }

    /**
     * Shared rows
     */
    #[DataProvider('changes')]
    public function test_a_shared_row_is_read_only_for_other_users(string $method, string $uri, array $data, int $type, array $attributes = []): void
    {
        $row = $this->addRow(0, $attributes + ['type' => $type]);
        $this->actAsUser($this->user->id);

        $this->assertRefused($method, $uri, $data, $row->id);
    }

    #[DataProvider('trashChanges')]
    public function test_a_shared_row_in_the_trash_is_read_only_for_other_users(string $method, string $uri, array $data, int $type): void
    {
        $row = $this->addRow(0, ['type' => $type]);
        $this->trash($row->id);
        $this->actAsUser($this->user->id);

        $this->assertRefused($method, $uri, $data, $row->id);
    }

    #[DataProvider('changes')]
    public function test_user_1_changes_a_shared_row(string $method, string $uri, array $data, int $type, array $attributes = []): void
    {
        $row = $this->addRow(0, $attributes + ['type' => $type]);

        $this->assertChanges($method, $uri, $data, $row->id);
    }

    #[DataProvider('trashChanges')]
    public function test_user_1_changes_a_shared_row_in_the_trash(string $method, string $uri, array $data, int $type): void
    {
        $row = $this->addRow(0, ['type' => $type]);
        $this->trash($row->id);

        $this->assertChanges($method, $uri, $data, $row->id);
    }

    #[DataProvider('changes')]
    public function test_the_admin_role_changes_a_shared_row(string $method, string $uri, array $data, int $type, array $attributes = []): void
    {
        $row = $this->addRow(0, $attributes + ['type' => $type]);
        $this->actAsAdminRole();

        $this->assertChanges($method, $uri, $data, $row->id);
    }

    public function test_a_shared_item_is_filed_only_by_those_who_may_change_it(): void
    {
        $item = $this->addRow(0);
        $tag = $this->addRow($this->user->id, ['type' => 1]);
        $shared = $this->addRow(0, ['type' => 1]);

        $this->actAsUser($this->user->id);
        $this->post("tag/add/{$tag->id}/{$item->id}")->assertStatus(403);
        $this->assertDatabaseMissing('item_tag', ['item_id' => $item->id]);

        $this->actAsUser(1);
        $this->post("tag/add/{$shared->id}/{$item->id}")->assertStatus(200)->assertSee('1');
        $this->assertDatabaseHas('item_tag', ['item_id' => $item->id, 'tag_id' => $shared->id]);
    }

    public function test_users_file_their_items_under_a_shared_tag(): void
    {
        $item = $this->addRow($this->user->id);
        $tag = $this->addRow(0, ['type' => 1]);
        $this->actAsUser($this->user->id);

        $this->post("tag/add/{$tag->id}/{$item->id}")->assertStatus(200)->assertSee('1');

        $this->assertDatabaseHas('item_tag', ['item_id' => $item->id, 'tag_id' => $tag->id]);
    }

    public function test_an_item_is_filed_only_under_tags_the_user_can_see(): void
    {
        $own = $this->addRow($this->user->id, ['type' => 1]);
        $shared = $this->addRow(0, ['type' => 1]);
        $others = $this->addRow(1, ['type' => 1]);
        $item = $this->addRow($this->user->id);
        $this->trash(0);
        $data = [
            'title' => 'Filed',
            'url' => 'http://filed.test',
            'appid' => 'null',
            'tags' => [0, $own->id, $shared->id, $others->id, $item->id, 999999],
        ];
        $this->actAsUser($this->user->id);

        $this->post('items', $data)->assertRedirect(route('dash'));
        $this->patch('items/'.$item->id, $data)->assertRedirect(route('dash'));

        foreach (DB::table('items')->where('title', 'Filed')->pluck('id') as $id) {
            $tags = DB::table('item_tag')->where('item_id', $id)->orderBy('tag_id')->pluck('tag_id')->all();
            $this->assertSame([0, $own->id, $shared->id], $tags);
        }
    }

    public function test_an_imported_item_is_filed_only_under_tags_the_user_can_see(): void
    {
        $shared = $this->addRow(0, ['type' => 1, 'title' => 'Shared']);
        $others = $this->addRow(1, ['type' => 1, 'title' => 'Media']);
        $data = ['url' => 'http://filed.test', 'appid' => 'null', 'tags' => [0, 'Shared', 'Media']];
        $this->actAsUser($this->user->id);

        $this->postJson('api/item', ['title' => 'Home is shared'] + $data)->assertStatus(200);
        // As on installs where the home tag was once saved for one user
        DB::table('items')->where('id', 0)->update(['user_id' => 1]);
        $this->postJson('api/item', ['title' => 'Home is not shared'] + $data)->assertStatus(200);

        $own = DB::table('items')->where(['title' => 'Media', 'user_id' => $this->user->id])->sole()->id;
        $this->assertNotSame($others->id, $own);
        foreach (['Home is shared' => [0, $shared->id, $own], 'Home is not shared' => [$shared->id, $own]] as $title => $expected) {
            $id = DB::table('items')->where('title', $title)->value('id');
            $tags = DB::table('item_tag')->where('item_id', $id)->orderBy('tag_id')->pluck('tag_id')->all();
            $this->assertSame($expected, $tags, $title);
        }
    }

    public function test_a_tag_id_that_is_not_a_number_is_not_the_home_tag(): void
    {
        foreach (['Word' => ['media'], 'Blank' => [''], 'Fraction' => ['0.5'], 'List' => [['0']]] as $title => $tags) {
            $this->post('items', ['title' => $title, 'url' => 'http://filed.test', 'appid' => 'null', 'tags' => $tags])
                ->assertRedirect(route('dash'));

            $id = DB::table('items')->where('title', $title)->value('id');
            $this->assertDatabaseMissing('item_tag', ['item_id' => $id]);
        }
    }

    public function test_saving_an_item_keeps_it_under_its_tags_in_the_trash(): void
    {
        $tag = $this->addRow(1, ['type' => 1]);
        $dropped = $this->addRow(1, ['type' => 1]);
        $item = $this->addItemForRole('Plex', null, $tag->id);
        $item->parents()->attach([0, $dropped->id]);
        $this->trash($tag->id);

        // The form only offers the home tag and the tags that are not in the trash
        $data = ['title' => 'Plex', 'url' => 'http://plex.test', 'appid' => 'null', 'tags' => ['0']];
        $this->patch('items/'.$item->id, $data)->assertRedirect(route('dash'));

        $tags = DB::table('item_tag')->where('item_id', $item->id)->orderBy('tag_id')->pluck('tag_id')->all();
        $this->assertSame([0, $tag->id], $tags);
    }

    /**
     * Own rows, and those of another user
     */
    #[DataProvider('changes')]
    public function test_users_change_their_own_rows(string $method, string $uri, array $data, int $type, array $attributes = []): void
    {
        $row = $this->addRow($this->user->id, $attributes + ['type' => $type]);
        $this->actAsUser($this->user->id);

        $this->assertChanges($method, $uri, $data, $row->id);
    }

    #[DataProvider('trashChanges')]
    public function test_users_change_their_own_rows_in_the_trash(string $method, string $uri, array $data, int $type): void
    {
        $row = $this->addRow($this->user->id, ['type' => $type]);
        $this->trash($row->id);
        $this->actAsUser($this->user->id);

        $this->assertChanges($method, $uri, $data, $row->id);
    }

    #[DataProvider('changes')]
    public function test_another_users_row_is_not_found(string $method, string $uri, array $data, int $type, array $attributes = []): void
    {
        $row = $this->addRow(1, $attributes + ['type' => $type]);
        $before = $this->stored($row->id);
        $this->actAsUser($this->user->id);

        $this->change($method, $uri, $data, $row->id)->assertStatus(404);

        $this->assertEquals($before, $this->stored($row->id));
    }

    /**
     * Reordering
     */
    public function test_reordering_moves_only_the_rows_the_user_may_change(): void
    {
        $first = $this->addRow($this->user->id, ['order' => 20]);
        $shared = $this->addRow(0, ['order' => 21]);
        $second = $this->addRow($this->user->id, ['order' => 22]);
        DB::table('items')->where('id', 0)->update(['order' => 23]);
        $order = ['order' => [$second->id, $shared->id, 0, $first->id]];

        $this->actAsUser($this->user->id);
        $this->post('order', $order)->assertStatus(200);

        $this->assertSame(0, $this->stored($second->id)->order);
        $this->assertSame(21, $this->stored($shared->id)->order);
        $this->assertSame(23, $this->stored(0)->order);
        $this->assertSame(24, $this->stored($first->id)->order);

        $this->actAsUser(1);
        $this->post('order', $order)->assertStatus(200);

        $this->assertSame(1, $this->stored($shared->id)->order);
        $this->assertSame(2, $this->stored(0)->order);

        DB::table('items')->where('id', 0)->update(['order' => 23]);
        $this->actAsAdminRole();
        $this->post('order', $order)->assertStatus(200);

        $this->assertSame(2, $this->stored(0)->order);
    }

    public function test_the_dash_keeps_the_order_a_user_dragged_their_tiles_into(): void
    {
        $tiles = [];
        foreach (['Shared 1' => 5, 'Shared 2' => 6, 'Own 1' => 7, 'Own 2' => 8] as $title => $order) {
            $userId = str_starts_with($title, 'Own') ? $this->user->id : 0;
            $tiles[$title] = $this->addItemForRole($title, null, 0, ['user_id' => $userId, 'order' => $order])->id;
        }
        $dragged = ['Shared 1', 'Shared 2', 'Own 2', 'Own 1'];

        $this->actAsUser($this->user->id);
        $this->post('order', ['order' => array_map(fn ($title) => $tiles[$title], $dragged)])->assertStatus(200);

        $this->get('/')->assertSeeInOrder(array_map(fn ($title) => 'data-name="'.$title.'"', $dragged), false);
    }

    /**
     * Stored config
     */
    public function test_a_shared_row_is_refused_before_its_fields_are_checked(): void
    {
        $item = $this->addRow(0);
        $tag = $this->addRow(0, ['type' => 1]);
        $data = ['title' => 'Changed', 'url' => 'javascript:void(0)', 'colour' => 'red', 'appid' => 'null'];

        $this->actAsUser($this->user->id);
        $this->assertRefused('PATCH', 'items/{id}', $data, $item->id);
        $this->assertRefused('PATCH', 'tags/{id}', $data, $tag->id);

        $this->actAsUser(1);
        $this->patch('items/'.$item->id, $data)->assertSessionHasErrors(['url', 'colour']);
        $this->patch('tags/'.$tag->id, $data)->assertSessionHasErrors('colour');
    }

    public function test_only_those_who_may_change_a_shared_item_open_its_edit_form(): void
    {
        $item = $this->addRow(0, ['description' => self::CONFIG]);
        $tag = $this->addRow(0, ['type' => 1]);

        $this->actAsUser($this->user->id);
        $this->get("items/{$item->id}/edit")->assertStatus(403)->assertDontSee('stored-key');
        $this->get("tags/{$tag->id}/edit")->assertStatus(403);

        $this->actAsUser(1);
        $this->get("items/{$item->id}/edit")->assertStatus(200);
        $this->get("tags/{$tag->id}/edit")->assertStatus(200);

        $this->actAsAdminRole();
        $this->get("items/{$item->id}/edit")->assertStatus(200);
        $this->get("tags/{$tag->id}/edit")->assertStatus(200);
    }

    public function test_an_edit_form_of_a_missing_row_is_not_found(): void
    {
        $this->get('items/999999/edit')->assertStatus(404);
        $this->get('tags/999999/edit')->assertStatus(404);
    }

    public function test_appload_gives_a_shared_items_config_only_to_those_who_may_change_it(): void
    {
        $app = $this->addApp();
        $shared = $this->addRow(0, ['appid' => $app->appid, 'description' => self::CONFIG]);
        $own = $this->addRow($this->user->id, ['appid' => $app->appid, 'description' => self::CONFIG]);

        $this->actAsUser($this->user->id);
        $response = $this->post('appload', ['app' => $app->appid, 'item_id' => $shared->id])->assertStatus(200);
        $this->assertNull($response->json('appvalue'));
        $this->assertNotNull($response->json('custom'));
        $this->assertStringContainsString(
            'stored-key',
            $this->post('appload', ['app' => $app->appid, 'item_id' => $own->id])->json('appvalue')
        );

        $this->actAsUser(1);
        $this->assertStringContainsString(
            'stored-key',
            $this->post('appload', ['app' => $app->appid, 'item_id' => $shared->id])->json('appvalue')
        );
    }

    public function test_test_config_uses_a_shared_items_password_only_for_those_who_may_change_it(): void
    {
        $app = $this->addApp();
        $item = $this->addRow(0, [
            'appid' => $app->appid,
            'class' => Application::classFromName(self::APP_NAME),
            'url' => 'http://app.test',
            'description' => self::CONFIG,
        ]);
        $data = ['type' => $app->appid, 'id' => $item->id, 'url' => 'http://app.test', 'password' => ''];

        $this->actAsUser($this->user->id);
        $this->post('test_config', ['data' => $data])->assertStatus(200);
        $this->assertNull(ItemAccessTestApp::$tested->password);

        $this->actAsUser(1);
        $this->post('test_config', ['data' => $data])->assertStatus(200);
        $this->assertSame('stored-password', ItemAccessTestApp::$tested->password);
    }

    private function addSharedItemWithConfig(Application $app): Item
    {
        return $this->addRow(0, [
            'appid' => $app->appid,
            'class' => Application::classFromName(self::APP_NAME),
            'url' => 'http://app.test',
            'description' => self::CONFIG,
        ]);
    }

    public function test_appload_never_gives_a_shared_items_password(): void
    {
        $app = $this->addApp();
        $item = $this->addSharedItemWithConfig($app);

        foreach ([$this->user->id => null, 1 => '{"enabled":true,"apikey":"stored-key"}'] as $user => $config) {
            $this->actAsUser($user);
            $with = $this->post('appload', ['app' => $app->appid, 'item_id' => $item->id])->assertStatus(200);
            $this->assertSame($config, $with->json('appvalue'));

            foreach ([[], ['item_id' => '']] as $itemId) {
                $without = $this->post('appload', ['app' => $app->appid] + $itemId)->assertStatus(200);
                $this->assertNull($without->json('appvalue'));
                $this->assertNotNull($without->json('custom'));
            }
        }
    }

    /**
     * Whichever address is tested, the answer does not tell them whether the
     * item has a password.
     */
    public function test_a_connection_test_has_no_shared_password_for_those_who_may_not_change_the_item(): void
    {
        $app = $this->addApp();
        $item = $this->addSharedItemWithConfig($app);
        $this->actAsUser($this->user->id);

        foreach (['http://app.test', 'http://other.test'] as $url) {
            foreach (['' => null, '*****' => '*****'] as $sent => $tested) {
                ItemAccessTestApp::$tested = null;
                $data = ['type' => $app->appid, 'id' => $item->id, 'url' => $url, 'password' => $sent];

                $this->post('test_config', ['data' => $data])->assertStatus(200)->assertContent('');

                $this->assertSame($tested, ItemAccessTestApp::$tested->password);
            }
        }

        // Those who may change it are asked for the password at another address
        ItemAccessTestApp::$tested = null;
        $this->actAsUser(1);
        $this->post('test_config', ['data' => $data])->assertStatus(200)
            ->assertContent(__('app.alert.error.password_again'));
        $this->assertNull(ItemAccessTestApp::$tested);
    }

    public function test_only_those_who_may_change_a_shared_item_save_it_with_its_password(): void
    {
        $app = $this->addApp();
        $item = $this->addSharedItemWithConfig($app);
        $save = fn (string $url) => $this->patch('items/'.$item->id, [
            'title' => 'Saved',
            'url' => $url,
            'appid' => $app->appid,
            'tags' => [0],
            'config' => ['enabled' => '1', 'password' => ''],
        ]);

        $this->actAsUser($this->user->id);
        $before = $this->stored($item->id);
        foreach (['http://app.test', 'http://other.test'] as $url) {
            $save($url)->assertStatus(403)->assertSessionMissing(['success', 'errors']);
            $this->assertEquals($before, $this->stored($item->id));
        }

        $this->actAsUser(1);
        $save('http://app.test')->assertRedirect(route('dash'))->assertSessionHasNoErrors();
        $this->assertSame('stored-password', json_decode($this->stored($item->id)->description)->password);
        $save('http://other.test')->assertRedirect(route('items.edit', $item->id))->assertSessionHasErrors('password');
        $this->assertNull(json_decode($this->stored($item->id)->description)->password);
    }

    public function test_exports_hold_a_shared_items_config_only_for_those_who_may_change_it(): void
    {
        $this->addRow(0, ['title' => 'Shared', 'url' => 'http://shared.test', 'description' => self::CONFIG]);
        $this->addRow($this->user->id, ['title' => 'Own', 'description' => self::CONFIG]);

        $this->actAsUser($this->user->id);
        foreach ([$this->get('api/item')->assertStatus(200)->json(), $this->zipExport()] as $rows) {
            $rows = collect($rows)->keyBy('title');
            $this->assertSame('http://shared.test', $rows['Shared']['url']);
            $this->assertNull($rows['Shared']['description']);
            $this->assertSame(self::CONFIG, $rows['Own']['description']);
        }

        $this->actAsUser(1);
        foreach ([$this->get('api/item')->assertStatus(200)->json(), $this->zipExport()] as $rows) {
            $this->assertSame(self::CONFIG, collect($rows)->keyBy('title')['Shared']['description']);
        }
    }

    private function zipExport(): array
    {
        $zip = new ZipArchive;
        $zip->open($this->get(route('items.export.backup'))->assertStatus(200)->getFile()->getPathname());
        $rows = json_decode($zip->getFromName('HeimdallExport.json'), true);
        $zip->close();

        return $rows;
    }

    /**
     * Pages
     */
    public function test_pages_offer_changes_only_to_those_who_may_make_them(): void
    {
        $item = $this->addItemForRole('Shared Item', null, 0, ['user_id' => 0]);
        $tag = $this->addRow(0, ['title' => 'Shared Tag', 'type' => 1]);
        $own = $this->addItemForRole('Own Item', null, 0, ['user_id' => $this->user->id]);
        $trashedItem = $this->addRow(0, ['title' => 'Trashed Item']);
        $trashedTag = $this->addRow(0, ['title' => 'Trashed Tag', 'type' => 1]);
        $this->trash($trashedItem->id);
        $this->trash($trashedTag->id);

        // Page => [title it shows, links that change the shared row]
        $pages = [
            '/' => ['Shared Item', [route('items.edit', $item->id), route('items.pintoggle', $item->id)]],
            '/items' => ['Shared Item', [route('items.edit', $item->id), '"'.route('items.destroy', $item->id).'"']],
            '/tags' => ['Shared Tag', [route('tags.edit', $tag->id), '"'.route('tags.destroy', $tag->id).'"']],
            '/items?trash=1' => ['Trashed Item', [route('items.restore', $trashedItem->id), '"'.route('items.destroy', $trashedItem->id).'"']],
            '/tags?trash=1' => ['Trashed Tag', [route('tags.restore', $trashedTag->id), '"'.route('tags.destroy', $trashedTag->id).'"']],
        ];

        foreach ([$this->user->id => 'assertDontSee', 1 => 'assertSee'] as $user => $assert) {
            $this->actAsUser($user);
            foreach ($pages as $page => [$title, $links]) {
                $response = $this->get($page)->assertStatus(200)->assertSee($title);
                foreach ($links as $link) {
                    $response->$assert($link, false);
                }
            }
        }

        $this->actAsUser($this->user->id);
        $this->get('/')
            ->assertSee(route('items.edit', $own->id), false)
            ->assertSee(route('items.pintoggle', $own->id), false);
    }

    /**
     * A public dashboard shows its pinned items to everyone. Its controls are
     * for the logged in user, and only on the rows that user may change.
     */
    public function test_a_public_dashboard_offers_its_user_only_the_rows_they_may_change(): void
    {
        $shared = $this->addItemForRole('Shared Item', null, 0, ['user_id' => 0]);
        $own = $this->addItemForRole('Own Item', null, 0, ['user_id' => $this->user->id]);
        $this->user->forceFill(['password' => 'secret', 'public_front' => 1])->save();
        $this->actAsUser($this->user->id);

        $changes = fn (Item $item) => [route('items.edit', $item->id), route('items.pintoggle', $item->id)];
        $offers = function (array $offered, array $notOffered) {
            $response = $this->get('/')->assertStatus(200)->assertSee('Shared Item')->assertSee('Own Item');
            foreach ($offered as $link) {
                $response->assertSee($link, false);
            }
            foreach ($notOffered as $link) {
                $response->assertDontSee($link, false);
            }
        };

        $offers([], [...$changes($shared), ...$changes($own)]);

        $this->actingAs($this->user);
        $offers($changes($own), $changes($shared));
    }
}
