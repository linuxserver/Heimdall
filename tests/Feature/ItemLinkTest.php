<?php

namespace Tests\Feature;

use App\Item;
use App\ItemTag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A tile links to any address a browser or another program can open, except the
 * ones that would run as script inside Heimdall.
 */
class ItemLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public static function scriptUrls(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'mixed case' => ['JaVaScRiPt:alert(1)'],
            'tab inside the scheme' => ["java\tscript:alert(1)"],
            'line break before the colon' => ["javascript\n:alert(1)"],
            'leading control character' => ["\x01javascript:alert(1)"],
            'data' => ['data:text/html,hi'],
            'vbscript' => ['vbscript:msgbox(1)'],
        ];
    }

    public static function ordinaryUrls(): array
    {
        return [
            'https' => ['https://example.com/?next=javascript:void'],
            'ssh' => ['ssh://root@nas:22'],
            'vnc' => ['vnc://10.0.0.5'],
            'steam' => ['steam://run/440'],
            'tel' => ['tel:+441234567890'],
            'custom app scheme' => ['obsidian://open?vault=Home'],
            'scheme that starts like a refused one' => ['database://main'],
            'host without a scheme' => ['nas.local/app'],
            'host and port without a scheme' => ['nas:8080'],
            'relative' => ['/other/app'],
        ];
    }

    private function payload(string $url): array
    {
        return [
            'pinned' => 1,
            'appid' => 'null',
            'title' => 'My App',
            'colour' => '#00f',
            'url' => $url,
            'tags' => [0],
        ];
    }

    private function storedItem(string $url): Item
    {
        $item = Item::factory()->create(['title' => 'My App', 'url' => $url, 'pinned' => 1]);
        ItemTag::factory()->create(['item_id' => $item->id, 'tag_id' => 0]);

        return $item;
    }

    /** The pages that link to the item. */
    private function pages(Item $item): array
    {
        return ['/', '/items', "/items/$item->id/edit"];
    }

    /**
     * Every link on the page, as a browser reads them.
     *
     * @return \DOMElement[]
     */
    private function links(TestResponse $response): array
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$response->assertOk()->getContent());

        return iterator_to_array($dom->getElementsByTagName('a'), false);
    }

    /**
     * @return string[]
     */
    private function hrefs(TestResponse $response): array
    {
        return array_map(fn (\DOMElement $link) => $link->getAttribute('href'), $this->links($response));
    }

    #[DataProvider('scriptUrls')]
    public function test_a_script_address_is_refused_on_save(string $url): void
    {
        $this->post('/items', $this->payload($url))->assertSessionHasErrors('url');
        $this->postJson('/api/item', $this->payload($url))->assertJsonValidationErrors('url');
        $this->assertDatabaseMissing('items', ['title' => 'My App']);

        $item = $this->storedItem('https://example.com');
        $this->put('/items/'.$item->id, $this->payload($url))->assertSessionHasErrors('url');
        $this->assertSame('https://example.com', $item->fresh()->url);
    }

    public function test_a_tag_only_ever_links_to_its_own_page(): void
    {
        $this->post('/tags', ['title' => 'My Tag', 'url' => 'javascript:alert(1)', 'pinned' => 1])
            ->assertSessionHasNoErrors();

        $tag = Item::where('title', 'My Tag')->firstOrFail();
        $this->assertSame('my-tag', $tag->url);
        $this->assertSame(url('tag/my-tag'), $tag->link);
    }

    #[DataProvider('ordinaryUrls')]
    public function test_any_other_address_is_saved_and_linked_unchanged(string $url): void
    {
        $this->post('/items', $this->payload($url))->assertSessionHasNoErrors();
        $this->postJson('/api/item', $this->payload($url))->assertOk();

        $this->assertSame([$url, $url], Item::where('title', 'My App')->pluck('url')->all());
        $this->assertContains($url, $this->hrefs($this->get('/')));
        $this->assertContains($url, $this->hrefs($this->get('/items')));
        $this->assertSame($url, $this->getJson('/search/items')->json('items.0.url'));
    }

    public function test_an_address_that_is_not_text_is_refused(): void
    {
        $this->postJson('/api/item', ['url' => ['javascript:alert(1)']] + $this->payload(''))
            ->assertJsonValidationErrors('url');
    }

    #[DataProvider('scriptUrls')]
    public function test_a_script_address_already_stored_is_never_linked(string $url): void
    {
        $item = $this->storedItem($url);

        foreach ($this->pages($item) as $page) {
            $this->assertNotContains($url, $this->hrefs($this->get($page)), $page);
        }
        $this->assertSame('#', $this->getJson('/search/items')->json('items.0.url'));
    }

    public function test_the_app_list_shows_the_address_it_does_not_link(): void
    {
        $this->storedItem('javascript:alert(1)');

        $this->get('/items')->assertSee('>javascript:alert(1)</a>', false);
    }

    public function test_links_do_not_hand_the_dashboard_to_the_page_they_open(): void
    {
        $item = $this->storedItem('https://example.com');

        foreach ($this->pages($item) as $page) {
            $links = array_values(array_filter(
                $this->links($this->get($page)),
                fn (\DOMElement $link) => $link->getAttribute('href') === 'https://example.com'
            ));

            $this->assertCount(1, $links, $page);
            $this->assertSame('noopener noreferrer', $links[0]->getAttribute('rel'), $page);
        }
    }
}
