<?php

namespace Tests\Feature;

use App\Item;
use App\ItemTag;
use App\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Reverse-proxy roles mode (AUTH_ROLES_ENABLE).
 *
 * Heimdall has no session of its own in this mode: an upstream proxy
 * authenticates the visitor and forwards their roles in a header. Everything
 * the response contains is therefore decided by that header, so anything the
 * dashboard omits has to be omitted from the surrounding chrome as well.
 */
class DashRolesTest extends TestCase
{
    use InteractsWithRoles;
    use RefreshDatabase;

    /**
     * Helpers
     */

    private function getDashAs(string $callerRoles)
    {
        $this->enableRolesMode();

        return $this->get('/', $this->rolesHeaders($callerRoles));
    }

    private function treatTagsAs(string $mode): void
    {
        Setting::where('key', 'treat_tags_as')->update(['value' => $mode]);
    }

    /**
     * The leak: items the visitor has no role for
     */

    public function test_sidenav_pin_list_only_lists_items_the_visitor_has_a_role_for(): void
    {
        $this->seed();

        $this->addItemForRole('Plex', 'media');
        $theirs = $this->addItemForRole('Unifi Controller', 'admin');

        $response = $this->getDashAs('media');

        $response->assertStatus(200);
        $response->assertSee('Plex');
        // The title of an item this visitor cannot see must not appear
        // anywhere in the response, sidenav included.
        $response->assertDontSee('Unifi Controller');
        // Nor may the response hand out a state-changing link for it.
        $response->assertDontSee(route('items.pintoggle', [$theirs->id]), false);
    }

    public function test_sidenav_pin_list_is_empty_of_other_roles_items_when_the_visitor_has_none(): void
    {
        $this->seed();

        $this->addItemForRole('Unifi Controller', 'admin');
        $this->addItemForRole('Nzbget', 'admin');

        $response = $this->getDashAs('guest');

        $response->assertStatus(200);
        $response->assertDontSee('Unifi Controller');
        $response->assertDontSee('Nzbget');
    }

    /**
     * The pin control
     */

    public function test_pin_item_control_is_hidden_from_non_admin_roles(): void
    {
        $this->seed();

        $this->addItemForRole('Plex', 'media');

        $response = $this->getDashAs('media');

        $response->assertStatus(200);
        // #config-buttons is already gated on the admin role; #add-item opens
        // the sidenav pin list, so both it and the list have to be gated with
        // it. Pinning is global state in roles mode, not a per-visitor
        // preference, so it is an admin action however few items are listed.
        $response->assertDontSee('id="config-buttons"', false);
        $response->assertDontSee('id="add-item"', false);
        $response->assertDontSee('id="pinlist"', false);
        $response->assertDontSee('items/pintoggle', false);
    }

    /**
     * Control cases: the admin role must keep everything
     */

    public function test_admin_role_still_sees_every_item_and_the_pin_control(): void
    {
        $this->seed();

        $this->addItemForRole('Plex', 'media');
        $theirs = $this->addItemForRole('Unifi Controller', 'admin');

        $response = $this->getDashAs('admin');

        $response->assertStatus(200);
        $response->assertSee('Unifi Controller');
        $response->assertSee('id="config-buttons"', false);
        $response->assertSee('id="add-item"', false);
        $response->assertSee('id="pinlist"', false);
        $response->assertSee(route('items.pintoggle', [$theirs->id]), false);
    }

    public function test_admin_keeps_the_pin_control_for_items_of_other_roles(): void
    {
        $this->seed();

        $other = $this->addItemForRole('Plex', 'media');

        $response = $this->getDashAs('admin');

        $response->assertStatus(200);
        // The pin list is how items get pinned and unpinned, so an admin needs
        // every item in it and not just the ones carrying the admin role.
        // Role-filtering the list itself would also close the leak, and would
        // quietly take away the admin's ability to unpin anything else.
        $response->assertSee('Plex');
        $response->assertSee(route('items.pintoggle', [$other->id]), false);
    }

