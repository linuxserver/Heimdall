<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TrustProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->setTrustedProxiesEnv(null);
    }

    /**
     * Remove any TRUSTED_PROXIES override and reset Symfony's static trusted
     * proxy/host state so tests do not leak into one another.
     */
    protected function tearDown(): void
    {
        $this->setTrustedProxiesEnv(null);

        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
        Request::setTrustedHosts([]);

        parent::tearDown();
    }

    private function setTrustedProxiesEnv(?string $value): void
    {
        if ($value === null) {
            putenv('TRUSTED_PROXIES');
            unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);

            return;
        }

        putenv('TRUSTED_PROXIES='.$value);
        $_ENV['TRUSTED_PROXIES'] = $value;
        $_SERVER['TRUSTED_PROXIES'] = $value;
    }

    private function readProtected(object $object, string $property): mixed
    {
        return (fn () => $this->{$property})->call($object);
    }

    public function test_x_forwarded_host_header_is_ignored(): void
    {
        $this->setTrustedProxiesEnv('10.0.0.1');

        $request = Request::create('http://localhost/', 'GET');
        $request->server->set('REMOTE_ADDR', '10.0.0.1');
        $request->headers->set('X-Forwarded-Host', 'evil.com');
        $request->server->set('HTTP_X_FORWARDED_HOST', 'evil.com');

        (new TrustProxies())->handle($request, fn ($req) => $req);

        $this->assertSame('localhost', $request->getHost());
        $this->assertNotSame('evil.com', $request->getHost());
    }

    public function test_headers_bitmask_excludes_forwarded_host(): void
    {
        $headers = $this->readProtected(new TrustProxies(), 'headers');

        $this->assertSame(0, $headers & Request::HEADER_X_FORWARDED_HOST);
        $this->assertNotSame(0, $headers & Request::HEADER_X_FORWARDED_FOR);
        $this->assertNotSame(0, $headers & Request::HEADER_X_FORWARDED_PORT);
        $this->assertNotSame(0, $headers & Request::HEADER_X_FORWARDED_PROTO);
        $this->assertNotSame(0, $headers & Request::HEADER_X_FORWARDED_AWS_ELB);
    }

    /**
     * What a request from $remoteAddr that says it was forwarded for a visitor
     * over HTTPS looks like to the application.
     */
    private function forwardedRequest(string $remoteAddr, string $host = 'heimdall.example.com'): array
    {
        Route::get('/_proxy-test', fn (Request $request) => [
            'ip' => $request->ip(),
            'secure' => $request->isSecure(),
            'url' => url('items'),
        ]);

        return $this->withServerVariables(['REMOTE_ADDR' => $remoteAddr])
            ->withHeaders([
                'X-Forwarded-For' => '203.0.113.7',
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-Port' => '443',
            ])
            ->get('http://'.$host.'/_proxy-test')
            ->assertOk()
            ->json();
    }

    public static function valuesThatNameNoProxy(): array
    {
        return [
            'unset' => [null],
            'empty' => [''],
            'spaces' => ['  '],
            'only commas' => [' , '],
            'empty quotes' => ['""'],
            'container name' => ['swag'],
            'range with a netmask' => ['172.16.0.0/255.240.0.0'],
            'range with a broken prefix length' => ['172.18.0.5/1e1, 172.18.0.5/+0, 172.18.0.5/'],
            'two ranges in one' => ['172.18.0.0/16/24'],
            'any beside another entry' => ['203.0.113.9, *'],
            'any beside a range with a netmask' => ['*, 10.0.0.0/255.0.0.0'],
        ];
    }

    #[DataProvider('valuesThatNameNoProxy')]
    public function test_no_proxy_is_trusted_unless_one_is_named(?string $value): void
    {
        $this->setTrustedProxiesEnv($value);

        foreach (['127.0.0.1', '10.0.0.5', '172.18.0.5', '192.168.1.5', '::1'] as $address) {
            $this->assertSame(
                ['ip' => $address, 'secure' => false, 'url' => 'http://heimdall.example.com/items'],
                $this->forwardedRequest($address)
            );
        }
    }

    public static function hostsOfManagedPlatforms(): array
    {
        return [['heimdall.on-forge.com'], ['heimdall.on-vapor.com']];
    }

    #[DataProvider('hostsOfManagedPlatforms')]
    public function test_the_host_name_does_not_make_a_proxy_trusted(string $host): void
    {
        $this->assertSame(
            ['ip' => '172.18.0.5', 'secure' => false, 'url' => 'http://'.$host.'/items'],
            $this->forwardedRequest('172.18.0.5', $host)
        );
    }

    public static function valuesThatNameTheProxy(): array
    {
        return [
            'address' => ['172.18.0.5'],
            'range' => ['172.18.0.0/16'],
            'list' => ['10.0.0.0/8, 172.18.0.5'],
            'range with a netmask beside it' => ['10.0.0.0/255.0.0.0, 172.18.0.5'],
            'quoted list' => ['"10.0.0.0/8, 172.18.0.5"'],
            'quoted entries' => ['"172.18.0.0/16", "10.0.0.1"'],
            'the former default' => ['192.168.0.0/16,172.16.0.0/12,10.0.0.0/8,127.0.0.1'],
            'any' => ['*'],
            'any in quotes and spaces' => [' "*" '],
            'any with a comma after it' => ['*,'],
        ];
    }

    #[DataProvider('valuesThatNameTheProxy')]
    public function test_a_named_proxy_is_trusted(string $value): void
    {
        $this->setTrustedProxiesEnv($value);

        $this->assertSame(
            ['ip' => '203.0.113.7', 'secure' => true, 'url' => 'https://heimdall.example.com/items'],
            $this->forwardedRequest('172.18.0.5')
        );
    }

    public function test_an_ipv6_proxy_is_trusted_by_address_or_range(): void
    {
        foreach (['fd00::5', 'fd00::/64', '10.0.0.0/8, fd00::5'] as $value) {
            $this->setTrustedProxiesEnv($value);

            $this->assertSame('203.0.113.7', $this->forwardedRequest('fd00::5')['ip'], $value);
            $this->assertSame('fd01::5', $this->forwardedRequest('fd01::5')['ip'], $value);
        }
    }

    public function test_a_proxy_that_is_not_named_is_not_trusted(): void
    {
        $this->setTrustedProxiesEnv('172.18.0.5');

        $this->assertSame(
            ['ip' => '172.18.0.6', 'secure' => false, 'url' => 'http://heimdall.example.com/items'],
            $this->forwardedRequest('172.18.0.6')
        );
    }

    public function test_trusted_proxies_can_be_configured_via_env(): void
    {
        $this->setTrustedProxiesEnv('203.0.113.5, 198.51.100.0/24');

        $proxies = $this->readProtected(new TrustProxies(), 'proxies');

        $this->assertSame(['203.0.113.5', '198.51.100.0/24'], $proxies);
    }

    public function test_trusted_proxies_supports_wildcard(): void
    {
        $this->setTrustedProxiesEnv('*');

        $proxies = $this->readProtected(new TrustProxies(), 'proxies');

        $this->assertSame('*', $proxies);
    }

    public function test_wildcard_proxy_trusts_calling_ip_for_forwarded_headers(): void
    {
        $this->setTrustedProxiesEnv('*');

        $request = Request::create('http://localhost/', 'GET');
        $request->server->set('REMOTE_ADDR', '203.0.113.9');
        $request->headers->set('X-Forwarded-Proto', 'https');
        $request->server->set('HTTP_X_FORWARDED_PROTO', 'https');

        (new TrustProxies())->handle($request, fn ($req) => $req);

        // Proto is honored (proxy trusted) but host is still not taken from headers.
        $this->assertTrue($request->isSecure());
        $this->assertSame('localhost', $request->getHost());
    }
}
