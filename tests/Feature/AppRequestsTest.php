<?php

namespace Tests\Feature;

use App\Setting;
use App\SupportedApps;
use App\User;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The requests of enhanced apps, which all go through SupportedApps::execute().
 */
class AppRequestsTest extends TestCase
{
    use RefreshDatabase;

    private SupportedApps $heimdallApp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->heimdallApp = new class () extends SupportedApps {
            public $config;

            public function __construct()
            {
                $this->config = (object) ['url' => 'http://nas.test/'];
            }

            public function error(): ?string
            {
                return $this->error;
            }
        };
    }

    private function optionsUsed(array $attrs, ?array $vars): array
    {
        $mock = new MockHandler([new Response(200)]);
        $this->heimdallApp->execute('http://nas.test/', $attrs + ['handler' => HandlerStack::create($mock)], $vars);

        return $mock->getLastOptions();
    }

    public function test_the_default_timeouts_stay_when_an_app_passes_other_options(): void
    {
        foreach ([null, [], ['http_errors' => false, 'verify' => false]] as $vars) {
            $options = $this->optionsUsed([], $vars);
            $this->assertSame([15, 15], [$options['timeout'], $options['connect_timeout']]);
        }

        $options = $this->optionsUsed([], ['timeout' => 5]);
        $this->assertSame([5, 15], [$options['timeout'], $options['connect_timeout']]);
    }

    public function test_an_apps_own_timeouts_are_used(): void
    {
        $options = $this->optionsUsed([], ['timeout' => 0, 'connect_timeout' => 60]);
        $this->assertSame([0, 60], [$options['timeout'], $options['connect_timeout']]);

        $options = $this->optionsUsed(['timeout' => 30, 'connect_timeout' => 3], ['timeout' => 5]);
        $this->assertSame([30, 3], [$options['timeout'], $options['connect_timeout']]);
    }

    public function test_an_app_with_its_own_options_still_gets_http_errors(): void
    {
        $handler = fn () => ['handler' => HandlerStack::create(new MockHandler([new Response(404)]))];

        $this->assertSame(404, $this->heimdallApp->execute('http://nas.test/', $handler())->getStatusCode());

        $this->expectException(ClientException::class);
        $this->heimdallApp->execute('http://nas.test/', $handler(), []);
    }

    public function test_the_certificate_setting_still_applies(): void
    {
        $this->assertTrue($this->optionsUsed([], null)['verify']);

        User::find(1)->settings()->save(
            Setting::where('key', 'skip_tls_verification')->first(),
            ['uservalue' => '1']
        );

        $this->assertFalse($this->optionsUsed([], null)['verify']);
        $this->assertTrue($this->optionsUsed(['verify' => true], null)['verify']);
    }

    public function test_a_failed_test_says_what_is_wrong(): void
    {
        $url = 'http://user:s3cret@nas.test:8080/api/s3cret?apikey=s3cret';

        $fail = fn ($answer) => $this->heimdallApp->appTest($url, [
            'handler' => HandlerStack::create(new MockHandler([$answer])),
            'http_errors' => true,
        ])->status;

        $this->assertSame(
            'Connection failed - cURL error 7: Failed to connect to nas.test port 8080 for http://nas.test:8080',
            $fail(new ConnectException(
                'cURL error 7: Failed to connect to nas.test port 8080'
                . ' (see https://curl.se/libcurl/c/libcurl-errors.html) for ' . $url,
                new Request('GET', $url)
            ))
        );
        $this->assertSame('The server answered with status 503', $fail(new Response(503, [], 's3cret')));
        // As cURL itself writes it
        $this->assertMatchesRegularExpression(
            '~^Connection failed - cURL error \d+: .+ for http://127\.0\.0\.1:1$~',
            $this->heimdallApp->appTest('http://127.0.0.1:1/api?apikey=s3cret')->status
        );
    }
}
