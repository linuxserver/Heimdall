<?php

namespace Tests\Feature;

use App\Item;
use App\ItemTag;
use App\Services\ItemBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ItemBackupTest extends TestCase
{
    use RefreshDatabase;

    private string $png;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Storage::fake('public');

        // A real 1x1 PNG, so isImage() accepts it
        $this->png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        );
    }

    /**
     * @param  array<string, string>  $files  zip entry name => contents
     */
    private function zipUpload(array $files, string $name = 'HeimdallExport.zip'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'heimdall-test-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $entry => $contents) {
            $zip->addFromString($entry, $contents);
        }
        $zip->close();

        return new UploadedFile($path, $name, 'application/zip', null, true);
    }

    private function exportJson(array $items): string
    {
        return json_encode($items);
    }

    /**
     * A small zip whose icons are each as large as one icon may be.
     */
    private function largeIconsUpload(int $apps, int $icons): UploadedFile
    {
        // A real PNG padded with zeros, so it compresses to almost nothing
        $icon = tempnam(sys_get_temp_dir(), 'heimdall-test-');
        file_put_contents($icon, str_pad($this->png, ItemBackup::MAX_ICON_BYTES, "\0"));

        $path = tempnam(sys_get_temp_dir(), 'heimdall-test-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $items = [];
        for ($i = 0; $i < $apps; $i++) {
            $items[] = ['title' => "App $i", 'url' => "http://app$i", 'icon' => 'icons/'.($i % $icons).'.png'];
        }
        $zip->addFromString('HeimdallExport.json', $this->exportJson($items));
        for ($i = 0; $i < $icons; $i++) {
            $zip->addFile($icon, "icons/$i.png");
        }
        $zip->close();
        unlink($icon);

        return new UploadedFile($path, 'HeimdallExport.zip', 'application/zip', null, true);
    }

    /**
     * Export everything and import that same zip.
     *
     * @return array<string, string|null> item title => stored icon path
     */
    private function exportAndImport(): array
    {
        $zip = $this->get(route('items.export.backup'))->assertOk()->getFile()->getPathname();
        $upload = new UploadedFile($zip, 'HeimdallExport.zip', 'application/zip', null, true);

        return collect($this->post(route('items.import.backup'), ['backup' => $upload])->assertOk()->json('items'))
            ->pluck('icon', 'title')
            ->all();
    }

    public function test_the_zip_export_holds_the_data_and_the_icons(): void
    {
        Storage::disk('public')->put('icons/plex.png', $this->png);
        $tag = Item::factory()->create(['title' => 'Media', 'type' => 1]);
        $plex = Item::factory()->create(['title' => 'Plex', 'icon' => 'icons/plex.png']);
        Item::factory()->create(['title' => 'No Icon', 'icon' => null]);
        ItemTag::factory()->create(['item_id' => $plex->id, 'tag_id' => $tag->id]);

        $response = $this->get(route('items.export.backup'));

        $response->assertOk();
        $this->assertSame('application/zip', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('HeimdallExport.zip', $response->headers->get('Content-Disposition'));

        $zip = new ZipArchive;
        $zip->open($response->getFile()->getPathname());
        $items = collect(json_decode($zip->getFromName('HeimdallExport.json'), true))->keyBy('title');
        $this->assertSame('icons/plex.png', $items['Plex']['icon']);
        $this->assertSame(['Media'], $items['Plex']['tags']);
        $this->assertNull($items['No Icon']['icon']);
        $this->assertSame($this->png, $zip->getFromName('icons/plex.png'));
        $zip->close();
    }

    public function test_the_data_only_export_has_no_icon_field(): void
    {
        Item::factory()->create(['title' => 'Plex', 'icon' => 'icons/plex.png']);

        $this->get('api/item')->assertOk()->assertJsonMissingPath('0.icon');
    }

    public function test_previewing_a_zip_reports_its_contents_without_saving(): void
    {
        $upload = $this->zipUpload([
            'HeimdallExport.json' => $this->exportJson([
                ['title' => 'Plex', 'url' => 'http://plex', 'icon' => 'icons/plex.png'],
                ['title' => 'Sonarr', 'url' => 'http://sonarr', 'icon' => null],
            ]),
            'icons/plex.png' => $this->png,
        ]);

        $this->post(route('items.import.backup'), ['backup' => $upload, 'preview' => 1])
            ->assertOk()
            ->assertExactJson(['items' => 2, 'icons' => 1]);

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_importing_a_zip_stores_the_icons_and_points_items_at_them(): void
    {
        $upload = $this->zipUpload([
            'HeimdallExport.json' => $this->exportJson([
                ['title' => 'Plex', 'url' => 'http://plex', 'icon' => 'icons/plex.png'],
            ]),
            'icons/plex.png' => $this->png,
        ]);

        $response = $this->post(route('items.import.backup'), ['backup' => $upload]);

        $stored = 'icons/'.md5($this->png).'.png';
        $response->assertOk()->assertJsonPath('items.0.icon', $stored)->assertJsonPath('icons', 1);
        Storage::disk('public')->assertExists($stored);

        // The importer then creates the item with that icon
        $this->postJson('api/item', $response->json('items.0') + ['tags' => [0]])->assertOk();
        $this->assertSame($stored, Item::where('title', 'Plex')->value('icon'));
    }

    /**
     * The importer creates the apps one by one, and reports the ones that are
     * refused.
     */
    public function test_an_app_with_an_address_that_cannot_be_linked_is_refused_on_its_own(): void
    {
        $upload = $this->zipUpload([
            'HeimdallExport.json' => $this->exportJson([
                ['title' => 'Before', 'url' => 'http://before'],
                ['title' => 'Refused', 'url' => 'javascript:alert(1)'],
                ['title' => 'After', 'url' => 'ssh://after'],
            ]),
        ]);

        $items = $this->post(route('items.import.backup'), ['backup' => $upload])->assertOk()->json('items');

        $this->postJson('api/item', $items[0])->assertOk();
        $this->postJson('api/item', $items[1])->assertJsonValidationErrors('url');
        $this->postJson('api/item', $items[2])->assertOk();
        $this->assertSame(['After', 'Before'], Item::where('type', 0)->orderBy('title')->pluck('title')->all());
    }

    public function test_unsafe_or_invalid_icons_are_dropped(): void
    {
        $upload = $this->zipUpload([
            'HeimdallExport.json' => $this->exportJson([
                ['title' => 'Traversal', 'url' => 'http://a', 'icon' => '../../.env'],
                ['title' => 'Elsewhere', 'url' => 'http://b', 'icon' => 'other/x.png'],
                ['title' => 'Not An Image', 'url' => 'http://c', 'icon' => 'icons/fake.png'],
                ['title' => 'Php', 'url' => 'http://d', 'icon' => 'icons/shell.php'],
                ['title' => 'Missing', 'url' => 'http://e', 'icon' => 'icons/missing.png'],
            ]),
            'other/x.png' => $this->png,
            'icons/fake.png' => '<?php echo "hi";',
            'icons/shell.php' => '<?php echo "hi";',
        ]);

        $response = $this->post(route('items.import.backup'), ['backup' => $upload]);

        $response->assertOk()->assertJsonPath('icons', 0);
        foreach ($response->json('items') as $item) {
            $this->assertNull($item['icon'], $item['title']);
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_svg_icons_are_sanitized(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1">'
            .'<script>alert(1)</script><image href="https://example.com/a.png"/><rect width="1" height="1"/></svg>';
        $upload = $this->zipUpload([
            'HeimdallExport.json' => $this->exportJson([
                ['title' => 'Vector', 'url' => 'http://v', 'icon' => 'icons/v.svg'],
            ]),
            'icons/v.svg' => $svg,
        ]);

        $path = $this->post(route('items.import.backup'), ['backup' => $upload])->json('items.0.icon');

        $this->assertNotNull($path);
        $stored = Storage::disk('public')->get($path);
        $this->assertStringContainsString('<rect', $stored);
        $this->assertStringNotContainsString('<script', $stored);
        $this->assertStringNotContainsString('example.com', $stored);
    }

    public function test_files_that_are_not_backups_are_refused(): void
    {
        $notZip = UploadedFile::fake()->createWithContent('backup.zip', 'just text');
        $this->post(route('items.import.backup'), ['backup' => $notZip])->assertStatus(422);

        $noData = $this->zipUpload(['readme.txt' => 'hello']);
        $this->post(route('items.import.backup'), ['backup' => $noData])
            ->assertStatus(422)
            ->assertJsonPath('message', __('app.backup.error_no_data'));
    }

    public function test_a_backup_with_too_much_data_is_refused(): void
    {
        $upload = $this->zipUpload([
            'HeimdallExport.json' => $this->exportJson([
                ['title' => str_repeat('a', ItemBackup::MAX_JSON_BYTES), 'url' => 'http://a', 'icon' => 'icons/a.png'],
            ]),
            'icons/a.png' => $this->png,
        ]);

        $this->post(route('items.import.backup'), ['backup' => $upload])
            ->assertStatus(422)
            ->assertJsonPath('message', __('app.backup.error_too_large'));

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_backup_with_too_many_entries_is_refused(): void
    {
        $upload = $this->zipUpload([
            'HeimdallExport.json' => $this->exportJson(array_fill(0, ItemBackup::MAX_ITEMS + 1, [])),
        ]);

        $this->post(route('items.import.backup'), ['backup' => $upload])
            ->assertStatus(422)
            ->assertJsonPath('message', __('app.backup.error_too_large'));
    }

    public function test_a_backup_whose_icons_add_up_to_too_much_is_refused(): void
    {
        $count = intdiv(ItemBackup::MAX_TOTAL_ICON_BYTES, ItemBackup::MAX_ICON_BYTES) + 1;
        $upload = $this->largeIconsUpload($count, $count);

        $this->post(route('items.import.backup'), ['backup' => $upload])
            ->assertStatus(422)
            ->assertJsonPath('message', __('app.backup.error_too_large'));

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_an_icon_larger_than_the_zip_says_is_dropped(): void
    {
        // Its size is what counts towards the limits, so it has to be true
        $icon = str_pad($this->png, 5000, "\0");
        $upload = $this->zipUpload([
            'HeimdallExport.json' => $this->exportJson([
                ['title' => 'Plex', 'url' => 'http://plex', 'icon' => 'icons/plex.png'],
            ]),
            'icons/plex.png' => $icon,
        ]);
        $path = $upload->getRealPath();
        file_put_contents($path, str_replace(pack('V', 5000), pack('V', 10), file_get_contents($path)));

        $this->post(route('items.import.backup'), ['backup' => $upload])
            ->assertOk()
            ->assertJsonPath('icons', 0);

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_an_icon_shared_by_many_apps_counts_once_towards_the_limit(): void
    {
        $apps = intdiv(ItemBackup::MAX_TOTAL_ICON_BYTES, ItemBackup::MAX_ICON_BYTES) + 1;
        $upload = $this->largeIconsUpload($apps, 1);

        $this->post(route('items.import.backup'), ['backup' => $upload, 'preview' => 1])
            ->assertOk()
            ->assertExactJson(['items' => $apps, 'icons' => 1]);
    }

    public function test_entries_that_are_not_apps_are_skipped(): void
    {
        $upload = $this->zipUpload([
            'HeimdallExport.json' => $this->exportJson(['a', 1, null, ['title' => 'Plex', 'url' => 'http://plex']]),
        ]);

        $this->post(route('items.import.backup'), ['backup' => $upload])
            ->assertOk()
            ->assertExactJson([
                'items' => [['title' => 'Plex', 'url' => 'http://plex', 'icon' => null]],
                'icons' => 0,
            ]);
    }

    public function test_a_list_without_any_apps_is_refused(): void
    {
        $upload = $this->zipUpload(['HeimdallExport.json' => $this->exportJson(['a', 1])]);

        $this->post(route('items.import.backup'), ['backup' => $upload])
            ->assertStatus(422)
            ->assertJsonPath('message', __('app.backup.error_no_data'));
    }

    public function test_different_icons_with_the_same_file_name_survive_a_round_trip(): void
    {
        $otherPng = $this->png.'other';
        Storage::disk('public')->put('supportedapps/x.png', $this->png);
        Storage::disk('public')->put('icons/x.png', $otherPng);
        Item::factory()->create(['title' => 'Old', 'icon' => 'supportedapps/x.png']);
        Item::factory()->create(['title' => 'New', 'icon' => 'icons/x.png']);

        $icons = $this->exportAndImport();

        $this->assertSame($this->png, Storage::disk('public')->get($icons['Old']));
        $this->assertSame($otherPng, Storage::disk('public')->get($icons['New']));
    }

    public function test_an_icon_with_spaces_in_its_name_survives_a_round_trip(): void
    {
        Storage::disk('public')->put('icons/my icon.png', $this->png);
        Item::factory()->create(['title' => 'Spaces', 'icon' => 'icons/my icon.png']);

        $icons = $this->exportAndImport();

        $this->assertNotNull($icons['Spaces']);
        $this->assertSame($this->png, Storage::disk('public')->get($icons['Spaces']));
    }

    public function test_the_pages_offer_the_modals(): void
    {
        $this->get('/settings')->assertOk()->assertSee('id="export-modal"', false);
        $this->get('/import')->assertOk()
            ->assertSee('id="import-modal"', false)
            ->assertSee('accept=".json,.zip', false);
    }
}
