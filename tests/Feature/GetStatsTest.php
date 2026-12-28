<?php

namespace Tests\Feature;

use App\EnhancedApps;
use App\Item;
use App\SupportedApps;
use Database\Seeders\UsersSeeder;
use GuzzleHttp\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process;
use Tests\Feature\Concerns\InstallsAppClasses;
use Tests\TestCase;

/**
 * Fixture app whose live stats are whatever the test sets.
 */
class GetStatsApp extends SupportedApps implements EnhancedApps
{
    /** Called for the answer of livestats() */
    public static ?\Closure $answer = null;

    public static int $created = 0;

    public $config;

    public function __construct()
    {
        self::$created++;
    }

    public function test()
    {
    }

    public function livestats()
    {
        return (self::$answer)($this);
    }

    public function url($endpoint)
    {
        return $endpoint;
    }
}

/**
 * Fixture app that prints something as soon as it is created.
 */
class GetStatsPrintingApp extends SupportedApps implements EnhancedApps
{
    public $config;

    public function __construct()
    {
        echo 'created';
    }

    public function test()
    {
    }

    public function livestats()
    {
        return json_encode(['status' => 'active', 'html' => 'printing']);
    }

    public function url($endpoint)
    {
        return $endpoint;
    }
}

/**
 * Fixture app that has live stats but does not say that it is an enhanced
 * app, as UniFi and Monit do.
 */
class GetStatsUndeclaredApp extends SupportedApps
{
    public $config;

    public function livestats()
    {
        return json_encode(['status' => 'active', 'html' => 'undeclared']);
    }
}

/**
 * Fixture app without live stats. Items of such apps have a class as well.
 */
class GetStatsPlainApp extends SupportedApps
{
    public static int $created = 0;

    public function __construct()
    {
        self::$created++;
    }
}

/**
 * Fixture class that is in the place of an app, but is not one.
 */
class GetStatsOtherClass
{
    public static int $created = 0;

    public $config;

    public function __construct()
    {
        self::$created++;
    }

    public function livestats()
    {
        return json_encode(['status' => 'active', 'html' => 'other']);
    }
}

class GetStatsTest extends TestCase
{
    use InstallsAppClasses;
    use RefreshDatabase;

