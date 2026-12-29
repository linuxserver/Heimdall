<?php

namespace Tests\Feature;

use App\Helpers\AppRequestGuard;
use App\Helpers\HostResolver;
use App\Helpers\TrueNASWebSocketClient;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\RunsServers;
use Tests\TestCase;

class TrueNASWebSocketClientTest extends TestCase
{
    use RunsServers;

    private function connectionError(string $url): string
    {
        try {
            (new TrueNASWebSocketClient($url, 's3cret'))->connect();
        } catch (\Exception $e) {
            return $e->getMessage();
        }

        $this->fail("Connected to {$url}");
    }

    public function test_a_server_on_the_local_network_is_reached(): void
    {
        foreach (['127.0.0.1', 'localhost'] as $host) {
            $client = new TrueNASWebSocketClient(self::webSocketUrl($host), 'key');

            $this->assertTrue($client->connect());
            $this->assertTrue($client->ping());
            $client->disconnect();
        }
    }

    public static function refusedHosts(): array
    {
        return [
            ['http://169.254.169.254'],
            ['https://169.254.169.254'],
            ['http://0xa9fea9fe'],
            ['http://[fe80::1]'],
            ['http://[fd00:ec2::254]'],
            ['http://[::ffff:169.254.169.254]'],
        ];
    }

    #[DataProvider('refusedHosts')]
    public function test_link_local_addresses_are_refused(string $url): void
    {
        $this->assertStringEndsWith(
            'Apps cannot use link-local or cloud metadata addresses.',
            $this->connectionError($url)
        );
    }

    public function test_a_name_with_a_link_local_address_is_reached_at_its_other_one(): void
    {
        // A name that leads to a link-local address first is not at hand, so
        // here the guard takes ::1 or 127.0.0.1 for one, once
        $guard = new class (new HostResolver()) extends AppRequestGuard {
            public int $checks = 0;

            public function checkAddresses(array $ips): void
            {
                parent::checkAddresses($this->checks++ === 0 ? ['fe80::1'] : $ips);
            }

            public function allowedAddresses(string $host): array
            {
                return $host === 'localhost' ? ['127.0.0.1'] : [];
            }
        };
        $this->app->instance(AppRequestGuard::class, $guard);

        $client = new TrueNASWebSocketClient(self::webSocketUrl('localhost'), 'key');

        $this->assertTrue($client->connect());
        $this->assertSame(2, $guard->checks);
        $client->disconnect();
    }

    public function test_private_addresses_are_refused_when_asked_for(): void
    {
        config(['app.block_internal_app_requests' => true]);

        $message = 'BLOCK_INTERNAL_APP_REQUESTS does not let apps use private addresses.';
        $this->assertStringEndsWith($message, $this->connectionError(self::webSocketUrl()));

        // Also when the name had a public address a moment ago
        $this->mock(HostResolver::class)->shouldReceive('resolve')->andReturn(['93.184.216.34']);
        $this->assertStringEndsWith($message, $this->connectionError(self::webSocketUrl('localhost')));
    }

    public function test_an_error_names_the_host_but_not_the_credentials(): void
    {
        $error = $this->connectionError('http://me:s3cret@127.0.0.1:1/s3cret?key=s3cret');

        $this->assertStringContainsString('Could not open socket to "tcp://127.0.0.1:1"', $error);
        $this->assertStringNotContainsString('s3cret', $error);
    }
}
