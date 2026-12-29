<?php

namespace Tests\Feature;

use App\Helpers\AppRequestGuard;
use App\Helpers\HostResolver;
use App\Setting;
use App\SupportedApps;
use App\User;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\TooManyRedirectsException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Process\Process;
use Tests\Feature\Concerns\RunsServers;
use Tests\TestCase;

/**
 * The requests of enhanced apps, which all go through SupportedApps::execute().
 */
class AppRequestsTest extends TestCase
{
    use RefreshDatabase;
    use RunsServers;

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

    protected function tearDown(): void
    {
        putenv('http_proxy');
        putenv('no_proxy');

        parent::tearDown();
    }

    /**
     * Pretend that these hosts have these addresses.
     */
    private function hosts(array $hosts): void
    {
        $this->app->instance(HostResolver::class, new class ($hosts) extends HostResolver {
            public function __construct(private array $hosts)
            {
            }

            public function resolve(string $host): array
            {
                return $this->hosts[$host] ?? parent::resolve($host);
            }
        });
    }

    private function sent(?ResponseInterface $response): array
    {
        $this->assertNotNull($response, (string) $this->heimdallApp->error());

        return json_decode((string) $response->getBody(), true);
    }

    // ---- Addresses -------------------------------------------------------

    public static function allowedHosts(): array
    {
        return [
            ['http://192.168.1.10:8080/'],
            ['http://[fd00::5]:8080/'],
            ['http://sonarr:8989/'],
            ['http://my_nas.local/'],
            ['https://example.com/'],
        ];
    }

    #[DataProvider('allowedHosts')]
    public function test_local_addresses_and_names_are_allowed_without_a_lookup(string $url): void
    {
        $this->mock(HostResolver::class)
            ->shouldReceive('resolve')->andReturnUsing(function (string $host) {
                $this->assertMatchesRegularExpression('/^[\d.]+$|:/', $host, 'a name was looked up');

                return [$host];
            });
        $mock = new MockHandler([new Response(200, [], 'ok')]);

        $response = $this->heimdallApp->execute($url, ['handler' => HandlerStack::create($mock)]);

        $this->assertSame('ok', (string) $response->getBody());
        $this->assertSame($url, (string) $mock->getLastRequest()->getUri());
    }

    public static function refusedHosts(): array
    {
        return [
            'metadata' => ['169.254.169.254'],
            'one number' => ['2852039166'],
            'ipv6' => ['[fe80::1]'],
        ];
    }

    #[DataProvider('refusedHosts')]
    public function test_link_local_addresses_are_refused(string $host): void
    {
        $mock = new MockHandler([new Response(200, [], 'credentials')]);

        $response = $this->heimdallApp->execute("http://{$host}/latest", ['handler' => HandlerStack::create($mock)]);

        $this->assertNull($response);
        $this->assertCount(1, $mock, 'no request should have been sent');
        $this->assertSame(
            'Request blocked - Apps cannot use link-local or cloud metadata addresses.',
            $this->heimdallApp->error()
        );
    }

    public function test_a_redirect_to_a_link_local_address_is_refused(): void
    {
        $mock = new MockHandler([
            new Response(302, ['Location' => 'http://169.254.169.254/latest']),
            new Response(200, [], 'credentials'),
        ]);

        $response = $this->heimdallApp->execute('http://192.168.1.10/', [], ['handler' => HandlerStack::create($mock)]);

        $this->assertNull($response);
        $this->assertCount(1, $mock, 'the redirect should not have been followed');
        $this->assertStringStartsWith('Request blocked - ', $this->heimdallApp->error());
    }

    public function test_nothing_is_sent_when_the_connected_address_is_refused(): void
    {
        // The name has a public address when it is looked up, but cURL ends up
        // at the web server on this machine.
        config(['app.block_internal_app_requests' => true]);
        $this->hosts(['nas.test' => ['93.184.216.34']]);
        $port = parse_url(self::httpUrl('/'), PHP_URL_PORT);
        $sink = tempnam(sys_get_temp_dir(), 'sink');

        $response = $this->heimdallApp->execute(self::httpUrl('/echo', 'nas.test'), [
            'curl' => [CURLOPT_RESOLVE => ["nas.test:{$port}:127.0.0.1"]],
            'sink' => $sink,
        ]);

        $this->assertNull($response);
        $this->assertStringStartsWith('Request blocked - BLOCK_INTERNAL_APP_REQUESTS', $this->heimdallApp->error());
        $this->assertSame('', file_get_contents($sink));
        unlink($sink);
    }