    public function test_a_visitor_holding_several_roles_sees_all_of_them(): void
    {
        $this->seed();

        $this->addItemForRole('Plex', 'media');
        $this->addItemForRole('Nzbget', 'downloads');
        $this->addItemForRole('Unifi Controller', 'admin');

        $response = $this->getDashAs('media,downloads');

        $response->assertStatus(200);
        $response->assertSee('Plex');
        $response->assertSee('Nzbget');
        $response->assertDontSee('Unifi Controller');
    }

    public function test_roles_are_trimmed_for_the_tiles(): void
    {
        $this->seed();

        $this->addItemForRole('Plex', 'media');
        $this->addItemForRole('Nzbget', 'downloads');

        $response = $this->getDashAs(' media , downloads');

        $response->assertStatus(200);
        $response->assertSee('Plex');
        $response->assertSee('Nzbget');
    }

    /**
     * The other "Treat Tags As" modes: how tags are presented must not change
     * which items a visitor gets
     */

    public function test_categories_mode_only_shows_items_the_visitor_has_a_role_for(): void
    {
        $this->seed();
        $this->treatTagsAs('categories');

        $tag = $this->addTag('Infrastructure');
        $this->addItemForRole('Internal Wiki', 'staff', $tag->id);
        $this->addItemForRole('Monitoring', 'operations', $tag->id);

        $response = $this->getDashAs('staff');

        $response->assertStatus(200);
        $response->assertSee('Infrastructure');
        $response->assertSee('Internal Wiki');
        $response->assertDontSee('Monitoring');
    }

    public function test_categories_mode_leaves_out_categories_without_items_for_the_visitor(): void
    {
        $this->seed();
        $this->treatTagsAs('categories');

        $this->addItemForRole('Internal Wiki', 'staff', $this->addTag('Office')->id);
        $this->addItemForRole('Monitoring', 'operations', $this->addTag('Infrastructure')->id);

        $response = $this->getDashAs('staff');

        $response->assertStatus(200);
        $response->assertSee('Office');
        $response->assertDontSee('Infrastructure');
    }

    public function test_categories_mode_leaves_out_categories_with_only_unpinned_items_for_the_visitor(): void
    {
        $this->seed();
        $this->treatTagsAs('categories');

        $tag = $this->addTag('Infrastructure');
        $this->addItemForRole('Monitoring', 'operations', $tag->id);
        $this->addItemForRole('Internal Wiki', 'staff', $tag->id)->update(['pinned' => 0]);

        $response = $this->getDashAs('staff');

        $response->assertStatus(200);
        $response->assertDontSee('Infrastructure');
    }

    public function test_categories_mode_does_not_use_the_role_of_the_tag(): void
    {
        $this->seed();
        $this->treatTagsAs('categories');

        $tag = $this->addTag('Infrastructure', ['role' => 'operations']);
        $this->addItemForRole('Internal Wiki', 'staff', $tag->id);

        $response = $this->getDashAs('staff');

        $response->assertStatus(200);
        $response->assertSee('Infrastructure');
        $response->assertSee('Internal Wiki');
    }

    public function test_tags_mode_only_shows_items_the_visitor_has_a_role_for(): void
    {
        $this->seed();
        $this->treatTagsAs('tags');

        $tag = $this->addTag('Infrastructure');
        $this->addItemForRole('Internal Wiki', 'staff', $tag->id);
        $this->addItemForRole('Monitoring', 'operations', $tag->id);

        $response = $this->getDashAs('staff');

        $response->assertStatus(200);
        $response->assertSee('Internal Wiki');
        $response->assertDontSee('Monitoring');
    }

    public function test_tags_mode_leaves_out_tags_without_items_for_the_visitor(): void
    {
        $this->seed();
        $this->treatTagsAs('tags');

        $this->addItemForRole('Internal Wiki', 'staff', $this->addTag('Office')->id);
        $this->addItemForRole('Monitoring', 'operations', $this->addTag('Infrastructure')->id);

        $response = $this->getDashAs('staff');

        $response->assertStatus(200);
        $response->assertSee('data-tag="tag-office"', false);
        $response->assertDontSee('Infrastructure');
    }

