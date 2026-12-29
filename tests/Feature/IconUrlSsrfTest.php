<?php

namespace Tests\Feature;

use App\Application;
use App\Helpers\SafeUrlFetcher;
use App\Item;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The add/edit item form accepts an icon URL that Heimdall downloads
 * server-side. That fetch goes through the same SSRF guard as website
 * lookups, so internal addresses are refused unless ALLOW_INTERNAL_REQUESTS
 * is set.
 */
class IconUrlSsrfTest extends TestCase
{
    use RefreshDatabase;

    // A 1x1 transparent PNG.
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private function bindFetcher(MockHandler $mock): MockHandler
    {
        $this->app->instance(SafeUrlFetcher::class, new SafeUrlFetcher(HandlerStack::create($mock)));

        return $mock;
    }

    private function itemPayload(array $overrides = []): array
    {
        return array_merge([
            'pinned' => 1,
            'appid' => 'null',
            'website' => null,
            'title' => 'Icon Item',
            'colour' => '#000000',
            'url' => 'http://example.com',
            'tags' => [0],
        ], $overrides);
    }

    public function test_public_icon_url_is_downloaded_and_stored(): void
    {
        $this->seed();
        Storage::fake('public');
        $this->bindFetcher(new MockHandler([new Response(200, [], base64_decode(self::PNG))]));

        $response = $this->post('/items', $this->itemPayload(['icon' => 'http://93.184.216.34/favicon.png']));

        $response->assertStatus(302);
        $response->assertSessionHasNoErrors();
        $item = Item::where('title', 'Icon Item')->firstOrFail();
        $this->assertStringStartsWith('icons/', $item->icon);
        $this->assertSame(base64_decode(self::PNG), Storage::disk('public')->get($item->icon));
    }

    public static function blockedIconUrls(): array
    {
        return [
            'loopback' => ['http://127.0.0.1/icon.png'],
            'link-local metadata' => ['http://169.254.169.254/latest/meta-data/icon.png'],
            'rfc1918' => ['http://192.168.1.10/favicon.png'],
            'ipv6 loopback' => ['http://[::1]/icon.png'],
        ];
    }

    #[DataProvider('blockedIconUrls')]
    public function test_internal_icon_url_is_rejected(string $url): void
    {
        $this->seed();
        $mock = $this->bindFetcher(new MockHandler([new Response(200, [], base64_decode(self::PNG))]));

        $response = $this->post('/items', $this->itemPayload(['icon' => $url]));

        $response->assertStatus(302);
        $response->assertSessionHasErrors('file');
        $this->assertCount(1, $mock, 'no request should have been sent');
        $this->assertDatabaseMissing('items', ['title' => 'Icon Item']);
    }

    public function test_icon_url_redirecting_to_internal_address_is_rejected(): void
    {
        $this->seed();
        $mock = $this->bindFetcher(new MockHandler([
            new Response(302, ['Location' => 'http://10.0.0.5/secret.png']),
            new Response(200, [], base64_decode(self::PNG)),
        ]));

        $response = $this->post('/items', $this->itemPayload(['icon' => 'http://93.184.216.34/favicon.png']));

        $response->assertSessionHasErrors('file');
        $this->assertCount(1, $mock, 'the redirect target must not be requested');
        $this->assertDatabaseMissing('items', ['title' => 'Icon Item']);
    }

    public function test_icon_url_without_extension_is_rejected(): void
    {
        $this->seed();
        $mock = $this->bindFetcher(new MockHandler([new Response(200, [], 'x')]));

        $this->post('/items', $this->itemPayload(['icon' => 'http://93.184.216.34/favicon']))
            ->assertSessionHasErrors('file');
        $this->assertCount(1, $mock);
    }

    public function test_non_image_response_is_rejected(): void
    {
        $this->seed();
        $this->bindFetcher(new MockHandler([new Response(200, [], '<html>not an image</html>')]));

        $this->post('/items', $this->itemPayload(['icon' => 'http://93.184.216.34/favicon.png']))
            ->assertSessionHasErrors('file');
    }

    public function test_an_icon_over_the_limit_is_rejected(): void
    {
        $this->seed();
        $icon = str_pad(base64_decode(self::PNG), SafeUrlFetcher::MAX_ICON_BYTES + 1, 'a');
        $this->bindFetcher(new MockHandler([new Response(200, [], $icon)]));

        $this->post('/items', $this->itemPayload(['icon' => 'http://93.184.216.34/favicon.png']))
            ->assertSessionHasErrors(['file' => 'Icon URL is not allowed: The file is larger than 5 MB.']);
        $this->assertDatabaseMissing('items', ['title' => 'Icon Item']);
    }

    public function test_an_address_that_guzzle_cannot_read_is_rejected(): void
    {
        $this->seed();
        $this->bindFetcher($mock = new MockHandler([new Response(200)]));

        // Not UTF-8
        $this->post('/items', $this->itemPayload(['icon' => "http://93.184.216.34/\xff.png"]))
            ->assertSessionHasErrors(['file' => 'Icon could not be downloaded from the given URL.']);
        $this->assertCount(1, $mock);
    }

