<?php

namespace Tests\Feature;

use App\Item;
use App\ItemTag;
use App\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Colours are hex, which is what the colour picker and the app list use.
 */
class ItemColourTest extends TestCase
{
    use RefreshDatabase;

    private const NOT_HEX = 'red; background-image: url(//example.com/x)';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public static function hexColours(): array
    {
        return [
            'short, from the colour picker' => ['#0AF'],
            'long, from the app list' => ['#161b1f'],
            'with transparency' => ['#161b1f80'],
            'none' => [null],
        ];
    }

    public static function otherColours(): array
    {
        return [
            'more than a colour' => [self::NOT_HEX],
            'hex and more' => ['#fff; color: #000'],
            'function' => ['rgb(1, 2, 3)'],
            'wrong length' => ['#12345'],
            'not text' => [['#fff']],
        ];
    }

    private function item(mixed $colour): array
    {
        return ['appid' => 'null', 'title' => 'My App', 'url' => 'http://a', 'colour' => $colour, 'tags' => [0]];
    }

    #[DataProvider('hexColours')]
    public function test_a_hex_colour_is_saved(?string $colour): void
    {
        $this->post('/items', $this->item($colour))->assertSessionHasNoErrors();
        $this->postJson('/api/item', $this->item($colour))->assertOk();
        $this->post('/tags', ['title' => 'My Tag', 'colour' => $colour])->assertSessionHasNoErrors();
        $tag = Item::where('title', 'My Tag')->firstOrFail();
        $this->put('/tags/'.$tag->id, ['title' => 'My Tag', 'colour' => $colour])->assertSessionHasNoErrors();

        $this->assertSame([$colour, $colour], Item::where('title', 'My App')->pluck('colour')->all());
        $this->assertSame($colour, $tag->fresh()->colour);
    }

    #[DataProvider('otherColours')]
    public function test_any_other_colour_is_refused(mixed $colour): void
    {
        $this->post('/items', $this->item($colour))->assertSessionHasErrors('colour');
        $this->post('/tags', ['title' => 'My Tag', 'colour' => $colour])->assertSessionHasErrors('colour');
        $this->assertSame(0, Item::whereIn('title', ['My App', 'My Tag'])->count());

        $item = Item::factory()->create(['colour' => '#123456']);
        $this->put('/items/'.$item->id, $this->item($colour))->assertSessionHasErrors('colour');
        $tag = Item::factory()->create(['type' => 1, 'colour' => '#123456']);
        $this->put('/tags/'.$tag->id, ['title' => 'My Tag', 'colour' => $colour])->assertSessionHasErrors('colour');
        $this->assertSame('#123456', $item->fresh()->colour);
        $this->assertSame('#123456', $tag->fresh()->colour);
    }

    /**
     * The importer sends what an older version exported.
     */
    #[DataProvider('otherColours')]
    public function test_an_imported_app_with_another_colour_gets_the_default(mixed $colour): void
    {
        $response = $this->postJson('/api/item', $this->item($colour));

        if (! is_string($colour)) {
            $response->assertJsonValidationErrors('colour');
            $this->assertDatabaseMissing('items', ['title' => 'My App']);

            return;
        }

        $response->assertOk();
        $this->assertDatabaseHas('items', ['title' => 'My App', 'colour' => Item::DEFAULT_COLOUR]);
    }

    /**
     * Each way the dashboard shows tags draws them in another place.
     */
    #[DataProvider('tagDisplays')]
    public function test_a_stored_colour_is_used_only_when_it_is_hex(string $display): void
    {
        Setting::where('key', 'treat_tags_as')->update(['value' => $display]);
        $tag = Item::factory()->create(['title' => 'My Tag', 'url' => 'my-tag', 'type' => 1, 'pinned' => 1, 'colour' => '#abcdef']);
        $item = Item::factory()->create(['title' => 'My App', 'pinned' => 1, 'colour' => '#fedcba']);
        ItemTag::factory()->create(['item_id' => $tag->id, 'tag_id' => 0]);
        ItemTag::factory()->create(['item_id' => $item->id, 'tag_id' => $tag->id]);
        ItemTag::factory()->create(['item_id' => $item->id, 'tag_id' => 0]);

        $pages = ['/', '/tag/'.$tag->url, "/items/$item->id/edit", "/tags/$tag->id/edit"];
        $html = fn () => implode(array_map(fn ($page) => $this->get($page)->assertOk()->getContent(), $pages));

        $before = $html();
        $this->assertStringContainsString('color: #abcdef', $before);
        $this->assertStringContainsString('background-color: #fedcba', $before);

        Item::whereIn('id', [$tag->id, $item->id])->update(['colour' => self::NOT_HEX]);

        $after = $html();
        $this->assertStringNotContainsString('background-image', $after);
        $this->assertStringContainsString('background-color: '.Item::DEFAULT_COLOUR, $after);
        $this->assertSame(Item::DEFAULT_COLOUR, $this->getJson('/search/items')->json('items.0.colour'));
        $this->assertNull($tag->fresh()->colour);
    }

    public static function tagDisplays(): array
    {
        return ['folders' => ['folders'], 'categories' => ['categories'], 'tags' => ['tags']];
    }

    public function test_an_app_with_another_colour_stored_can_be_edited_and_saved(): void
    {
        $item = Item::factory()->create(['title' => 'My App', 'colour' => 'red']);

        $this->get("/items/$item->id/edit")->assertOk()->assertSee('value="#161b1f"', false);
        $this->put('/items/'.$item->id, $this->item('#161b1f'))->assertSessionHasNoErrors();

        $this->assertSame('#161b1f', $item->fresh()->colour);
    }
}