    /**
     * A handler that connects to $address, unless the request says which
     * addresses to use.
     */
    private function connectsTo(string $address, array &$used): \Closure
    {
        return function (Request $request, array $options) use ($address, &$used) {
            foreach ($options['curl'][CURLOPT_RESOLVE] ?? [] as $entry) {
                $address = trim(explode(',', explode(':', $entry, 3)[2])[0], '[]');
            }
            $used[] = $address;
            $check = $options['curl'][CURLOPT_PREREQFUNCTION];

            return $check(curl_init(), $address, '192.168.1.2', 80, 50000) === CURL_PREREQFUNC_OK
                ? Create::promiseFor(new Response(200, [], (string) $request->getBody()))
                : Create::rejectionFor(new ConnectException('Aborted', $request));
        };
    }

    public function test_a_name_with_a_link_local_address_is_reached_at_its_other_one(): void
    {
        $this->hosts(['nas.local' => ['fe80::1', '192.168.1.10', 'fd00::5']]);
        $used = [];
        $attrs = ['handler' => $this->connectsTo('fe80::1', $used), 'body' => 'all of it'];

        $response = $this->heimdallApp->execute('http://nas.local/', $attrs, null, 'POST');

        $this->assertSame('all of it', (string) $response?->getBody());
        $this->assertSame(['fe80::1', '192.168.1.10'], $used);
    }

    public function test_a_name_with_only_link_local_addresses_is_refused(): void
    {
        $this->hosts(['nas.local' => ['fe80::1', '169.254.10.20']]);
        $used = [];

        $this->assertNull(
            $this->heimdallApp->execute('http://nas.local/', ['handler' => $this->connectsTo('fe80::1', $used)])
        );
        $this->assertStringStartsWith('Request blocked - ', $this->heimdallApp->error());
        $this->assertSame(['fe80::1'], $used);
    }

    public function test_the_other_address_of_a_name_is_checked_once_connected_too(): void
    {
        // The app sends each request for this name to a link-local address
        $this->hosts(['nas.local' => ['192.168.1.10']]);
        $used = [];

        $this->assertNull($this->heimdallApp->execute('http://nas.local/', [
            'handler' => $this->connectsTo('fe80::1', $used),
            'curl' => [CURLOPT_RESOLVE => ['nas.local:80:169.254.169.254']],
        ]));
        $this->assertSame(['169.254.169.254', '169.254.169.254'], $used);
    }

    public function test_a_body_that_can_be_read_once_is_not_sent_empty(): void
    {
        $this->hosts(['nas.local' => ['fe80::1', '192.168.1.10']]);
        $used = [];

        $this->assertNull($this->heimdallApp->execute('http://nas.local/', [
            'handler' => $this->connectsTo('fe80::1', $used),
            'body' => new NoSeekStream(Utils::streamFor('all of it')),
        ], null, 'POST'));
        $this->assertStringStartsWith('Request blocked - ', $this->heimdallApp->error());
        $this->assertSame(['fe80::1'], $used);
    }

    public function test_a_unix_socket_counts_as_loopback(): void
    {
        // cURL gives the path of the socket for its address
        $socket = '/run/docker.sock';
        $used = [];
        $request = fn () => $this->heimdallApp->execute('http://docker.test/', [
            'handler' => $this->connectsTo($socket, $used),
            'curl' => [CURLOPT_UNIX_SOCKET_PATH => $socket],
        ]);

        $this->assertNotNull($request(), (string) $this->heimdallApp->error());

        config(['app.block_internal_app_requests' => true]);
        $this->hosts(['docker.test' => ['93.184.216.34']]);
        $this->assertNull($request());
        $this->assertStringStartsWith('Request blocked - BLOCK_INTERNAL_APP_REQUESTS', $this->heimdallApp->error());
    }

    // ---- Without the check once connected ----------------------------------

