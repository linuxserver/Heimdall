<?php

namespace Tests\Feature;

use App\SupportedApps;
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
