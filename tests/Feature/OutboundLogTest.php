<?php

namespace Tests\Feature;

use App\Application;
use App\EnhancedApps;
use App\Helpers\SafeUrlFetcher;
use App\Item;
use App\Jobs\UpdateApps;
use App\SupportedApps;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * An app whose request fails with what the test puts in $answers.
 */
class FailingRequestApp extends SupportedApps implements EnhancedApps
{
    public const URL = 'http://me:s3cret@nas.test:8080/api/s3cret?apikey=s3cret';

    public static array $answers = [];

    public static string $url = self::URL;

    public $config;

    public function test()
    {
        $this->execute(self::$url, ['handler' => HandlerStack::create(new MockHandler(self::$answers))], []);
        echo $this->error;
    }

    public function livestats()
    {
        $this->test();
    }

    public function url($endpoint)
    {
        return self::$url;
    }
}

/**
 * The log tells which host a request failed for, but the API keys and
 * passwords in its URL stay out of it.
 */
class OutboundLogTest extends TestCase
{
    use RefreshDatabase;

    private string $log = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        FailingRequestApp::$url = FailingRequestApp::URL;
        Event::listen(function (MessageLogged $event) {
            // The log has the message and trace of an exception as well
            $exception = $event->context['exception'] ?? '';
            $this->log .= $event->message . "\n" . json_encode($event->context, JSON_UNESCAPED_SLASHES)
                . (is_object($exception) ? $exception : '') . "\n";
        });
    }

    private function assertLogged(string $expected): void
    {
        $this->assertStringContainsString($expected, $this->log);
        $this->assertStringNotContainsString('s3cret', $this->log);
    }

    private static function certificateError(): RequestException
    {
        return new RequestException(
            'cURL error 60: self-signed certificate for ' . FailingRequestApp::URL,
            new Request('GET', FailingRequestApp::URL)
        );
    }

    private function testConfig(\Throwable|Response $answer)
    {
        // There is nothing to download for this app
        Bus::fake([UpdateApps::class]);
        FailingRequestApp::$answers = [$answer];
        $class = Application::classFromName('Failing Request App');
        if (! class_exists($class, false)) {
            class_alias(FailingRequestApp::class, $class);
        }
        $app = new Application();
        $app->appid = 'failing-request-app';
        $app->name = 'Failing Request App';
        $app->save();

        return $this->post('/test_config', ['data' => ['type' => $app->appid, 'url' => 'http://nas.test:8080']]);
    }

    public function test_an_app_that_cannot_connect(): void
    {
        ob_start();
        $response = $this->testConfig(new ConnectException(
            'cURL error 7: Failed to connect for ' . FailingRequestApp::URL,
            new Request('GET', FailingRequestApp::URL)
        ))->assertOk();
        $shown = ob_get_clean() . $response->getContent();

        $this->assertSame('Connection failed - cURL error 7: Failed to connect for http://nas.test:8080', $shown);
        $this->assertLogged($shown);
    }

    public function test_an_error_an_app_does_not_catch(): void
    {
        $this->testConfig(self::certificateError())->assertStatus(500)->assertDontSee('s3cret');

        $this->assertLogged('cURL error 60: self-signed certificate for http://nas.test:8080');
    }

    public function test_an_answer_that_is_an_error(): void
    {
        $this->testConfig(new Response(401, [], '{"key":"s3cret"}'))->assertStatus(500)->assertDontSee('s3cret');

        $this->assertLogged('401 Unauthorized');
    }

    public function test_an_address_that_is_not_a_url(): void
    {
        FailingRequestApp::$url = 'http://nas.test:port/?apikey=my s3cret';

        $this->testConfig(new Response(200))->assertStatus(500)->assertDontSee('s3cret');

        $this->assertLogged('The address is not a valid URL.');
    }

    public function test_live_stats_that_fail(): void
    {
        FailingRequestApp::$answers = [self::certificateError()];
        $item = Item::factory()->create(['class' => FailingRequestApp::class, 'user_id' => 1]);

        $this->get('/get_stats/' . $item->id)->assertOk()->assertJson(['status' => 'inactive']);

        $this->assertLogged('cURL error 60: self-signed certificate for http://nas.test:8080');
    }

    private function lookup(string $url, \Throwable|Response ...$answers)
    {
        $this->app->instance(SafeUrlFetcher::class, new SafeUrlFetcher(
            HandlerStack::create(new MockHandler($answers))
        ));

        return $this->get('/items/websitelookup/' . rtrim(strtr(base64_encode($url), '+/', '-_'), '='))
            ->assertStatus(403);
    }

    public function test_a_lookup_that_fails(): void
    {
        $url = 'http://me:s3cret@93.184.216.34/s3cret?key=s3cret';

        $this->lookup($url, new ConnectException('cURL error 7: no route for ' . $url, new Request('GET', $url)));
        $this->assertLogged('cURL error 7: no route for http://93.184.216.34');
    }

    public function test_a_lookup_that_is_refused(): void
    {
        $this->lookup('http://me:s3cret@127.0.0.1:8080/s3cret?key=s3cret');

        $this->assertLogged('http://127.0.0.1:8080');
    }

    public function test_an_icon_with_too_many_redirects(): void
    {
        $url = 'http://93.184.216.34/icon.png?key=s3cret&x=.png';
        $redirect = new Response(302, ['Location' => $url]);
        $this->app->instance(SafeUrlFetcher::class, new SafeUrlFetcher(
            HandlerStack::create(new MockHandler(array_fill(0, SafeUrlFetcher::MAX_REDIRECTS + 1, $redirect)))
        ));

        $this->post('/items', [
            'pinned' => 1, 'appid' => 'null', 'title' => 'Icon Item', 'colour' => '#000000',
            'url' => 'http://example.com', 'tags' => [0], 'icon' => $url,
        ])->assertSessionHasErrors([
            'file' => 'Icon URL is not allowed: Too many redirects while fetching http://93.184.216.34',
        ]);
    }
}