    /**
     * Pretend that PHP has no cURL, or one that cannot be asked for the address
     * it is connected to.
     */
    private function clientWithoutTheCheck(bool $curl): void
    {
        $this->app->instance(AppRequestGuard::class, new class (app(HostResolver::class), $curl) extends AppRequestGuard {
            public function __construct(HostResolver $resolver, private bool $curl)
            {
                parent::__construct($resolver);
            }

            protected function sendsWithCurl(): bool
            {
                return $this->curl;
            }

            protected function checksOnceConnected(): bool
            {
                return false;
            }
        });
    }

    public function test_an_old_curl_connects_to_an_address_that_was_checked(): void
    {
        $this->hosts([
            'nas.test' => ['169.254.10.20', '192.168.1.10', 'fd00::5'],
            'metadata.test' => ['169.254.169.254'],
        ]);
        $this->clientWithoutTheCheck(curl: true);
        $mock = new MockHandler([new Response(200), new Response(200)]);
        $attrs = ['handler' => HandlerStack::create($mock)];

        $this->assertNotNull($this->heimdallApp->execute('http://nas.test/', $attrs));
        $this->assertSame(
            ['nas.test:80:192.168.1.10,[fd00::5]'],
            $mock->getLastOptions()['curl'][CURLOPT_RESOLVE]
        );
        $this->assertArrayNotHasKey(CURLOPT_PREREQFUNCTION, $mock->getLastOptions()['curl']);

        $this->assertNull($this->heimdallApp->execute('http://metadata.test/', $attrs));
        $this->assertCount(1, $mock, 'no request should have been sent');
    }

    public function test_without_curl_requests_go_to_an_address_that_was_checked(): void
    {
        $this->hosts(['nas.test' => ['169.254.10.20', '192.168.1.10'], 'metadata.test' => ['169.254.169.254']]);
        $this->clientWithoutTheCheck(curl: false);
        $mock = new MockHandler([new Response(200), new Response(200)]);
        $attrs = ['handler' => HandlerStack::create($mock)];

        $this->assertNotNull($this->heimdallApp->execute('http://nas.test/', $attrs));
        $this->assertSame('http://192.168.1.10/', (string) $mock->getLastRequest()->getUri());

        $this->assertNull($this->heimdallApp->execute('http://metadata.test/', $attrs));
        $this->assertCount(1, $mock, 'no request should have been sent');
    }

    public function test_the_guard_expects_the_client_that_php_ini_leaves_guzzle(): void
    {
        $code = <<<'PHP'
            require 'vendor/autoload.php';
            Illuminate\Container\Container::getInstance()->instance('config', new Illuminate\Config\Repository());
            $resolver = new class extends App\Helpers\HostResolver {
                public function resolve(string $host): array
                {
                    return ['192.168.1.10'];
                }
            };
            (new App\Helpers\AppRequestGuard($resolver))->protect(function ($request) {
                echo $request->getUri();
                return new GuzzleHttp\Promise\FulfilledPromise(null);
            })(new GuzzleHttp\Psr7\Request('GET', 'http://nas.test/x'), ['stream' => isset($argv[1])]);
            PHP;
        $output = fn (string $setting, string ...$stream) => (new Process(
            [PHP_BINARY, '-d', $setting, '-r', $code, '--', ...$stream],
            base_path()
        ))->mustRun()->getOutput();

        $this->assertSame('http://192.168.1.10/x', $output('disable_functions=curl_exec,curl_multi_exec'));
        // One of the two is enough for Guzzle
        $this->assertSame('http://nas.test/x', $output('disable_functions=curl_exec'));

        $this->assertSame('http://192.168.1.10/x', $output('allow_url_fopen=1', 'stream'));
        // Without PHP's own client it is cURL that streams
        $this->assertSame('http://nas.test/x', $output('allow_url_fopen=0', 'stream'));
    }

    public static function clientsWithoutTheCheck(): array
    {
        return ['old curl' => [true, []], 'no curl' => [false, []], 'streamed' => [true, ['stream' => true]]];
    }

