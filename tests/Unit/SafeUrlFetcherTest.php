<?php

namespace Tests\Unit;

use App\Exceptions\BlockedUrlException;
use App\Helpers\HostResolver;
use App\Helpers\SafeUrlFetcher;
use App\Setting;
use App\User;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SafeUrlFetcherTest extends TestCase
{
    use RefreshDatabase;

    private function fetcher(MockHandler $mock): SafeUrlFetcher
    {
        return new SafeUrlFetcher(HandlerStack::create($mock));
    }

    public function test_rejects_non_http_schemes(): void
    {
        $this->expectException(BlockedUrlException::class);
        $this->fetcher(new MockHandler())->assertAllowed('ftp://93.184.216.34/file');
    }

    public function test_rejects_private_host(): void
    {
        $this->expectException(BlockedUrlException::class);
        $this->fetcher(new MockHandler())->assertAllowed('http://169.254.169.254/latest/meta-data/');
    }

    public function test_rejects_bracketed_ipv6_loopback(): void
    {
        $this->expectException(BlockedUrlException::class);
        $this->fetcher(new MockHandler())->assertAllowed('http://[::1]:8080/');
    }

    public function test_pins_the_url_port(): void
    {
        $resolved = $this->fetcher(new MockHandler())->assertAllowed('https://93.184.216.34:8443/x');

        $this->assertSame(['host' => '93.184.216.34', 'port' => 8443, 'ips' => ['93.184.216.34']], $resolved);
    }

    public function test_allow_internal_requests_skips_the_address_check(): void
    {
        config(['app.allow_internal_requests' => true]);

        $resolved = $this->fetcher(new MockHandler())->assertAllowed('http://192.168.1.10:8080/favicon.png');

        $this->assertSame(['host' => '192.168.1.10', 'port' => 8080, 'ips' => []], $resolved);
    }

    public function test_fetches_a_public_url(): void
    {
        $mock = new MockHandler([new Response(200, [], 'hello')]);

        $response = $this->fetcher($mock)->fetch('http://93.184.216.34/');

        $this->assertSame('hello', (string) $response->getBody());
        $this->assertSame('http://93.184.216.34/', (string) $mock->getLastRequest()->getUri());
    }

    public function test_follows_a_redirect_to_a_public_address(): void
    {
        $mock = new MockHandler([
            new Response(301, ['Location' => 'https://93.184.216.34/moved']),
            new Response(200, [], 'moved body'),
        ]);

        $response = $this->fetcher($mock)->fetch('http://93.184.216.34/');

        $this->assertSame('moved body', (string) $response->getBody());
        $this->assertSame('https://93.184.216.34/moved', (string) $mock->getLastRequest()->getUri());
        $this->assertCount(0, $mock);
    }

    public function test_resolves_a_relative_redirect(): void
    {
        $mock = new MockHandler([
            new Response(302, ['Location' => '/login']),
            new Response(200, [], 'login'),
        ]);

        $this->fetcher($mock)->fetch('http://93.184.216.34/app/');

        $this->assertSame('http://93.184.216.34/login', (string) $mock->getLastRequest()->getUri());
    }

    public function test_blocks_a_redirect_to_a_private_address(): void
    {
        $mock = new MockHandler([
            new Response(302, ['Location' => 'http://127.0.0.1:8080/internal']),
            new Response(200, [], 'internal body'),
        ]);

        try {
            $this->fetcher($mock)->fetch('http://93.184.216.34/');
            $this->fail('Expected BlockedUrlException');
        } catch (BlockedUrlException $e) {
            // The internal request must never have been sent.
            $this->assertCount(1, $mock);
            $this->assertSame('http://93.184.216.34/', (string) $mock->getLastRequest()->getUri());
        }
    }

    public function test_blocks_a_redirect_to_a_non_http_scheme(): void
    {
        $mock = new MockHandler([
            new Response(302, ['Location' => 'file:///etc/passwd']),
        ]);

        $this->expectException(BlockedUrlException::class);
        $this->fetcher($mock)->fetch('http://93.184.216.34/');
    }

    public function test_blocks_after_too_many_redirects(): void
    {
        $responses = [];
        for ($i = 0; $i <= SafeUrlFetcher::MAX_REDIRECTS + 1; $i++) {
            $responses[] = new Response(302, ['Location' => 'http://93.184.216.34/' . $i]);
        }
        $mock = new MockHandler($responses);

        $this->expectException(BlockedUrlException::class);
        $this->expectExceptionMessageMatches('~ fetching http://93\.184\.216\.34$~');
        $this->fetcher($mock)->fetch('http://93.184.216.34/?key=my s3cret');
    }

    public function test_a_redirect_that_is_not_a_url_is_refused(): void
    {
        foreach (['http://93.184.216.34:port/', 'http:///', 'http://a@b[c/'] as $location) {
            $mock = new MockHandler([new Response(302, ['Location' => $location]), new Response(200)]);

            try {
                $this->fetcher($mock)->fetch('http://93.184.216.34/');
                $this->fail("Followed {$location}");
            } catch (BlockedUrlException) {
                $this->assertCount(1, $mock, $location);
            }
        }
    }

    public function test_redirect_without_location_is_returned_as_is(): void
    {
        $mock = new MockHandler([new Response(302, [], 'no location')]);

        $response = $this->fetcher($mock)->fetch('http://93.184.216.34/');

        $this->assertSame(302, $response->getStatusCode());
    }

    /**
     * The options a page was requested with.
     */
    private function optionsUsed(string $url = 'http://93.184.216.34/'): array
    {
        $mock = new MockHandler([new Response(200)]);
        $this->fetcher($mock)->fetch($url);

        return $mock->getLastOptions();
    }

    public function test_the_certificate_is_checked_unless_a_setting_says_otherwise(): void
    {
        $this->seed();
        $this->assertTrue($this->optionsUsed()['verify']);

        config(['app.allow_internal_requests' => true]);
        $this->assertFalse($this->optionsUsed()['verify']);

        config(['app.allow_internal_requests' => false]);
        User::find(1)->settings()->save(
            Setting::where('key', 'skip_tls_verification')->first(),
            ['uservalue' => '1']
        );
        $this->assertFalse($this->optionsUsed()['verify']);
    }

    public function test_the_checked_address_is_the_one_connected_to(): void
    {
        $this->everyHostIsAt('93.184.216.34');
        $this->assertSame(
            ['example.com:8443:93.184.216.34'],
            $this->optionsUsed('https://example.com:8443/')['curl'][CURLOPT_RESOLVE]
        );

        $this->everyHostIsAt('2606:4700:4700::1111');
        $this->assertSame(
            ['example.com:80:[2606:4700:4700::1111]'],
            $this->optionsUsed('http://example.com/')['curl'][CURLOPT_RESOLVE]
        );

        // This machine may have only one of IPv4 and IPv6
        $this->everyHostIsAt('93.184.216.34', '2606:4700:4700::1111');
        $this->assertSame(
            ['example.com:80:93.184.216.34,[2606:4700:4700::1111]'],
            $this->optionsUsed('http://example.com/')['curl'][CURLOPT_RESOLVE]
        );
    }

    /**
     * cURL ends a request with an entry it cannot read before it connects. The
     * proxy, which does not exist, keeps the request on this machine.
     */
    public function test_curl_accepts_a_url_with_an_ipv6_address(): void
    {
        $curl = curl_init('https://[2606:4700:4700::1111]:8443/');
        curl_setopt_array($curl, $this->optionsUsed('https://[2606:4700:4700::1111]:8443/')['curl'] + [
            CURLOPT_PROXY => 'http://127.0.0.1:1',
            CURLOPT_RETURNTRANSFER => true,
        ]);
        curl_exec($curl);

        // CURLE_SETOPT_OPTION_SYNTAX, which PHP has no name for
        $this->assertNotSame(49, curl_errno($curl), curl_error($curl));
    }

    /**
     * Pretend that every host has these addresses.
     */
    private function everyHostIsAt(string ...$ips): void
    {
        $this->mock(HostResolver::class)->shouldReceive('resolve')->andReturn($ips);
    }

    public function test_a_host_is_refused_when_one_of_its_addresses_is_private(): void
    {
        $this->everyHostIsAt('93.184.216.34', 'fd00::1');

        $this->expectException(BlockedUrlException::class);
        $this->fetcher(new MockHandler())->assertAllowed('http://example.com/');
    }

    public function test_a_tailscale_host_can_be_looked_up(): void
    {
        $this->everyHostIsAt('100.100.10.20');

        $this->assertSame(
            ['100.100.10.20'],
            $this->fetcher(new MockHandler())->assertAllowed('http://nas.example.ts.net/')['ips']
        );
    }

    public function test_the_address_a_dns64_server_adds_counts_as_the_ipv4_one_in_it(): void
    {
        $this->everyHostIsAt('93.184.216.34', '64:ff9b::5db8:d822');
        $fetcher = $this->fetcher(new MockHandler());
        $this->assertSame(
            ['93.184.216.34', '64:ff9b::5db8:d822'],
            $fetcher->assertAllowed('http://example.com/')['ips']
        );

        $this->everyHostIsAt('64:ff9b::7f00:1');
        $this->expectException(BlockedUrlException::class);
        $fetcher->assertAllowed('http://example.com/');
    }
}