    public function test_failed_download_is_rejected(): void
    {
        $this->seed();
        $this->bindFetcher(new MockHandler([new Response(404)]));

        $this->post('/items', $this->itemPayload(['icon' => 'http://93.184.216.34/favicon.png']))
            ->assertSessionHasErrors('file');
    }

    public function test_internal_icon_url_is_allowed_when_internal_requests_are_enabled(): void
    {
        $this->seed();
        Storage::fake('public');
        config(['app.allow_internal_requests' => true]);
        $this->bindFetcher(new MockHandler([new Response(200, [], base64_decode(self::PNG))]));

        $response = $this->post('/items', $this->itemPayload(['icon' => 'http://192.168.1.10:8080/favicon.png']));

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('items', ['title' => 'Icon Item']);
    }

    /** An app whose icon is shared by everybody who uses that app. */
    private function listedApp(): object
    {
        config(['app.appsource' => 'http://93.184.216.34/']);

        return Application::apps()->first(fn ($app) => str_ends_with($app->icon, '.png'));
    }

    /**
     * Save an item with an icon URL that answers with $contents.
     */
    private function saveIconFrom(string $url, string $appId, string $contents): string
    {
        $this->bindFetcher(new MockHandler([new Response(200, [], $contents)]));
        $this->post('/items', $this->itemPayload(['appid' => $appId, 'icon' => $url]))->assertSessionHasNoErrors();

        return Item::where('title', 'Icon Item')->latest('id')->firstOrFail()->icon;
    }

    public function test_the_icon_of_the_app_list_is_stored_under_its_own_name(): void
    {
        $this->seed();
        Storage::fake('public');
        $app = $this->listedApp();

        $icon = $this->saveIconFrom('http://93.184.216.34/icons/'.$app->icon, $app->appid, base64_decode(self::PNG));

        $this->assertSame('icons/'.$app->icon, $icon);
        Storage::disk('public')->assertExists($icon);
    }

    public static function customIconUrls(): array
    {
        return [
            'another site' => ['http://93.184.216.35/mine.png'],
            'another site, same file name' => ['http://93.184.216.35/icons/:icon'],
            'the app list, another icon' => ['http://93.184.216.34/icons/other/:icon'],
        ];
    }

    #[DataProvider('customIconUrls')]
    public function test_a_custom_icon_on_an_app_never_becomes_the_shared_icon(string $url): void
    {
        $this->seed();
        Storage::fake('public');
        $app = $this->listedApp();
        $png = base64_decode(self::PNG);

        $icon = $this->saveIconFrom(str_replace(':icon', $app->icon, $url), $app->appid, $png);

        $this->assertSame('icons/'.md5($png).'.png', $icon);
        Storage::disk('public')->assertExists($icon);
        Storage::disk('public')->assertMissing('icons/'.$app->icon);
    }

    public function test_a_custom_icon_is_used_when_the_shared_icon_exists(): void
    {
        $this->seed();
        Storage::fake('public');
        $app = $this->listedApp();
        Storage::disk('public')->put('icons/'.$app->icon, 'shared');
        $png = base64_decode(self::PNG);

        $icon = $this->saveIconFrom('http://93.184.216.35/mine.png', $app->appid, $png);

        $this->assertSame($png, Storage::disk('public')->get($icon));
        $this->assertSame('shared', Storage::disk('public')->get('icons/'.$app->icon));
    }

    public function test_a_custom_icon_on_a_private_app_leaves_the_icon_of_that_app_alone(): void
    {
        $this->seed();
        Storage::fake('public');
        $app = new Application;
        $app->appid = 'private-app';
        $app->name = 'Private App';
        $app->icon = 'icons/private.png';
        $app->save();
        $png = base64_decode(self::PNG);

        $icon = $this->saveIconFrom('http://93.184.216.35/mine.png', 'private-app', $png);

        $this->assertSame('icons/'.md5($png).'.png', $icon);
        Storage::disk('public')->assertMissing('icons/private.png');
    }

    public function test_a_custom_icon_is_stored_for_an_app_without_one(): void
    {
        $this->seed();
        Storage::fake('public');
        $app = new Application;
        $app->appid = 'private-app';
        $app->name = 'Private App';
        $app->save();
        $png = base64_decode(self::PNG);

        $icon = $this->saveIconFrom('http://93.184.216.35/mine.png', 'private-app', $png);

        $this->assertSame('icons/'.md5($png).'.png', $icon);
    }

    public function test_a_downloaded_svg_icon_is_sanitized(): void
    {
        $this->seed();
        Storage::fake('public');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><script>alert(1)</script>'
            .'<image href="https://example.com/a.png"/><rect width="1" height="1"/></svg>';

        $stored = Storage::disk('public')->get($this->saveIconFrom('http://93.184.216.34/a.svg', 'null', $svg));

        $this->assertStringContainsString('<rect', $stored);
        $this->assertStringNotContainsString('<script', $stored);
        $this->assertStringNotContainsString('example.com', $stored);
    }
}