    #[DataProvider('clientsWithoutTheCheck')]
    public function test_a_proxy_still_does_the_lookup_without_the_check(bool $curl, array $attrs): void
    {
        $this->hosts(['only-the-proxy-knows.test' => [], 'metadata.test' => ['169.254.169.254']]);
        $this->clientWithoutTheCheck($curl);
        $mock = new MockHandler([new Response(200), new Response(200)]);
        $attrs += ['handler' => HandlerStack::create($mock), 'proxy' => 'http://192.168.1.2:3128'];

        $this->assertNotNull($this->heimdallApp->execute('http://only-the-proxy-knows.test/', $attrs));
        $this->assertSame('http://only-the-proxy-knows.test/', (string) $mock->getLastRequest()->getUri());

        $this->assertNull($this->heimdallApp->execute('http://metadata.test/', $attrs));
        $this->assertCount(1, $mock, 'no request should have been sent');
    }

    #[DataProvider('clientsWithoutTheCheck')]
    public function test_a_proxy_gets_the_name_of_a_host_that_is_known_here(bool $curl, array $attrs): void
    {
        config(['app.block_internal_app_requests' => true]);
        $this->hosts(['public.test' => ['93.184.216.34'], 'only-the-proxy-knows.test' => []]);
        $this->clientWithoutTheCheck($curl);
        $mock = new MockHandler([new Response(200), new Response(200)]);
        $attrs += ['handler' => HandlerStack::create($mock), 'proxy' => 'http://192.168.1.2:3128'];

        $this->assertNotNull($this->heimdallApp->execute('http://public.test/', $attrs));
        $this->assertSame('http://public.test/', (string) $mock->getLastRequest()->getUri());

        // Whether this one is private cannot be told
        $this->assertNull($this->heimdallApp->execute('http://only-the-proxy-knows.test/', $attrs));
    }

    public function test_a_proxy_that_phps_own_client_does_not_use_changes_nothing(): void
    {
        // Only cURL reads this one
        putenv('http_proxy=http://192.168.1.2:3128');
        $this->hosts(['nas.test' => ['192.168.1.10']]);
        $mock = new MockHandler([new Response(200)]);

        $this->heimdallApp->execute('http://nas.test/', ['stream' => true, 'handler' => HandlerStack::create($mock)]);

        $this->assertSame('http://192.168.1.10/', (string) $mock->getLastRequest()->getUri());
    }

    // ---- BLOCK_INTERNAL_APP_REQUESTS --------------------------------------

    public function test_private_addresses_are_only_refused_when_asked_for(): void
    {
        $hosts = ['127.0.0.1', '127.1', 'localhost'];
        foreach ($hosts as $host) {
            $response = $this->heimdallApp->execute(self::httpUrl('/echo', $host));
            $this->assertStringStartsWith("{$host}:", $this->sent($response)['host']);
        }

        // The setting for lookups does not change this one
        config(['app.block_internal_app_requests' => true, 'app.allow_internal_requests' => true]);
        foreach ($hosts as $host) {
            $this->assertNull($this->heimdallApp->execute(self::httpUrl('/echo', $host)), $host);
            $this->assertStringStartsWith('Request blocked - BLOCK_INTERNAL_APP_REQUESTS', $this->heimdallApp->error());
        }
    }

    public function test_the_setting_leaves_public_hosts_alone(): void
    {
        config(['app.block_internal_app_requests' => true]);
        $this->hosts(['public.test' => ['93.184.216.34', '2606:4700::1'], 'both.test' => ['93.184.216.34', '10.0.0.5']]);
        $mock = new MockHandler([
            new Response(200, [], 'ok'),
            new Response(302, ['Location' => 'http://both.test/']),
            new Response(200, [], 'internal'),
        ]);
        $attrs = ['handler' => HandlerStack::create($mock)];

        $this->assertSame('ok', (string) $this->heimdallApp->execute('https://public.test/', $attrs)->getBody());
        // What was checked is what cURL uses
        $this->assertSame(
            ['public.test:443:93.184.216.34,[2606:4700::1]'],
            $mock->getLastOptions()['curl'][CURLOPT_RESOLVE]
        );

        $this->assertNull($this->heimdallApp->execute('https://public.test/', $attrs));
        $this->assertCount(1, $mock, 'the redirect should not have been followed');
    }

