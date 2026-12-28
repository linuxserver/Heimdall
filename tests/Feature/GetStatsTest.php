<?php

namespace Tests\Feature;

use App\EnhancedApps;
use App\Item;
use App\SupportedApps;
use Database\Seeders\UsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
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
        return [
            'nothing sent yet' => ['', '{"status":"inactive","html":""}'],
            // As Laravel does after a fatal error
            'an error page sent first' => ['error page', 'error page'],
        ];
    }

    #[DataProvider('endings')]
    public function test_an_app_that_ends_the_script_leaves_one_answer(string $sentFirst, string $expected): void
    {
        // In a process of its own, as it would end the tests too
        $process = new Process([PHP_BINARY, '--', $sentFirst], base_path(), input: <<<'PHP'
            <?php
            namespace App\SupportedApps\GetStatsEndingApp;

            require 'vendor/autoload.php';

            register_shutdown_function(function () use ($argv) {
                if ($argv[1] !== '') {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    echo $argv[1];
                }
            });

            class GetStatsEndingApp extends \App\SupportedApps
            {
                public $config;

                public function livestats()
                {
                    ob_start();
                    echo 'no connection';
                    exit;
                }
            }

            (new \ReflectionMethod(\App\Http\Controllers\ItemController::class, 'liveStats'))->invoke(
                new \App\Http\Controllers\ItemController,
                new \App\Item(['class' => GetStatsEndingApp::class]),
                new \Illuminate\Http\JsonResponse(['status' => 'inactive', 'html' => ''])
            );
            PHP);
        $process->mustRun();

        $this->assertSame($expected, $process->getOutput());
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
