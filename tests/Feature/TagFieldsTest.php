<?php

namespace Tests\Feature;

use App\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * The tag form saves the fields it shows, and items and tags keep their type.
 */
class TagFieldsTest extends TestCase
{
    use InteractsWithRoles;
    use RefreshDatabase;

    /** What the tag form sends. */
    private const FORM = ['title' => 'Media', 'colour' => '#112233', 'icon' => 'icons/media.png', 'pinned' => '1'];

    /** Fields that belong to items, or that the server sets. */
    private const OTHER = [
        'type' => '0',
        'class' => 'App\SupportedApps\Example\Example',
        'description' => '{"enabled":true}',
        'appid' => 'example',
        'role' => 'media',
        'user_id' => '99',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function assertStoredTag(array $expected): void
    {
        $this->assertDatabaseHas('items', $expected + [
            'type' => 1,
            'class' => null,
            'description' => null,
            'appid' => null,
            'role' => null,
            'user_id' => 1,
        ]);
    }

    public function test_a_new_tag_takes_only_the_fields_of_the_form(): void
    {
        $this->post('tags', self::FORM + self::OTHER)->assertRedirect(route('dash'));

        $this->assertStoredTag(['url' => 'media'] + self::FORM);
    }

    public function test_an_updated_tag_takes_only_the_fields_of_the_form(): void
    {
        $tag = Item::factory()->create(['type' => 1]);

        $this->patch('tags/'.$tag->id, self::FORM + self::OTHER)->assertRedirect(route('dash'));

        $this->assertStoredTag(['id' => $tag->id, 'url' => 'media'] + self::FORM);
    }

    public function test_a_tag_with_other_fields_and_a_colour_that_is_not_hex_is_refused(): void
    {
        $form = ['colour' => 'red'] + self::FORM + self::OTHER;
        $tag = Item::factory()->create(['type' => 1, 'title' => 'Films', 'url' => 'films', 'colour' => '#445566', 'user_id' => 1]);

        $this->post('tags', $form)->assertSessionHasErrors('colour');
        $this->patch('tags/'.$tag->id, $form)->assertSessionHasErrors('colour');

        $this->assertDatabaseMissing('items', ['title' => 'Media']);
        $this->assertStoredTag(['id' => $tag->id, 'title' => 'Films', 'url' => 'films', 'colour' => '#445566']);
    }

    public function test_the_role_of_a_tag_is_saved_in_roles_mode(): void
    {
        $this->enableRolesMode();
        $this->withHeaders($this->rolesHeaders('admin'));

        $this->get('tags/create')->assertStatus(200)->assertSee('name="role"', false);
        $this->post('tags', self::FORM + self::OTHER)->assertRedirect(route('dash'));
        $this->assertStoredTag(['title' => 'Media', 'role' => 'media']);

        $tag = Item::where('title', 'Media')->first();
        $this->patch('tags/'.$tag->id, ['title' => 'Media', 'role' => 'staff'])->assertRedirect(route('dash'));
        $this->assertStoredTag(['id' => $tag->id, 'role' => 'staff']);
    }

    public function test_the_tag_routes_do_not_find_items(): void
    {
        $item = Item::factory()->create(['title' => 'Plex', 'url' => 'http://plex.test']);

        $this->get('tags/'.$item->id.'/edit')->assertStatus(404);
        $this->patch('tags/'.$item->id, ['title' => 'Media'])->assertStatus(404);
        $this->delete('tags/'.$item->id)->assertStatus(404);

        $this->assertDatabaseHas('items', ['id' => $item->id, 'title' => 'Plex', 'url' => 'http://plex.test', 'deleted_at' => null]);
    }

    public function test_the_item_form_does_not_edit_tags(): void
    {
        $tag = Item::factory()->create(['type' => 1, 'title' => 'Media', 'url' => 'media']);

        $this->get('items/'.$tag->id.'/edit')->assertStatus(404);
        $this->patch('items/'.$tag->id, ['title' => 'Plex', 'url' => 'http://plex.test', 'appid' => 'null', 'config' => ['enabled' => true]])
            ->assertStatus(404);

        $this->assertStoredTag(['id' => $tag->id, 'title' => 'Media', 'url' => 'media']);
    }

    public function test_an_item_saved_through_the_item_routes_stays_an_item(): void
    {
        $data = ['url' => 'http://plex.test', 'appid' => 'null', 'tags' => [0]] + self::OTHER;

        $this->post('items', ['title' => 'From Form'] + $data)->assertRedirect(route('dash'));
        $this->post('api/item', ['title' => 'From Api', 'type' => '1'] + $data)->assertStatus(200);
        $this->post('items', ['title' => 'As Tag', 'type' => '1'] + $data)->assertRedirect(route('dash'));
        foreach (['From Form', 'From Api', 'As Tag'] as $title) {
            $this->assertDatabaseHas('items', ['title' => $title, 'type' => 0, 'class' => null, 'user_id' => 1]);
        }

        $item = Item::where('title', 'From Form')->first();
        $this->patch('items/'.$item->id, ['title' => 'Updated', 'type' => '1'] + $data)->assertRedirect(route('dash'));
        $this->assertDatabaseHas('items', ['id' => $item->id, 'title' => 'Updated', 'type' => 0, 'class' => null, 'user_id' => 1]);
    }
}