    public function test_the_setting_allows_public_hosts_on_a_network_with_dns64(): void
    {
        config(['app.block_internal_app_requests' => true]);
        $this->hosts([
            'public.test' => ['93.184.216.34', '64:ff9b::5db8:d822'],
            'private.test' => ['64:ff9b::a00:5'],
        ]);
        $attrs = ['handler' => HandlerStack::create(new MockHandler([new Response(200)]))];

        $this->assertNotNull($this->heimdallApp->execute('https://public.test/', $attrs), (string) $this->heimdallApp->error());
        $this->assertNull($this->heimdallApp->execute('https://private.test/', $attrs));
    }

    // ---- What apps rely on ------------------------------------------------

    public function test_a_redirect_after_a_post_is_followed_with_a_get_and_the_cookies(): void
    {
        $jar = new CookieJar();

        $sent = $this->sent($this->heimdallApp->execute(self::httpUrl('/redirect?to=/echo'), [
            'body' => 'password=x',
            'cookies' => $jar,
            'auth' => ['user', 'pass'],
        ], null, 'POST'));

        $this->assertSame('GET', $sent['method']);
        $this->assertSame('', $sent['body']);
        $this->assertSame(['session' => 'abc'], $sent['cookies']);
        $this->assertSame('Basic ' . base64_encode('user:pass'), $sent['authorization']);
        $this->assertCount(1, $jar);
    }

    public function test_a_temporary_redirect_repeats_the_post(): void
    {
        $sent = $this->sent($this->heimdallApp->execute(self::httpUrl('/redirect?status=307&to=/echo'), [
            'body' => 'password=x',
        ], null, 'POST'));

        $this->assertSame('POST', $sent['method']);
        $this->assertSame('password=x', $sent['body']);
    }

    public function test_credentials_are_not_sent_to_another_host(): void
    {
        $other = urlencode(self::httpUrl('/echo', 'localhost'));

        foreach ([['auth' => ['user', 'pass']], ['headers' => ['Authorization' => 'Bearer x']]] as $attrs) {
            $sent = $this->sent($this->heimdallApp->execute(self::httpUrl('/redirect?to=' . $other), $attrs));

            $this->assertStringStartsWith('localhost:', $sent['host']);
            $this->assertNull($sent['authorization']);
        }
    }

    public function test_an_app_may_handle_redirects_itself(): void
    {
        $url = self::httpUrl('/redirect?to=/echo');

        $response = $this->heimdallApp->execute($url, ['allow_redirects' => false]);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/echo', $response->getHeaderLine('Location'));

        $seen = null;
        $this->heimdallApp->execute($url, ['allow_redirects' => ['on_redirect' => function ($request, $response, $uri) use (&$seen) {
            $seen = (string) $uri;
        }]]);
        $this->assertSame(self::httpUrl('/echo'), $seen);

        $this->expectException(TooManyRedirectsException::class);
        $this->heimdallApp->execute(self::httpUrl('/redirect?to=' . urlencode('/redirect?to=/echo')), [
            'allow_redirects' => ['max' => 1],
        ]);
    }

    public function test_an_apps_own_handler_is_used_and_left_as_it_is(): void
    {
        $mock = new MockHandler([new Response(200), new Response(200)]);
        $stack = HandlerStack::create($mock);
        $before = (string) $stack;

        $this->heimdallApp->execute('http://nas.test/', [], ['handler' => $stack]);
        $this->heimdallApp->execute('http://nas.test/', ['handler' => $stack]);

        $this->assertCount(0, $mock);
        $this->assertSame($before, (string) $stack);
    }

    public function test_an_apps_own_curl_options_are_kept(): void
    {
        $called = false;
        $port = parse_url(self::httpUrl('/'), PHP_URL_PORT);

        $sent = $this->sent($this->heimdallApp->execute(self::httpUrl('/echo', 'nas.test'), ['curl' => [
            CURLOPT_RESOLVE => ["nas.test:{$port}:127.0.0.1"],
            CURLOPT_PREREQFUNCTION => function () use (&$called) {
                $called = true;

                return CURL_PREREQFUNC_OK;
            },
        ]]));

        $this->assertStringStartsWith('nas.test:', $sent['host']);
        $this->assertTrue($called);
    }