    /** The name of the class behind it, which getLiveStats() finds the view by */
    private const APP = 'GetStatsApp';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UsersSeeder::class);

        GetStatsApp::$answer = null;
        GetStatsApp::$created = 0;
        GetStatsPlainApp::$created = 0;
        GetStatsOtherClass::$created = 0;
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(app_path('SupportedApps/'.self::APP));

        parent::tearDown();
    }

    /**
     * The live stats of an item whose app answers with $answer().
     */
    private function statsFor(\Closure $answer): TestResponse
    {
        // Nothing may be sent in front of the response
        $this->expectOutputString('');
        GetStatsApp::$answer = $answer;
        $item = Item::factory()->create(['class' => $this->installAppClass(GetStatsApp::class, self::APP)]);
        $buffers = ob_get_level();

        $response = $this->get('get_stats/'.$item->id);

        // One left open would hold back the response, one too few would send it early
        $this->assertSame($buffers, ob_get_level());

        return $response
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_missing_item_id_does_not_500(): void
    {
        $response = $this->get('get_stats/999999');

        $response->assertStatus(200);
        $response->assertJson(['status' => 'inactive', 'html' => '']);
    }

    public function test_throwing_app_degrades_gracefully(): void
    {
        // As the Komga failure from issue #1558: a broken view or API error
        $this->statsFor(fn () => throw new \Exception('boom'))
            ->assertExactJson(['status' => 'inactive', 'html' => '']);

        $this->assertSame(1, GetStatsApp::$created);
    }

    public function test_item_with_no_class_degrades_gracefully(): void
    {
        $item = Item::factory()->create([
            'class' => null,
        ]);

        $response = $this->get('get_stats/'.$item->id);

        $response->assertStatus(200);
        $response->assertJson(['status' => 'inactive', 'html' => '']);
    }

    public function test_the_rendered_view_of_an_app_is_returned(): void
    {
        File::ensureDirectoryExists(app_path('SupportedApps/'.self::APP));
        File::put(
            app_path('SupportedApps/'.self::APP.'/livestats.blade.php'),
            '<ul class="livestats"><li><span class="title">Queue</span><strong>{!! $queue !!}</strong></li></ul>'
        );

        $this->statsFor(fn ($app) => $app->getLiveStats('active', [
            'queue' => '5 <span>MB</span><img src="x" onerror="alert(1)">',
        ]))->assertExactJson([
            'status' => 'active',
            'html' => '<ul class="livestats"><li><span class="title">Queue</span>'
                .'<strong>5 <span>MB</span><img /></strong></li></ul>',
        ]);
    }

    public function test_json_an_app_builds_itself_is_cleaned(): void
    {
        $this->statsFor(fn () => json_encode([
            'status' => 'active',
            'html' => '<b onclick="alert(1)">ok</b><script>alert(1)</script>',
            'extra' => '<script>alert(1)</script>',
        ]))->assertExactJson(['status' => 'active', 'html' => '<b>ok</b>']);
    }

    public static function otherAnswers(): array
    {
        $html = '<b>5</b><script>alert(1)</script>';
        $stats = ['status' => 'active', 'html' => $html];
        $cleaned = ['status' => 'active', 'html' => '<b>5</b>'];
        $empty = ['status' => 'inactive', 'html' => ''];

        return [
            'an array' => [fn () => $stats, $cleaned],
            'an object' => [fn () => (object) $stats, $cleaned],
            'printed JSON' => [function () use ($stats) {
                echo json_encode($stats);
            }, $cleaned],
            'printed text before the JSON' => [function () use ($stats) {
                echo '<script>alert(1)</script>';

                return json_encode($stats);
            }, $cleaned],
            'printed text in a buffer left open' => [function () use ($stats) {
                ob_start();
                echo 'text';

                return $stats;
            }, $cleaned],
            'JSON printed to several buffers left open' => [function () use ($stats) {
                foreach (str_split(json_encode($stats), 20) as $part) {
                    echo $part;
                    ob_start();
                }
            }, $cleaned],
            'printed text after closing the buffer' => [function () use ($stats) {
                ob_end_clean();
                echo 'text';

                return $stats;
            }, $cleaned],
            'printed text between closing the buffer and opening another' => [function () use ($stats) {
                ob_end_clean();
                echo 'text';
                ob_start();

                return $stats;
            }, $cleaned],
            'printed JSON that is flushed' => [function () use ($stats) {
                echo json_encode($stats);
                ob_flush();
            }, $cleaned],
            'printed JSON in the buffer the app closes' => [function () use ($stats) {
                echo json_encode($stats);
                ob_end_flush();
            }, $cleaned],
            'printed text that is cleared before the JSON' => [function () use ($stats) {
                echo 'text';
                ob_clean();
                echo json_encode($stats);
            }, $cleaned],
            'an error with a buffer left open' => [function () {
                ob_start();
                echo 'text';

                throw new \Exception('boom');
            }, $empty],
            'a number as the html' => [fn () => ['status' => 'active', 'html' => 5], ['status' => 'active', 'html' => '5']],
            'no status' => [fn () => ['html' => $html], ['status' => 'inactive', 'html' => '<b>5</b>']],
            'a status that is not text' => [
                fn () => ['status' => ['active'], 'html' => $html],
                ['status' => 'inactive', 'html' => '<b>5</b>'],
            ],
            'html that is not text' => [fn () => ['status' => 'active', 'html' => [$html]], $empty],
            'no html' => [fn () => ['status' => 'active'], $empty],
            'only html' => [fn () => $html, $empty],
            'a JSON string' => [fn () => json_encode($html), $empty],
            'nothing' => [fn () => null, $empty],
            'false, from json_encode() on invalid text' => [fn () => false, $empty],
        ];
    }

    #[DataProvider('otherAnswers')]
    public function test_any_other_answer_becomes_a_status_and_clean_html(\Closure $answer, array $expected): void
    {
        $this->statsFor($answer)->assertExactJson($expected);
    }

    public function test_what_an_app_prints_when_it_is_created_is_left_out(): void
    {
        $this->expectOutputString('');
        $item = Item::factory()->create([
            'class' => $this->installAppClass(GetStatsPrintingApp::class, 'GetStatsPrintingTestApp'),
        ]);

        $this->get('get_stats/'.$item->id)->assertExactJson(['status' => 'active', 'html' => 'printing']);
    }

    public static function endings(): array
    {
        $inactive = '{"status":"inactive","html":""}';

        return [
            'after printing an error' => ['ob_start(); echo "no connection"; exit;', $inactive, 'no connection'],
            'after printing its JSON' => [
                'echo json_encode(["status" => "active", "html" => "<a>5</a>"]); exit;',
                '{"status":"active","html":"5"}',
                '',
            ],
            // Its class lacks the methods of the interface
            'with a fatal error' => [
                'echo "text"; eval("class Incomplete implements \\App\\EnhancedApps {}");',
                $inactive,
                'Class Incomplete contains 3 abstract methods',
            ],
            'by printing more than fits in memory' => [
                'ini_set("memory_limit", "64M"); ob_start(); while (true) { echo str_repeat("text ", 200000); }',
                $inactive,
                'Allowed memory size',
            ],
        ];
    }

    /** Runs the live stats of an app with this code, see the fixture */
    private function liveStatsProcess(array $options, string $code): Process
    {
        return new Process(
            [PHP_BINARY, '-d', 'display_errors=0', ...$options, __DIR__.'/fixtures/live_stats.php'],
            base_path(),
            ['APP_RUNNING_IN_CONSOLE' => 'false', 'LOG_CHANNEL' => 'stderr', 'LIVE_STATS_CODE' => $code]
        );
    }

    #[TestWith(['ob_flush(); flush();'], 'and returns nothing')]
    #[TestWith(['ob_flush(); flush(); exit;'], 'and ends the script')]
    public function test_an_app_that_flushes_its_output_still_gets_a_json_answer(string $ending): void
    {
        // The command line does not mind headers that are sent twice, a web server does
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $server = $this->liveStatsProcess(
            ['-S', $address],
            'echo json_encode(["status" => "active", "html" => "<a>5</a>"]); '.$ending
        );
        $server->start();

        try {
            $server->waitUntil(fn ($type, $output) => str_contains($output, 'started'));
            $response = (new Client)->get('http://'.$address, ['timeout' => 20]);
        } finally {
            $server->stop();
        }

        $this->assertSame('{"status":"active","html":"5"}', (string) $response->getBody());
        $this->assertStringStartsWith('application/json', $response->getHeaderLine('Content-Type'));
    }

    #[DataProvider('endings')]
    public function test_an_app_that_ends_the_script_leaves_one_answer(
        string $ending,
        string $expected,
        string $logged
    ): void {
        // It would end the tests too
        $process = $this->liveStatsProcess([], $ending);
        $process->run();

        $this->assertSame($expected, $process->getOutput());
        // The reason is not lost
        if ($logged === '') {
            $this->assertSame('', $process->getErrorOutput());
        } else {
            $this->assertStringContainsString($logged, $process->getErrorOutput());
        }
    }

    public function test_a_class_with_a_leading_backslash_still_works(): void
    {
        // The form in which early versions stored it
        GetStatsApp::$answer = fn () => ['status' => 'active', 'html' => 'ok'];
        $item = Item::factory()->create([
            'class' => '\\'.$this->installAppClass(GetStatsApp::class, self::APP),
        ]);

        $this->get('get_stats/'.$item->id)->assertExactJson(['status' => 'active', 'html' => 'ok']);
    }

    public function test_an_app_that_does_not_declare_its_live_stats_still_works(): void
    {
        $item = Item::factory()->create([
            'class' => $this->installAppClass(GetStatsUndeclaredApp::class, 'GetStatsUndeclaredTestApp'),
        ]);

        $this->get('get_stats/'.$item->id)->assertExactJson(['status' => 'active', 'html' => 'undeclared']);
    }

    public function test_nothing_but_an_app_with_live_stats_is_created(): void
    {
        GetStatsApp::$answer = fn () => ['status' => 'active', 'html' => 'ok'];
        $classes = [
            // Not an app's class, although it could answer
            GetStatsApp::class,
            // An app's class without live stats
            $this->installAppClass(GetStatsPlainApp::class, 'GetStatsPlainTestApp'),
            // In the place of an app, but not one
            $this->installAppClass(GetStatsOtherClass::class, 'GetStatsOtherTestClass'),
            // Not installed
            'App\SupportedApps\GetStatsMissingApp\GetStatsMissingApp',
        ];

        foreach ($classes as $class) {
            $item = Item::factory()->create(['class' => $class]);

            $this->get('get_stats/'.$item->id)
                ->assertStatus(200)
                ->assertExactJson(['status' => 'inactive', 'html' => '']);
        }

        $this->assertSame(0, GetStatsApp::$created);
        $this->assertSame(0, GetStatsPlainApp::$created);
        $this->assertSame(0, GetStatsOtherClass::$created);
    }
}