    public function test_folders_mode_leaves_out_folders_without_items_for_the_visitor(): void
    {
        $this->seed();
        $this->treatTagsAs('folders');

        $this->addItemForRole('Internal Wiki', 'staff', $this->addTag('Office')->id);
        $this->addItemForRole('Monitoring', 'operations', $this->addTag('Infrastructure')->id);
        $this->addItemForRole('Staff Rota', 'staff');

        $response = $this->getDashAs('staff');

        $response->assertStatus(200);
        $response->assertSee('Office');
        $response->assertSee('Staff Rota');
        $response->assertDontSee('Infrastructure');
    }

    /**
     * The seeder files every parentless row under the home tag when it first
     * creates it, so an old install can have tags there. The tag's own role
     * must not bring an empty folder back.
     */
    public function test_folders_mode_leaves_out_an_empty_folder_filed_under_the_home_tag(): void
    {
        $this->seed();
        $this->treatTagsAs('folders');

        $legacy = $this->addTag('Infrastructure', ['role' => 'staff']);
        ItemTag::factory()->create(['item_id' => $legacy->id, 'tag_id' => 0]);
        $this->addItemForRole('Monitoring', 'operations', $legacy->id);
        $pinned = $this->addItemForRole('Staff Rota', 'staff');
        $this->addItemForRole('Internal Wiki', 'staff');

        $this->getDashAs('staff')
            ->assertStatus(200)
            ->assertSee('Internal Wiki')
            ->assertDontSee('Infrastructure');
        $this->post('items/pintoggle/'.$pinned->id.'/true/0', [], $this->rolesHeaders('staff,admin'))
            ->assertStatus(200)
            ->assertSee('Internal Wiki')
            ->assertDontSee('Infrastructure');
        // Tiles for the visitor bring it back, once.
        $response = $this->getDashAs('staff,operations');
        $this->assertSame(1, substr_count($response->getContent(), 'data-name="Infrastructure"'));
    }

    public function test_a_pin_toggle_on_a_tag_page_keeps_the_tags_filed_under_it(): void
    {
        $this->seed();

        $parent = $this->addTag('Infrastructure');
        $nested = $this->addTag('Databases');
        ItemTag::factory()->create(['item_id' => $nested->id, 'tag_id' => $parent->id]);
        $item = $this->addItemForRole('Monitoring', null, $parent->id, ['pinned' => 0]);

        $this->get('tag/infrastructure')->assertSee('data-name="Databases"', false);
        $this->post('items/pintoggle/'.$item->id.'/true/'.$parent->id)
            ->assertStatus(200)
            ->assertSee('data-name="Monitoring"', false)
            ->assertSee('data-name="Databases"', false);
    }

    public function test_with_roles_disabled_folders_mode_shows_every_folder(): void
    {
        $this->seed();
        $this->treatTagsAs('folders');
        $this->addTag('Empty Folder');

        $this->get('/')->assertStatus(200)->assertSee('Empty Folder');
    }

    public function test_tag_page_only_shows_items_the_visitor_has_a_role_for(): void
    {
        $this->seed();

        $tag = $this->addTag('Infrastructure');
        $this->addItemForRole('Internal Wiki', 'staff', $tag->id);
        $this->addItemForRole('Monitoring', 'operations', $tag->id);

        $this->enableRolesMode();
        $response = $this->get('tag/infrastructure', $this->rolesHeaders('staff'));

        $response->assertStatus(200);
        $response->assertSee('Internal Wiki');
        $response->assertDontSee('Monitoring');
    }

    public function test_tag_page_tag_list_leaves_out_tags_without_items_for_the_visitor(): void
    {
        $this->seed();
        $this->treatTagsAs('tags');

        $office = $this->addTag('Office');
        $this->addItemForRole('Internal Wiki', 'staff', $office->id);
        $this->addItemForRole('Monitoring', 'operations', $this->addTag('Infrastructure')->id);

        $this->enableRolesMode();
        $response = $this->get('tag/office', $this->rolesHeaders('staff'));

        $response->assertStatus(200);
        $response->assertSee('data-tag="tag-office"', false);
        $response->assertDontSee('data-tag="tag-infrastructure"', false);
        $response->assertDontSee('Infrastructure');
    }