    public function test_an_answer_can_be_streamed(): void
    {
        $response = $this->heimdallApp->execute(self::httpUrl('/endless-page'), ['stream' => true]);
        $this->assertSame('<title>', $response->getBody()->read(7));
        $response->getBody()->close();

        $this->hosts(['nas.test' => ['169.254.10.20', '127.0.0.1'], 'metadata.test' => ['169.254.169.254']]);
        $url = self::httpUrl('/redirect?to=/echo', 'nas.test');
        $this->assertStringStartsWith('nas.test:', $this->sent($this->heimdallApp->execute($url, ['stream' => true]))['host']);

        $this->assertNull($this->heimdallApp->execute('http://metadata.test/', ['stream' => true]));
        $this->assertStringStartsWith('Request blocked - ', $this->heimdallApp->error());
    }

    public function test_a_streamed_answer_comes_from_the_host_in_the_certificate(): void
    {
        $this->hosts(['nas.test' => ['192.168.1.10']]);
        $mock = new MockHandler([new Response(200)]);

        $this->heimdallApp->execute('https://nas.test:8443/x', ['stream' => true, 'handler' => HandlerStack::create($mock)]);

        $this->assertSame('https://192.168.1.10:8443/x', (string) $mock->getLastRequest()->getUri());
        $this->assertSame('nas.test:8443', $mock->getLastRequest()->getHeaderLine('Host'));
        $this->assertSame('nas.test', $mock->getLastOptions()['stream_context']['ssl']['peer_name']);
    }

    public function test_a_proxy_from_the_environment_is_used(): void
    {
        // The web server also answers requests meant for a proxy
        putenv('http_proxy=' . self::httpUrl(''));

        // Only the proxy knows this host
        $sent = $this->sent($this->heimdallApp->execute('http://only-the-proxy-knows.invalid/echo'));
        $this->assertSame('only-the-proxy-knows.invalid', $sent['host']);

        // The address of the proxy itself may be private
        config(['app.block_internal_app_requests' => true]);
        $this->hosts(['public.test' => ['93.184.216.34'], 'metadata.test' => ['169.254.169.254']]);
        $this->assertSame('public.test', $this->sent($this->heimdallApp->execute('http://public.test/echo'))['host']);

        config(['app.block_internal_app_requests' => false]);
        $this->assertNull($this->heimdallApp->execute('http://metadata.test/echo'));
        $this->assertStringStartsWith('Request blocked - ', $this->heimdallApp->error());
    }

    public function test_an_app_may_choose_whether_a_proxy_is_used(): void
    {
        config(['app.block_internal_app_requests' => true]);
        $this->hosts(['public.test' => ['93.184.216.34']]);
        $port = parse_url(self::httpUrl('/'), PHP_URL_PORT);
        $request = fn (array $attrs) => $this->heimdallApp->execute(self::httpUrl('/echo', 'public.test'), $attrs + [
            // Without a proxy the request ends up on this machine as well
            'curl' => [CURLOPT_RESOLVE => ["public.test:{$port}:127.0.0.1"]],
        ]);

        $this->assertNotNull($request(['proxy' => self::httpUrl('')]));
        $this->assertNotNull($request(['proxy' => ['http' => self::httpUrl('')]]));
        $this->assertNull($request([]));
        $this->assertNull($request(['proxy' => ['http' => self::httpUrl(''), 'no' => ['public.test']]]));

        putenv('http_proxy=' . self::httpUrl(''));
        $this->assertNotNull($request([]));
        $this->assertNull($request(['proxy' => '']));
        putenv('no_proxy=other.test,public.test');
        $this->assertNull($request([]));
    }

    // ---- Timeouts and errors ----------------------------------------------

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

    public function test_a_header_that_cannot_be_sent_is_not_in_the_message(): void
    {
        try {
            $this->heimdallApp->execute('http://nas.test/', ['headers' => ['Authorization' => "Bearer s3cret\n"]]);
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertStringNotContainsString('s3cret', (string) $e);
            $this->assertSame('A header has a character that cannot be sent.', $e->getMessage());
        }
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
        $this->assertSame('The server answered with status 503 to GET http://nas.test:8080', $fail(new Response(503, [], 's3cret')));
        // As cURL itself writes it
        $this->assertMatchesRegularExpression(
            '~^Connection failed - cURL error \d+: .+ for http://127\.0\.0\.1:1$~',
            $this->heimdallApp->appTest('http://127.0.0.1:1/api?apikey=s3cret')->status
        );
    }
}
