<?php

namespace Tests\Feature;

use App\Helpers\SafeUrlFetcher;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * /items/websitelookup/{url} fetches a caller-supplied URL server-side.
 * The guard must hold for the initial URL and for every redirect hop.
 */
class WebsiteLookupSsrfTest extends TestCase
{
    use RefreshDatabase;

    private function bindFetcher(MockHandler $mock): MockHandler
    {
        $this->app->instance(SafeUrlFetcher::class, new SafeUrlFetcher(HandlerStack::create($mock)));

        return $mock;
    }

    private function lookup(string $url)
    {
        return $this->lookupEncoded($this->encode($url));
    }

    private function lookupEncoded(string $encoded)
    {
        return $this->get('/items/websitelookup/' . $encoded);
    }

    /**
     * URL-safe base64 without padding, as the item form sends it.
     */
    private function encode(string $url): string
    {
        return rtrim(strtr(base64_encode($url), '+/', '-_'), '=');
    }

    public function test_public_url_body_is_returned(): void
    {
        $this->seed();
        $this->bindFetcher(new MockHandler([new Response(200, [], '<title>Public</title>')]));

        $this->lookup('http://93.184.216.34/')
            ->assertStatus(200)
            ->assertSee('<title>Public</title>', false);
    }

    public function test_the_body_is_returned_unchanged_as_plain_text(): void
    {
        $this->seed();
        $body = "<!doctype html>\n<title>Caf\u{e9} & co</title><script>var a = '\"';</script>\n";
        $this->bindFetcher(new MockHandler([new Response(200, ['Content-Type' => 'text/html'], $body)]));

        $response = $this->lookup('http://93.184.216.34/')->assertStatus(200);

        $this->assertSame($body, $response->getContent());
        $this->assertSame('text/plain; charset=utf-8', strtolower($response->headers->get('Content-Type')));
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_direct_private_url_is_forbidden(): void
    {
        $this->seed();
        $mock = $this->bindFetcher(new MockHandler([new Response(200, [], 'internal')]));

        $this->lookup('http://127.0.0.1:8080/')->assertStatus(403);

        $this->assertCount(1, $mock, 'no request should have been sent');
    }

    public function test_redirect_to_private_url_is_forbidden(): void
    {
        $this->seed();
        $mock = $this->bindFetcher(new MockHandler([
            new Response(302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
            new Response(200, [], 'metadata'),
        ]));

        $response = $this->lookup('http://93.184.216.34/redirect');

        $response->assertStatus(403);
        $this->assertStringNotContainsString('metadata', $response->getContent());
        $this->assertCount(1, $mock, 'the redirect target must not be requested');
    }

    public function test_redirect_to_public_url_is_followed(): void
    {
        $this->seed();
        $this->bindFetcher(new MockHandler([
            new Response(301, ['Location' => 'https://93.184.216.34/']),
            new Response(200, [], '<title>Moved</title>'),
        ]));

        $this->lookup('http://93.184.216.34/')
            ->assertStatus(200)
            ->assertSee('<title>Moved</title>', false);
    }

    public function test_invalid_url_is_a_bad_request(): void
    {
        $this->seed();

        $this->lookup('not a url')->assertStatus(400);
    }

    /**
     * Addresses that encode to each of the characters standard and URL-safe
     * base64 disagree on, with each length of padding.
     */
    public static function encodedAddresses(): array
    {
        return [
            'slash' => ['http://93.184.216.34/?q=???abc', '_', 0],
            'plus' => ['http://93.184.216.34/?q=~~~', '-', 0],
            'slash, one padding character' => ['http://93.184.216.34/?q=???ab', '_', 1],
            'slash, two padding characters' => ['http://93.184.216.34/?q=???a', '_', 2],
        ];
    }

    #[DataProvider('encodedAddresses')]
    public function test_url_safe_base64_is_fetched_as_the_right_address(
        string $url,
        string $urlSafe,
        int $padding
    ): void {
        $this->assertStringContainsString($urlSafe, $this->encode($url));
        $this->assertSame($padding, substr_count(base64_encode($url), '='));

        $this->seed();
        $mock = $this->bindFetcher(new MockHandler([new Response(200, [], 'found')]));

        $this->lookup($url)->assertStatus(200)->assertSee('found');

        $this->assertSame($url, (string) $mock->getLastRequest()->getUri());
    }

    public function test_standard_base64_is_still_accepted(): void
    {
        $url = 'http://93.184.216.34/?q=~~~a';
        $encoded = base64_encode($url);
        $this->assertStringContainsString('+', $encoded);
        $this->assertStringEndsWith('=', $encoded);

        $this->seed();
        $mock = $this->bindFetcher(new MockHandler([new Response(200, [], 'found')]));

        $this->lookupEncoded($encoded)->assertStatus(200);

        $this->assertSame($url, (string) $mock->getLastRequest()->getUri());
    }

    public function test_a_private_url_in_url_safe_base64_is_forbidden(): void
    {
        $url = 'http://127.0.0.1:8080/?q=???';
        $this->assertMatchesRegularExpression('/[-_]/', $this->encode($url));

        $this->seed();
        $mock = $this->bindFetcher(new MockHandler([new Response(200, [], 'internal')]));

        $this->lookup($url)->assertStatus(403);

        $this->assertCount(1, $mock, 'no request should have been sent');
    }

    public function test_an_address_that_is_not_base64_is_a_bad_request(): void
    {
        $this->seed();
        $mock = $this->bindFetcher(new MockHandler([new Response(200, [], 'found')]));

        $this->lookupEncoded('***')->assertStatus(400);
        // Without the stray character this is a valid address
        $this->lookupEncoded('*' . $this->encode('http://93.184.216.34/'))->assertStatus(400);

        $this->assertCount(1, $mock, 'no request should have been sent');
    }

    public function test_the_asked_address_is_returned_without_a_redirect(): void
    {
        $this->seed();
        $this->bindFetcher(new MockHandler([new Response(200, [], 'found')]));

        $this->lookup('http://93.184.216.34/app')
            ->assertStatus(200)
            ->assertHeader('X-Lookup-Url', 'http://93.184.216.34/app');
    }

    public function test_the_query_of_a_login_page_does_not_reach_the_headers(): void
    {
        $this->seed();
        $mock = $this->bindFetcher(new MockHandler([
            new Response(302, ['Location' => '/login/?state=' . str_repeat('a', 4000) . '#top']),
            new Response(200, [], 'found'),
        ]));

        $this->lookup('http://93.184.216.34/')
            ->assertStatus(200)
            ->assertHeader('X-Lookup-Url', 'http://93.184.216.34/login/');

        $this->assertStringStartsWith('state=aaa', $mock->getLastRequest()->getUri()->getQuery());
    }

    public function test_an_address_too_long_for_the_headers_is_left_out(): void
    {
        $this->seed();
        $this->bindFetcher(new MockHandler([
            new Response(302, ['Location' => '/' . str_repeat('a', 4000) . '/']),
            new Response(200, [], 'found'),
        ]));

        $this->lookup('http://93.184.216.34/')
            ->assertStatus(200)
            ->assertSee('found')
            ->assertHeaderMissing('X-Lookup-Url');
    }

    /**
     * A browser reads a header as Latin-1, so any other text in it is garbled.
     * Only the mock gets this far: Guzzle's own handlers refuse such a host.
     */
    public function test_the_address_of_a_redirect_is_returned_in_ascii(): void
    {
        // Skips the DNS lookup of the host
        config(['app.allow_internal_requests' => true]);
        $this->seed();
        $this->bindFetcher(new MockHandler([
            new Response(302, ['Location' => 'https://münchen.example/ä/']),
            new Response(200, [], 'found'),
        ]));

        $this->lookup('http://93.184.216.34/')
            ->assertStatus(200)
            ->assertHeader('X-Lookup-Url', 'https://m%C3%BCnchen.example/%C3%A4/');
    }

    public function test_the_address_the_last_redirect_led_to_is_returned(): void
    {
        $this->seed();
        $this->bindFetcher(new MockHandler([
            new Response(301, ['Location' => 'https://93.184.216.34/app']),
            new Response(302, ['Location' => '/app/']),
            new Response(200, ['Content-Type' => 'text/html'], 'found'),
        ]));

        $response = $this->lookup('http://93.184.216.34/')
            ->assertStatus(200)
            ->assertHeader('X-Lookup-Url', 'https://93.184.216.34/app/')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertSame('text/plain; charset=utf-8', strtolower($response->headers->get('Content-Type')));
    }
}