    public function test_tag_page_breadcrumbs_only_name_a_tag_with_tiles_for_the_visitor(): void
    {
        $this->seed();
        Setting::where('key', 'breadcrumbs')->update(['value' => '1']);

        $this->addItemForRole('Monitoring', 'operations', $this->addTag('Infrastructure')->id);
        $crumb = '<span>Infrastructure</span>';

        $this->enableRolesMode();

        $this->get('tag/infrastructure', $this->rolesHeaders('operations'))->assertSee($crumb, false);
        $this->get('tag/infrastructure', $this->rolesHeaders('admin'))->assertSee($crumb, false);
        $this->get('tag/infrastructure', $this->rolesHeaders('staff'))
            ->assertStatus(404)
            ->assertDontSee('Infrastructure');
    }

    public function test_a_tag_page_without_items_for_the_visitor_answers_like_an_unknown_one(): void
    {
        $this->seed();
        config(['app.debug' => false]);

        $tag = $this->addTag('Infrastructure');
        $this->addItemForRole('Monitoring', 'operations', $tag->id);
        $this->addItemForRole('Unpinned', 'staff', $tag->id, ['pinned' => 0]);

        $this->enableRolesMode();

        $hidden = $this->get('tag/infrastructure', $this->rolesHeaders('staff'))->assertStatus(404);
        $unknown = $this->get('tag/no-such-tag', $this->rolesHeaders('staff'))->assertStatus(404);
        $this->assertSame($unknown->getContent(), $hidden->getContent());

        $this->get('tag/infrastructure', $this->rolesHeaders('operations'))->assertStatus(200);
    }

    public function test_the_admin_role_opens_a_tag_page_without_items(): void
    {
        $this->seed();
        $this->addTag('Infrastructure');

        $this->enableRolesMode();

        $this->get('tag/infrastructure', $this->rolesHeaders('admin'))->assertStatus(200);
    }

    /**
     * The page of a tag without items for the visitor answers 404, so nothing
     * may link to it. The tag's own role does not count, as on the dash.
     */
    public function test_a_tag_filed_under_a_tag_is_only_shown_when_its_page_opens(): void
    {
        $this->seed();
        $this->treatTagsAs('categories');

        $parent = $this->addTag('Infrastructure');
        $this->addItemForRole('Internal Wiki', 'staff', $parent->id);
        $nested = $this->addTag('Databases', ['role' => 'staff']);
        ItemTag::factory()->create(['item_id' => $nested->id, 'tag_id' => $parent->id]);
        $this->addItemForRole('Postgres', 'operations', $nested->id);
        $tile = 'data-name="Databases"';

        $this->enableRolesMode();

        foreach (['/', 'tag/infrastructure'] as $page) {
            $this->get($page, $this->rolesHeaders('staff'))
                ->assertStatus(200)
                ->assertSee('data-name="Internal Wiki"', false)
                ->assertDontSee($tile, false);
            foreach (['staff,operations', 'staff,admin'] as $roles) {
                $this->get($page, $this->rolesHeaders($roles))->assertStatus(200)->assertSee($tile, false);
                $this->get('tag/databases', $this->rolesHeaders($roles))->assertStatus(200);
            }
        }
    }

    /**
     * A tag that does not open is not named by what the visitor does see: a
     * tag filed under it, an unpinned item in it, or the default tag setting.
     */
    public function test_a_tag_that_does_not_open_is_not_named_elsewhere(): void
    {
        $this->seed();
        $this->treatTagsAs('folders');

        $hidden = $this->addTag('Infrastructure');
        $nested = $this->addTag('Databases');
        ItemTag::factory()->create(['item_id' => $nested->id, 'tag_id' => $hidden->id]);
        $this->addItemForRole('Postgres', 'staff', $nested->id);
        $this->addItemForRole('Unpinned', 'staff', $hidden->id, ['pinned' => 0]);
        Setting::where('key', 'default_tag')->update(['value' => 'infrastructure']);

        $this->enableRolesMode();
        $staff = $this->rolesHeaders('staff');
        $admin = $this->rolesHeaders('staff,admin');

        $this->get('/', $staff)->assertSee('data-name="Databases"', false)->assertDontSee('infrastructure');
        $this->get('/', $admin)->assertSee('tag-infrastructure', false);

        $tags = fn (array $headers) => collect($this->getJson('search/items', $headers)->json('items'))
            ->pluck('tags', 'title')->all();
        $this->assertSame(['Postgres' => ['Databases'], 'Unpinned' => []], $tags($staff));
        $this->assertSame(['Postgres' => ['Databases'], 'Unpinned' => ['Infrastructure']], $tags($admin));

        $this->treatTagsAs('tags');
        $this->get('/', $staff)->assertSee('data-default-tag=""', false)->assertDontSee('infrastructure');
    }

