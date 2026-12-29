<?php

namespace Tests\Feature;

use App\Exceptions\BlockedUrlException;
use App\Helpers\SafeUrlFetcher;
use App\Item;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\RunsServers;
use Tests\TestCase;

/**
 * How much of an answer website lookups and icon downloads read, and for how
 * long.
 */
class FetchLimitsTest extends TestCase
{
    use RefreshDatabase;
    use RunsServers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        // The web server of these tests is on this machine
        config(['app.allow_internal_requests' => true]);
    }

    private function lookup(string $url)
    {
        return $this->get('/items/websitelookup/' . rtrim(strtr(base64_encode($url), '+/', '-_'), '='));
    }

    private function saveItemWithIcon(string $icon)
    {
        return $this->post('/items', [
            'pinned' => 1,
            'appid' => 'null',
            'website' => null,
            'title' => 'Icon Item',
            'colour' => '#000000',
            'url' => 'http://example.com',
            'tags' => [0],
            'icon' => $icon,
        ]);
    }

    public function test_a_page_is_read_up_to_the_limit(): void
    {
        $start = microtime(true);

        $response = $this->lookup(self::httpUrl('/endless-page'))->assertStatus(200);

        // The start of the page has the title and the icons
        $this->assertStringStartsWith('<title>Long page</title>', $response->getContent());
        $this->assertEqualsWithDelta(SafeUrlFetcher::MAX_PAGE_BYTES, strlen($response->getContent()), 1);
        $this->assertLessThan(10, microtime(true) - $start, 'the lookup waited for the time limit');
    }

    public function test_the_limit_is_for_the_decompressed_page(): void
    {
        $response = $this->lookup(self::httpUrl('/compressed'))->assertStatus(200);

        $this->assertStringStartsWith('<title>Compressed page</title>', $response->getContent());
        $this->assertEqualsWithDelta(SafeUrlFetcher::MAX_PAGE_BYTES, strlen($response->getContent()), 1);
    }

    public function test_a_page_within_the_limit_is_read_whole(): void
    {
        $response = $this->lookup(self::httpUrl('/bytes?n=' . 1024 * 1024))->assertStatus(200);

        $this->assertSame(1024 * 1024, strlen($response->getContent()));
    }

    public function test_the_page_of_a_redirect_is_not_part_of_the_answer(): void
    {
        $fetcher = new SafeUrlFetcher(HandlerStack::create(new MockHandler([
            new Response(302, ['Location' => '/next'], str_repeat('a', 500)),
            new Response(200, [], 'short'),
        ])));

        $this->assertSame('short', (string) $fetcher->fetch('http://192.0.2.1/')->getBody());
    }

    public function test_an_icon_over_the_limit_is_refused(): void
    {
        $url = self::httpUrl('/bytes?n=' . 6 * 1024 * 1024 . '&name=icon.png');

        $this->saveItemWithIcon($url)->assertSessionHasErrors([
            'file' => 'Icon URL is not allowed: The file is larger than 5 MB.',
        ]);

        $this->assertDatabaseMissing('items', ['title' => 'Icon Item']);
    }

    public function test_an_icon_may_be_larger_than_a_page(): void
    {
        $bytes = SafeUrlFetcher::MAX_ICON_BYTES;
        $this->assertGreaterThan(SafeUrlFetcher::MAX_PAGE_BYTES, $bytes);
        $fetcher = new SafeUrlFetcher(HandlerStack::create(new MockHandler([
            new Response(200, [], str_repeat('a', $bytes)),
            new Response(200, [], str_repeat('a', $bytes + 1)),
        ])));

        $response = $fetcher->fetchWhole('http://192.0.2.1/icon.png', $bytes);
        $this->assertSame($bytes, $response->getBody()->getSize());

        $this->expectException(BlockedUrlException::class);
        $fetcher->fetchWhole('http://192.0.2.1/icon.png', $bytes);
    }

    public function test_all_redirects_share_one_time_limit(): void
    {
        $timeouts = [];
        $redirect = function ($request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'];
            usleep(150000);

            return new Response(302, ['Location' => '/next']);
        };
        $mock = new MockHandler([$redirect, $redirect, $redirect, $redirect]);

        $response = (new SafeUrlFetcher(HandlerStack::create($mock)))
            ->fetch('http://192.0.2.1/', ['timeout' => 0.4]);

        $this->assertNull($response);
        $this->assertCount(1, $mock, 'no request should follow once the time is used up');
        $this->assertLessThanOrEqual(0.4, $timeouts[0]);
        $this->assertLessThanOrEqual(0.25, $timeouts[1]);
        $this->assertLessThanOrEqual(0.1, $timeouts[2]);
    }

    public function test_an_icon_is_still_stored(): void
    {
        Storage::fake('public');
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
        );
        $this->app->instance(SafeUrlFetcher::class, new SafeUrlFetcher(
            HandlerStack::create(new MockHandler([new Response(200, [], $png)]))
        ));

        $this->saveItemWithIcon('http://192.0.2.1/icon.png')->assertSessionHasNoErrors();

        $icon = Item::where('title', 'Icon Item')->firstOrFail()->icon;
        $this->assertSame($png, Storage::disk('public')->get($icon));
    }
}
