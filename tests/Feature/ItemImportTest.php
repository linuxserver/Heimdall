<?php

namespace Tests\Feature;

use App\Item;
use App\ItemTag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ItemImportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function importPayload(array $overrides = []): array
    {
        return array_merge([
            'pinned' => 1,
            'appid' => 'null',
            'website' => null,
            'title' => 'Item A',
            'colour' => '#00f',
            'url' => 'http://10.0.1.1',
            'tags' => [0],
        ], $overrides);
    }

    public function test_import_creates_and_assigns_a_tag_from_its_title(): void
    {
        $this->seed();

        $response = $this->postJson('api/item', $this->importPayload([
            'title' => 'Item A',
            'tags' => ['Media'],
        ]));

        $response->assertStatus(200);
        $response->assertJson(['status' => 'OK']);

        $tag = Item::where('type', 1)->where('title', 'Media')->first();
        $this->assertNotNull($tag);
        $this->assertSame(1, (int) $tag->type);

        $item = Item::where('type', 0)->where('title', 'Item A')->first();
        $this->assertNotNull($item);

        $this->assertTrue(
            ItemTag::where('item_id', $item->id)->where('tag_id', $tag->id)->exists()
        );
    }

    public function test_import_reuses_an_existing_tag_for_the_same_title(): void
    {
        $this->seed();

        $this->postJson('api/item', $this->importPayload([
            'title' => 'Item A',
            'tags' => ['Media'],
        ]))->assertStatus(200);

        $this->postJson('api/item', $this->importPayload([
            'title' => 'Item B',
            'tags' => ['Media'],
        ]))->assertStatus(200);

        $this->assertSame(
            1,
            Item::where('type', 1)->where('title', 'Media')->count()
        );

        $tag = Item::where('type', 1)->where('title', 'Media')->first();
        $itemA = Item::where('type', 0)->where('title', 'Item A')->first();
        $itemB = Item::where('type', 0)->where('title', 'Item B')->first();

        $this->assertTrue(
            ItemTag::where('item_id', $itemA->id)->where('tag_id', $tag->id)->exists()
        );
        $this->assertTrue(
            ItemTag::where('item_id', $itemB->id)->where('tag_id', $tag->id)->exists()
        );
    }

    /**
     * An export leaves out the home tag's title, so a title is always that of
     * another tag, also when the home tag here was given the same one.
     */
    public function test_import_files_items_under_the_tag_with_the_title_of_the_home_tag(): void
    {
        $this->seed();
        Item::find(0)->update(['title' => 'Media']);

        // The first import makes the tag, the second finds it
        foreach (['Item A', 'Item B'] as $title) {
            $this->postJson('api/item', $this->importPayload(['title' => $title, 'tags' => ['Media']]))
                ->assertStatus(200);
        }

        $tag = Item::where('type', 1)->where('id', '>', 0)->sole();
        $this->assertSame('Media', $tag->title);
        foreach (['Item A', 'Item B'] as $title) {
            $item = Item::where('type', 0)->where('title', $title)->sole();
            $this->assertSame([$tag->id], $item->parents()->pluck('items.id')->all());
        }
    }

    public function test_a_refused_item_creates_no_tags(): void
    {
        $this->seed();

        foreach ([['url' => 'javascript:alert(1)'], ['colour' => ['red']], ['title' => '']] as $refused) {
            $this->postJson('api/item', $this->importPayload($refused + ['tags' => ['Media']]))
                ->assertJsonValidationErrors(array_keys($refused));
        }

        $this->assertSame(0, Item::where('type', 1)->where('id', '>', 0)->count());
    }

    public function test_a_refused_item_leaves_a_tag_that_already_exists_as_it_was(): void
    {
        $this->seed();
        Item::find(0)->update(['title' => 'Media']);
        $tag = Item::factory()->create(['type' => 1, 'title' => 'Media', 'url' => 'media', 'user_id' => 1]);
        $rows = fn () => DB::table('items')->orderBy('id')->get()->all();
        $before = $rows();
        $payload = $this->importPayload(['tags' => ['Media', 'New']]);

        foreach (['url' => 'javascript:void(0)', 'config.override_url' => ['http://10.0.1.2']] as $field => $value) {
            $refused = $payload;
            data_set($refused, $field, $value);
            $this->postJson('api/item', $refused)->assertJsonValidationErrors($field);
        }
        $this->assertEquals($before, $rows());
        $this->assertSame(0, ItemTag::count());

        // Once it is accepted it goes under that tag, and only the other one is made
        $this->postJson('api/item', $payload)->assertStatus(200);
        $new = Item::where('type', 1)->where('title', 'New')->sole();
        $item = Item::where('type', 0)->where('title', 'Item A')->sole();
        $this->assertSame([$tag->id, $new->id], $item->parents()->orderBy('items.id')->pluck('items.id')->all());
        $this->assertCount(count($before) + 2, $rows());
    }

    public function test_an_item_refused_over_its_icon_creates_no_tags(): void
    {
        $this->seed();

        $this->postJson('api/item', $this->importPayload(['icon' => 'http://127.0.0.1/a.png', 'tags' => ['Media']]))
            ->assertJsonValidationErrors('file');

        $this->assertSame(0, Item::where('type', 1)->where('id', '>', 0)->count());
    }

    public function test_import_with_root_tag_only_creates_no_tags(): void
    {
        $this->seed();

        $response = $this->postJson('api/item', $this->importPayload([
            'title' => 'Item A',
            'tags' => [0],
        ]));

        $response->assertStatus(200);

        // No stray tag items should have been created beyond the seeded
        // root/default dashboard tag (id 0).
        $this->assertSame(0, Item::where('type', 1)->where('id', '>', 0)->count());

        // The item should be assigned to the root/default dashboard (tag id 0).
        $item = Item::where('type', 0)->where('title', 'Item A')->first();
        $this->assertNotNull($item);
        $this->assertTrue(
            ItemTag::where('item_id', $item->id)->where('tag_id', 0)->exists()
        );
    }

    public function test_import_with_blank_tags_goes_to_the_home_dashboard(): void
    {
        $this->seed();

        $this->postJson('api/item', $this->importPayload(['tags' => null]))->assertStatus(200);

        $item = Item::where('type', 0)->where('title', 'Item A')->firstOrFail();
        $this->assertSame([0], ItemTag::where('item_id', $item->id)->pluck('tag_id')->map(intval(...))->all());
    }

    public function test_import_saves_unpinned_item(): void
    {
        $this->seed();

        $response = $this->postJson('api/item', $this->importPayload([
            'title' => 'Unpinned App',
            'pinned' => 0,
        ]));

        $response->assertStatus(200);

        $item = Item::where('type', 0)->where('title', 'Unpinned App')->first();
        $this->assertNotNull($item);
        $this->assertEquals(0, $item->pinned);
    }

    public function test_import_saves_pinned_order(): void
    {
        $this->seed();

        $response = $this->postJson('api/item', $this->importPayload([
            'title'  => 'Ordered App',
            'order'  => 5,
        ]));

        $response->assertStatus(200);

        $item = Item::where('type', 0)->where('title', 'Ordered App')->first();
        $this->assertNotNull($item);
        $this->assertEquals(5, $item->order);
    }

    public function test_import_defaults_order_to_zero_when_not_provided(): void
    {
        $this->seed();

        $response = $this->postJson('api/item', $this->importPayload([
            'title' => 'No Order App',
        ]));

        $response->assertStatus(200);

        $item = Item::where('type', 0)->where('title', 'No Order App')->first();
        $this->assertNotNull($item);
        $this->assertEquals(0, $item->order);
    }

    public function test_export_import_round_trip_preserves_pinned_and_order(): void
    {
        $this->seed();

        // Create items with specific pinned/order values
        $this->postJson('api/item', $this->importPayload([
            'title'  => 'App One',
            'pinned' => 1,
            'order'  => 3,
        ]))->assertStatus(200);

        $this->postJson('api/item', $this->importPayload([
            'title'  => 'App Two',
            'pinned' => 0,
            'order'  => 7,
        ]))->assertStatus(200);

        // Export
        $export = $this->get('api/item');
        $export->assertJsonCount(2);

        $exported = $export->json();

        // Verify the exported JSON has the right keys/values
        $appOne = collect($exported)->firstWhere('title', 'App One');
        $appTwo = collect($exported)->firstWhere('title', 'App Two');

        $this->assertEquals(1, $appOne['pinned']);
        $this->assertEquals(3, $appOne['pinned_order']);
        $this->assertEquals(0, $appTwo['pinned']);
        $this->assertEquals(7, $appTwo['pinned_order']);
    }
}