    public function test_an_item_has_no_tag_page(): void
    {
        $this->seed();
        Item::factory()->create(['url' => 'plex']);

        $this->get('tag/plex')->assertStatus(404);
    }

    public function test_with_roles_disabled_the_tag_page_lists_every_tag(): void
    {
        $this->seed();
        $this->treatTagsAs('tags');

        $office = $this->addTag('Office');
        $this->addItemForRole('Internal Wiki', 'staff', $office->id);
        $this->addTag('Empty Tag');

        $response = $this->get('tag/office');

        $response->assertStatus(200);
        $response->assertSee('data-tag="tag-office"', false);
        $response->assertSee('Empty Tag');
    }

    public function test_the_empty_dash_does_not_link_a_non_admin_role_to_admin_pages(): void
    {
        $this->seed();

        $this->addItemForRole('Unifi Controller', 'admin');

        $response = $this->getDashAs('media');

        $response->assertStatus(200);
        $response->assertSee(__('app.dash.no_apps_visitor'));
        $response->assertDontSee(route('items.create'), false);
        $response->assertDontSee('id="pin-item"', false);
    }

    public function test_the_empty_dash_still_offers_the_admin_role_its_links(): void
    {
        $this->seed();

        $response = $this->getDashAs('admin');

        $response->assertStatus(200);
        $response->assertSee(route('items.create'), false);
        $response->assertSee('id="pin-item"', false);
    }

    public function test_a_visitor_without_roles_does_not_get_items_with_a_blank_role(): void
    {
        $this->seed();

        $this->addItemForRole('Unifi Controller', '');

        $response = $this->getDashAs('');

        $response->assertStatus(200);
        $response->assertDontSee('Unifi Controller');
    }

    public function test_pin_toggle_tiles_only_include_items_the_visitor_has_a_role_for(): void
    {
        $this->seed();

        $pinned = $this->addItemForRole('Plex', 'media');
        $this->addItemForRole('Sonarr', 'media');
        $this->addItemForRole('Unifi Controller', 'operations');
        $this->addItemForRole('Internal Wiki', 'media', $this->addTag('Office')->id);
        $this->addItemForRole('Monitoring', 'operations', $this->addTag('Infrastructure')->id);

        // Pinning is an admin action, so the visitor holds the admin role.
        $this->enableRolesMode();
        $response = $this->post('items/pintoggle/' . $pinned->id . '/true/0', [], $this->rolesHeaders('admin,media'));

        $response->assertStatus(200);
        $response->assertSee('Sonarr');
        $response->assertDontSee('Unifi Controller');
        $response->assertSee('Office');
        $response->assertDontSee('Infrastructure');
    }

    /**
     * Control case: roles mode off changes nothing
     */

    public function test_with_roles_disabled_categories_and_tags_modes_show_every_item(): void
    {
        $this->seed();

        $tag = $this->addTag('Infrastructure');
        $this->addItemForRole('Internal Wiki', 'staff', $tag->id);
        $this->addItemForRole('Monitoring', null, $tag->id);
        $this->addTag('Empty Tag');

        foreach (['categories', 'tags'] as $mode) {
            $this->treatTagsAs($mode);

            $response = $this->get('/');

            $response->assertStatus(200);
            $response->assertSee('Internal Wiki');
            $response->assertSee('Monitoring');

            // Tags mode lists every pinned tag, with or without items.
            if ($mode === 'tags') {
                $response->assertSee('Empty Tag');
            }
        }
    }

    public function test_with_roles_disabled_every_item_is_still_listed(): void
    {
        $this->seed();

        $this->addItemForRole('Plex', 'media');
        $this->addItemForRole('Unifi Controller', 'admin');

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Plex');
        $response->assertSee('Unifi Controller');
        $response->assertSee('id="add-item"', false);
        $response->assertSee('id="pinlist"', false);
    }
}
