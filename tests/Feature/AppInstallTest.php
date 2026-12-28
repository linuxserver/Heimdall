<?php

namespace Tests\Feature;

use App\Application;
use App\SupportedApps;
use Composer\Autoload\ClassLoader;
use ErrorException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\FakesAppSource;
use Tests\TestCase;
use ZipArchive;

/**
 * An app's archive only fills the app's own folder. One that holds anything
 * else is refused as a whole and leaves an installed version as it was.
 */
class AppInstallTest extends TestCase
{
    use FakesAppSource;
    use RefreshDatabase;

    private const APP = 'InstallTestApp';

    private const SHA = '0371d3bff0265d5a33bbcb8d6b06869420acc184';

    private const NEXT_SHA = '117c99331aaf637b8fd2274814bdc3c166419edf';

    private const APP_CLASS = '<?php namespace App\SupportedApps\InstallTestApp; class InstallTestApp extends \App\SupportedApps {}';

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        // Apps are installed in a folder of the test's own, and loaded from it.
        $this->folder = sys_get_temp_dir().'/heimdall-apps-'.getmypid();
        File::deleteDirectory($this->folder);
        File::ensureDirectoryExists($this->folder);
        $this->app->useAppPath($this->folder);
        $this->loadAppsFrom([$this->folder.'/SupportedApps']);
    }

    protected function tearDown(): void
    {
        $this->loadAppsFrom([]);
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    private function loadAppsFrom(array $folders): void
    {
        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            $loader->setPsr4('App\\SupportedApps\\', $folders);
        }
    }

    /**
     * @param array<string, string> $files name => contents; a name that ends
     *     in a slash is a folder
     */
    private function archive(array $files, ?callable $change = null): string
    {
        $path = tempnam(sys_get_temp_dir(), 'heimdall-test');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            str_ends_with($name, '/') ? $zip->addEmptyDir($name) : $zip->addFromString($name, $contents);
        }
        if ($change !== null) {
            $change($zip);
        }
        $zip->close();

        try {
            return file_get_contents($path);
        } finally {
            unlink($path);
        }
    }

    private function appFiles(array $extra = []): array
    {
        return [
            self::APP.'/' => '',
            self::APP.'/'.self::APP.'.php' => self::APP_CLASS,
            self::APP.'/app.json' => '{}',
        ] + $extra;
    }

    private function install(string $archive, string $name = self::APP): bool
    {
        $this->answerWith(new Response(200, [], $archive));

        return SupportedApps::getFiles((object) ['name' => $name, 'sha' => self::SHA]);
    }

    private function installOldVersion(): void
    {
        $this->putInFolder(self::APP.'.php', self::APP_CLASS);
        $this->putInFolder('livestats.blade.php', 'old');
    }

    private function putInFolder(string $file, string $contents): void
    {
        $path = app_path('SupportedApps/'.self::APP.'/'.$file);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $contents);
    }

    /**
     * @return array<string, string> every file below the app folder => contents
     */
    private function installed(): array
    {
        $files = [];
        foreach (File::allFiles($this->folder, true) as $file) {
            $files[$file->getRelativePathname()] = $file->getContents();
        }
        ksort($files);

        return $files;
    }

    /**
     * @return string[] everything in app/SupportedApps, hidden or not
     */
    private function appFolders(): array
    {
        return array_values(array_diff(scandir(app_path('SupportedApps')), ['.', '..']));
    }

    /**
     * Allowed
     */

    public function test_an_app_is_installed_in_its_own_folder(): void
    {
        $this->assertTrue($this->install($this->archive($this->appFiles([
            self::APP.'/views/part.blade.php' => 'part',
            self::APP.'/empty.txt' => '',
        ]))));

        $this->assertSame([
            'SupportedApps/'.self::APP.'/'.self::APP.'.php' => self::APP_CLASS,
            'SupportedApps/'.self::APP.'/app.json' => '{}',
            'SupportedApps/'.self::APP.'/empty.txt' => '',
            'SupportedApps/'.self::APP.'/views/part.blade.php' => 'part',
        ], $this->installed());

        foreach (['SupportedApps', 'SupportedApps/'.self::APP, 'SupportedApps/'.self::APP.'/views'] as $folder) {
            $this->assertSame(0, fileperms(app_path($folder)) & 0022, $folder.' is only writable by its owner');
        }
    }

    public function test_an_update_replaces_the_archives_files_and_keeps_the_others(): void
    {
        $this->installOldVersion();
        $this->putInFolder('icon.png', 'icon');

        $this->assertTrue($this->install($this->archive($this->appFiles([self::APP.'/livestats.blade.php' => 'new']))));

        $files = $this->installed();
        $this->assertSame('new', $files['SupportedApps/'.self::APP.'/livestats.blade.php']);
        $this->assertSame('icon', $files['SupportedApps/'.self::APP.'/icon.png']);
        $this->assertSame([self::APP], $this->appFolders());
    }

    public function test_an_app_name_may_have_spaces_and_letters_outside_ascii(): void
    {
        $this->assertTrue($this->install($this->archive(['RompЯ/RompЯ.php' => '<?php']), 'Romp Я'));

        $this->assertSame(['SupportedApps/RompЯ/RompЯ.php' => '<?php'], $this->installed());
    }

    /**
     * Refused
     */

    public static function otherEntries(): array
    {
        return [
            'another app' => ['Emby/Emby.php'],
            'beside the app folders' => ['notes.txt'],
            'a folder that starts the same' => [self::APP.'2/file.php'],
            'the folder in another case' => [strtolower(self::APP).'/file.php'],
            'a file in place of the folder' => [self::APP],
            'an empty folder of another app' => ['Emby/'],
            'a parent folder' => ['../file.php'],
            'a parent folder further on' => [self::APP.'/../Emby/Emby.php'],
            'a parent folder at the end' => [self::APP.'/..'],
            'an absolute path' => ['/'.self::APP.'/file.php'],
            'the same folder' => ['./'.self::APP.'/file.php'],
            'the same folder further on' => [self::APP.'/./file.php'],
            'a folder without a name' => [self::APP.'//file.php'],
            'a backslash' => [self::APP.'/..\\file.php'],
            'a line break' => [self::APP."/file\n.php"],
        ];
    }

    #[DataProvider('otherEntries')]
    public function test_an_archive_with_an_entry_elsewhere_is_refused(string $name): void
    {
        $this->assertRefused($this->archive($this->appFiles([$name => ''])));
    }

    public function test_an_archive_with_a_link_is_refused(): void
    {
        $this->assertRefused($this->archive(
            $this->appFiles([self::APP.'/link' => '/etc']),
            fn (ZipArchive $zip) => $zip->setExternalAttributesName(
                self::APP.'/link',
                ZipArchive::OPSYS_UNIX,
                0120777 << 16
            )
        ));
    }

    public function test_an_archive_with_too_many_entries_is_refused(): void
    {
        $files = [];
        for ($i = 0; $i < 200; $i++) {
            $files[self::APP.'/'.$i.'.txt'] = '';
        }

        $this->assertRefused($this->archive($this->appFiles($files)));
    }

    public function test_an_archive_that_unpacks_to_too_much_is_refused(): void
    {
        $half = str_repeat('0', 5 * 1024 * 1024);

        $this->assertRefused($this->archive($this->appFiles([self::APP.'/a' => $half, self::APP.'/b' => $half])));
    }

    public function test_an_archive_that_understates_a_size_is_refused(): void
    {
        $archive = $this->archive(
            $this->appFiles([self::APP.'/large.txt' => str_repeat('0', 5000)]),
        );
        $this->assertSame(2, substr_count($archive, pack('V', 5000)));

        $this->assertRefused(str_replace(pack('V', 5000), pack('V', 50), $archive));
    }

    public static function sameNames(): array
    {
        return ['the same' => ['a.txt'], 'in another case' => ['A.txt']];
    }

    #[DataProvider('sameNames')]
    public function test_an_archive_with_two_files_of_one_name_is_refused(string $name): void
    {
        $archive = $this->archive($this->appFiles([self::APP.'/a.txt' => '1', self::APP.'/b.txt' => '2']));

        $this->assertRefused(str_replace(self::APP.'/b.txt', self::APP.'/'.$name, $archive));
    }

    public function test_an_archive_without_the_apps_class_is_refused(): void
    {
        $this->assertRefused($this->archive([self::APP.'/app.json' => '{}']));
    }

    public static function invalidClasses(): array
    {
        return [
            'a syntax error' => ['<?php class {'],
            'an error in a modifier' => ['<?php class A { public public $a; }'],
        ];
    }

    #[DataProvider('invalidClasses')]
    public function test_an_archive_whose_class_is_not_valid_php_is_refused(string $class): void
    {
        $this->assertRefused($this->archive([self::APP.'/'.self::APP.'.php' => $class]));
    }

    public function test_an_answer_that_is_not_an_archive_is_refused(): void
    {
        $this->expectOutputString('');

        $this->assertRefused('<html>Log in to the network</html>');
    }

    /**
     * Refused both as a first install and as an update, with nothing written.
     */
    private function assertRefused(string $archive): void
    {
        $this->assertFalse($this->install($archive));
        $this->assertSame([], $this->installed());
        $this->assertDirectoryDoesNotExist(app_path('SupportedApps/'.self::APP));

        $this->installOldVersion();
        $before = $this->installed();
        $this->assertFalse($this->install($archive));
        $this->assertSame($before, $this->installed());
    }

    public function test_an_install_that_cannot_be_written_is_not_left_half_done(): void
    {
        // "views" cannot be both a file and a folder.
        $this->assertRefused($this->archive($this->appFiles([
            self::APP.'/views' => 'file',
            self::APP.'/views/part.blade.php' => 'part',
        ])));

        $this->assertSame([self::APP], $this->appFolders());
    }

    public function test_an_update_that_stops_part_way_is_undone(): void
    {
        $this->installOldVersion();
        $this->putInFolder('views/part.blade.php', 'old');
        $before = $this->installed();

        // The last file cannot take the place of the "views" folder.
        $this->assertFalse($this->install($this->archive($this->appFiles([
            self::APP.'/livestats.blade.php' => 'new',
            self::APP.'/new/part/new.txt' => 'new',
            self::APP.'/views' => 'file',
        ]))));

        $this->assertSame($before, $this->installed());
        $this->assertSame([self::APP], $this->appFolders());
        $this->assertDirectoryDoesNotExist(app_path('SupportedApps/'.self::APP.'/new'));
    }

    /**
     * @param callable $before is given the path and target of each move first
     */
    private function beforeEachMove(callable $before): void
    {
        File::swap(new class ($before) extends Filesystem {
            public function __construct(private $before)
            {
            }

            public function move($path, $target)
            {
                ($this->before)($path, $target);

                return parent::move($path, $target);
            }
        });
    }

    public function test_a_file_that_is_cut_short_by_a_failed_update_is_put_back(): void
    {
        $this->installOldVersion();
        $before = $this->installed();
        // As when the app is on another disk, which is full.
        $this->beforeEachMove(function (string $path, string $target) {
            if (str_contains($path, '/new/') && str_ends_with($target, '/livestats.blade.php')) {
                file_put_contents($target, 'ne');
                throw new ErrorException('No space left on device');
            }
        });

        $this->assertFalse($this->install($this->archive($this->appFiles([self::APP.'/livestats.blade.php' => 'new']))));

        $this->assertSame($before, $this->installed());
    }

    public function test_one_file_that_cannot_be_put_back_does_not_keep_the_others_from_it(): void
    {
        $this->installOldVersion();
        $this->putInFolder('app.json', 'old');
        $before = $this->installed();
        $this->beforeEachMove(function (string $path, string $target) {
            if (str_ends_with($path, '/last.txt') || str_ends_with($path, '/old/'.self::APP.'/app.json')) {
                throw new ErrorException('Permission denied');
            }
        });

        $this->assertFalse($this->install($this->archive($this->appFiles([
            self::APP.'/livestats.blade.php' => 'new',
            self::APP.'/last.txt' => 'new',
        ]))));

        $before['SupportedApps/'.self::APP.'/app.json'] = '{}';
        $this->assertSame($before, $this->installed());
    }

    /**
     * What an install that was stopped left behind
     */

    private function workFolder(int $age): string
    {
        $folder = app_path('SupportedApps/.'.self::APP.'-01234567');
        File::ensureDirectoryExists($folder.'/new/'.self::APP);
        touch($folder, time() - $age);

        return $folder;
    }

    public function test_an_install_deletes_what_an_earlier_one_left_behind(): void
    {
        $this->workFolder(2 * 3600);

        $this->assertTrue($this->install($this->archive($this->appFiles())));

        $this->assertSame([self::APP], $this->appFolders());
    }

    public function test_an_install_keeps_the_work_folder_of_one_that_is_still_running(): void
    {
        $folder = $this->workFolder(60);

        $this->assertTrue($this->install($this->archive($this->appFiles())));

        $this->assertSame([basename($folder), self::APP], $this->appFolders());
    }

    public function test_an_install_goes_on_when_the_work_folder_of_another_has_just_gone(): void
    {
        File::swap(new class extends Filesystem {
            public function glob($pattern, $flags = 0)
            {
                return [str_replace('*', '01234567', $pattern)];
            }
        });

        $this->assertTrue($this->install($this->archive($this->appFiles())));
    }

    public function test_registering_all_local_apps_skips_a_work_folder(): void
    {
        $this->workFolder(60);

        Artisan::call('register:app', ['folder' => 'all']);

        $this->assertSame('', Artisan::output());
    }

    public static function appsWithoutADownload(): array
    {
        return [
            'no sha' => [self::APP, null],
            'empty sha' => [self::APP, ''],
            'short sha' => [self::APP, substr(self::SHA, 1)],
            'long sha' => [self::APP, self::SHA.'0'],
            'sha with a line break' => [self::APP, self::SHA."\n"],
            'sha that is a path' => [self::APP, '../icons/'.self::SHA],
            'name without letters' => ['!?', self::SHA],
        ];
    }

    #[DataProvider('appsWithoutADownload')]
    public function test_nothing_is_requested_without_a_valid_sha_and_name(string $name, ?string $sha): void
    {
        $mock = $this->answerWith(new Response(200, [], $this->archive($this->appFiles())));

        $this->assertFalse(SupportedApps::getFiles((object) ['name' => $name, 'sha' => $sha]));

        $this->assertSame(1, $mock->count());
        $this->assertSame([], $this->installed());
    }

    /**
     * Installing and updating by app id
     */

    private function listApp(array $details): void
    {
        $storage = $this->folder.'/storage';
        File::ensureDirectoryExists($storage.'/app');
        $this->app->useStoragePath($storage);
        $app = array_filter($details + $this->details(), fn ($value) => $value !== null);
        File::put($storage.'/app/supportedapps.json', json_encode(['apps' => [$app]]));
    }

    private function details(): array
    {
        return [
            'appid' => 'install-test',
            'name' => self::APP,
            'icon' => 'icon.png',
            'website' => 'https://example.com',
            'license' => 'MIT',
            'tile_background' => 'dark',
        ];
    }

    private function registerLocally(array $details = []): void
    {
        $this->putInFolder(self::APP.'.php', self::APP_CLASS);
        SupportedApps::saveApp((object) ($details + $this->details()), new Application);
    }

    public static function failedUpdates(): array
    {
        return [
            'not found' => [new Response(404)],
            'refused' => [new Response(200, [], 'not an archive')],
            'unreachable' => [new ConnectException('Unreachable', new Request('GET', 'files'))],
        ];
    }

    #[DataProvider('failedUpdates')]
    public function test_a_failed_update_keeps_the_installed_version_and_is_tried_again(
        Response|ConnectException $failure
    ): void {
        $this->listApp(['sha' => self::SHA]);
        $this->answerWith(
            new Response(200, [], $this->archive($this->appFiles([self::APP.'/version' => '1']))),
            $failure
        );
        $version = app_path('SupportedApps/'.self::APP.'/version');
        $sha = fn () => Application::find('install-test')->sha;

        Application::getApp('install-test');
        $this->assertSame(['1', self::SHA], [File::get($version), $sha()]);

        $this->listApp(['sha' => self::NEXT_SHA]);
        Application::getApp('install-test');
        $this->assertSame(['1', self::SHA], [File::get($version), $sha()]);

        $this->answerWith(new Response(200, [], $this->archive($this->appFiles([self::APP.'/version' => '2']))));
        Application::getApp('install-test');
        $this->assertSame(['2', self::NEXT_SHA], [File::get($version), $sha()]);
    }

    public function test_an_app_that_another_request_installs_is_not_downloaded_again(): void
    {
        $this->listApp(['sha' => self::SHA]);
        $mock = $this->answerWith(new Response(404));
        $lock = Cache::lock('get-app-install-test', 90);
        $this->assertTrue($lock->get());
        Sleep::fake();
        Sleep::whenFakingSleep(function () use ($lock) {
            $this->registerLocally(['sha' => self::SHA]);
            $lock->release();
        });

        $this->assertSame(self::APP, Application::getApp('install-test')->name);

        $this->assertSame(1, $mock->count());
        $this->assertSame(self::SHA, Application::find('install-test')->sha);
    }

    public function test_an_app_that_is_installed_from_its_database_row_keeps_its_icon(): void
    {
        $this->registerLocally(['sha' => self::SHA]);
        File::deleteDirectory(app_path('SupportedApps/'.self::APP));
        $this->answerWith(new Response(200, [], $this->archive($this->appFiles())));

        Application::getApp('install-test');

        $this->assertDirectoryExists(app_path('SupportedApps/'.self::APP));
        $this->assertSame('icons/icon.png', Application::find('install-test')->icon);
    }

    public static function unusableApps(): array
    {
        return [
            'without its class' => ['<?php', ['name' => 'Unusable App']],
            'without an icon in the list' => [self::APP_CLASS, ['icon' => null]],
        ];
    }

    #[DataProvider('unusableApps')]
    public function test_an_app_that_cannot_be_registered_does_not_stop_the_others(string $class, array $details): void
    {
        $this->listApp(['sha' => self::SHA] + $details);
        $name = $details['name'] ?? self::APP;
        $folder = className($name);
        $this->answerWith(new Response(200, [], $this->archive([$folder.'/'.$folder.'.php' => $class])));

        $this->assertSame($name, Application::getApp('install-test')->name);

        $this->assertNull(Application::find('install-test'));
    }

    private function assertLoadsWithoutADownload(): void
    {
        $mock = $this->answerWith(new Response(404));

        $this->assertSame(self::APP, Application::getApp('install-test')->name);

        $this->assertSame(1, $mock->count());
    }

    public function test_a_private_app_works_without_the_app_source(): void
    {
        $this->registerLocally();

        $this->assertLoadsWithoutADownload();
    }

    public function test_a_listed_app_without_a_sha_uses_the_local_folder(): void
    {
        $this->registerLocally();
        $this->listApp([]);

        $this->assertLoadsWithoutADownload();
    }

    public function test_a_private_app_whose_folder_is_gone_does_not_fail(): void
    {
        $this->registerLocally();
        File::deleteDirectory(app_path('SupportedApps/'.self::APP));

        $this->assertLoadsWithoutADownload();
    }
}
