<?php

namespace Tests\Feature;

use App\Application;
use App\Helpers\AppSource;
use App\Item;
use App\Jobs\ProcessApps;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\FakesAppSource;
use Tests\TestCase;

/**
 * A refresh of the app list replaces the stored list only with another list,
 * and one that brings none does not stop Heimdall or the job.
 */
class AppListRefreshTest extends TestCase
{
    use FakesAppSource;
    use RefreshDatabase;

    private const OLD_LIST = '{"appcount":1,"apps":[{"appid":"old","name":"Old App"}]}';

    private const SHA = '0371d3bff0265d5a33bbcb8d6b06869420acc184';

    private string $storage;

    private bool $reachableAtBoot = true;

    public function createApplication()
    {
        // Its own storage folder: these tests write the list there.
        $this->storage = sys_get_temp_dir().'/heimdall-list-'.getmypid();
        $files = new Filesystem;
        foreach (['app', 'framework/views', 'framework/cache/data', 'logs'] as $folder) {
            $files->ensureDirectoryExists($this->storage.'/'.$folder);
        }
        $files->put($this->storage.'/app/supportedapps.json', self::OLD_LIST);

        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->useStoragePath($this->storage);
        $app->beforeBootstrapping(BootProviders::class, fn ($app) => $app->instance(
            AppSource::class,
            new AppSource(HandlerStack::create(fn ($request) => $this->reachableAtBoot
                ? Create::promiseFor(new Response(200, [], self::OLD_LIST))
                : Create::rejectionFor(new ConnectException('Unreachable', $request))))
        ));
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        (new Filesystem)->deleteDirectory($this->storage);
    }

    private function storedList(): string
    {
        return File::get(storage_path('app/supportedapps.json'));
    }

    public function test_heimdall_starts_on_an_empty_database_without_the_app_source(): void
    {
        // A new application has an empty database, so it migrates, seeds and
        // asks for the list while it starts.
        $this->reachableAtBoot = false;
        $this->refreshApplication();

        $this->assertSame(self::OLD_LIST, $this->storedList());
        $this->get('/')->assertOk();
    }

    public function test_the_list_is_replaced_by_a_newer_one(): void
    {
        $list = File::get(base_path('storage/app/supportedapps.json'));
        $this->answerWith(new Response(200, [], $list));

        ProcessApps::dispatchSync();

        $this->assertSame($list, $this->storedList());
        $this->assertGreaterThan(600, Application::apps()->count());
    }

    public function test_the_list_is_stored_when_its_folder_is_missing(): void
    {
        File::deleteDirectory(storage_path('app'));
        $this->answerWith(new Response(200, [], self::OLD_LIST));

        ProcessApps::dispatchSync();

        $this->assertSame(self::OLD_LIST, $this->storedList());
    }

    public static function answersWithoutAList(): array
    {
        $list = '{"apps":[{"appid":"new","name":"New App"}]}';

        return [
            'server error' => [500, $list],
            'not found' => [404, '<html>Not found</html>'],
            'nothing' => [200, ''],
            'a web page' => [200, '<html>Log in to the network</html>'],
            'half a list' => [200, substr($list, 0, 30)],
            'null' => [200, 'null'],
            'a bare list' => [200, '[{"appid":"new","name":"New App"}]'],
            'no apps key' => [200, '{"appcount":0}'],
            'no apps' => [200, '{"appcount":0,"apps":[]}'],
            'apps is text' => [200, '{"apps":"none"}'],
            'an app that is text' => [200, '{"apps":[{"appid":"new","name":"New App"},"Other"]}'],
            'an app without a name' => [200, '{"apps":[{"appid":"new"}]}'],
            'an app without an id' => [200, '{"apps":[{"name":"New App"}]}'],
            'an app whose name is a list' => [200, '{"apps":[{"appid":"new","name":["New App"]}]}'],
        ];
    }

    #[DataProvider('answersWithoutAList')]
    public function test_the_stored_list_is_kept_when_the_answer_is_not_a_list(int $status, string $body): void
    {
        $this->answerWith(new Response($status, [], $body));

        ProcessApps::dispatchSync();

        $this->assertSame(self::OLD_LIST, $this->storedList());
    }

    public function test_an_unreachable_app_source_does_not_fail_the_job(): void
    {
        $this->seed();
        $app = new Application;
        $app->forceFill(['appid' => 'mine', 'name' => 'My App'])->save();
        Item::factory()->create(['class' => $app->class()]);
        $mock = $this->answerWith(new ConnectException('Unreachable', new Request('GET', 'list.json')));

        ProcessApps::dispatchSync();

        $this->assertSame(self::OLD_LIST, $this->storedList());
        // The rest of the job does not depend on the list.
        $this->assertSame($app->class(), $app->fresh()->class);
        $this->assertSame(0, $mock->count());
    }

    public static function refreshes(): array
    {
        $list = '{"apps":[{"appid":"mine","name":"My App","sha":"'.self::SHA.'"}]}';

        return [
            'a new list' => [new Response(200, [], $list), 0],
            'no list' => [new Response(500), 1],
        ];
    }

    #[DataProvider('refreshes')]
    public function test_missing_apps_are_only_downloaded_after_a_refresh(Response $answer, int $left): void
    {
        $this->seed();
        $app = new Application;
        $app->forceFill(['appid' => 'mine', 'name' => 'My App', 'sha' => self::SHA]);
        $app->forceFill(['class' => $app->class()])->save();
        Item::factory()->create(['class' => $app->class]);
        $mock = $this->answerWith($answer, new Response(404));

        ProcessApps::dispatchSync();

        $this->assertSame($left, $mock->count());
    }

    public function test_missing_apps_are_downloaded_when_the_list_cannot_be_stored(): void
    {
        $this->seed();
        $app = new Application;
        $app->forceFill(['appid' => 'mine', 'name' => 'My App', 'sha' => self::SHA]);
        $app->forceFill(['class' => $app->class()])->save();
        Item::factory()->create(['class' => $app->class]);
        // A folder in the list's place cannot be replaced by a file.
        File::delete(storage_path('app/supportedapps.json'));
        File::makeDirectory(storage_path('app/supportedapps.json'));
        $mock = $this->answerWith(new Response(200, [], self::OLD_LIST), new Response(404));

        ProcessApps::dispatchSync();

        $this->assertSame(0, $mock->count());
        $this->assertSame([storage_path('app/supportedapps.json')], File::glob(storage_path('app/supportedapps*')));
    }

    public static function unreadableLists(): array
    {
        return ['missing' => [null], 'empty' => [''], 'a web page' => ['<html></html>'], 'no apps key' => ['{}']];
    }

    #[DataProvider('unreadableLists')]
    public function test_the_item_form_opens_without_a_stored_list(?string $contents): void
    {
        $this->seed();
        $path = storage_path('app/supportedapps.json');
        $contents === null ? File::delete($path) : File::put($path, $contents);

        $this->assertCount(0, Application::apps());
        $this->get('/items/create')->assertOk();
    }
}
