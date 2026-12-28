<?php

namespace Tests\Feature;

use App\Item;
use App\Setting;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\InteractsWithSettings;
use Tests\TestCase;

class SettingsUpdateTest extends TestCase
{
    use InteractsWithSettings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Storage::fake('public');
    }

    private function save(string $key, mixed $value)
    {
        return $this->followingRedirects()
            ->patch(route('settings.edit', $this->setting($key)->id), ['value' => $value])
            ->assertOk();
    }

    public static function systemKeys(): array
    {
        return ['version' => ['version'], 'support' => ['support'], 'donate' => ['donate']];
    }

    #[DataProvider('systemKeys')]
    public function test_system_settings_cannot_be_changed(string $key): void
    {
        $setting = $this->setting($key);

        $this->get(route('settings.edit', $setting->id))->assertNotFound();
        $this->patch(route('settings.edit', $setting->id), ['value' => 'changed'])->assertNotFound();
        $this->post(route('settings.clear', $setting->id))->assertNotFound();

        $this->assertDatabaseMissing('setting_user', ['setting_id' => $setting->id]);
        $this->assertSame($setting->value, $this->setting($key)->value);
    }

    public function test_an_unknown_setting_is_not_found(): void
    {
        $this->get(route('settings.edit', 999))->assertNotFound();
        $this->patch(route('settings.edit', 999), ['value' => '1'])->assertNotFound();
        $this->post(route('settings.clear', 999))->assertNotFound();
    }

    public static function selectOptions(): array
    {
        return [
            'language' => ['language', 'fr'],
            'treat_tags_as' => ['treat_tags_as', 'categories'],
            'default_tag' => ['default_tag', 'media'],
            'home as default_tag' => ['default_tag', '0-dash'],
            'search_provider' => ['search_provider', 'google'],
            'window_target' => ['window_target', '_blank'],
        ];
    }

    #[DataProvider('selectOptions')]
    public function test_a_select_setting_takes_only_its_own_options(string $key, string $option): void
    {
        Item::factory()->create(['title' => 'Media', 'url' => 'media', 'type' => 1, 'pinned' => 1]);

        $this->save($key, $option);
        $this->assertSame($option, $this->savedValue($key));

        foreach (['something else', [$option]] as $value) {
            $this->save($key, $value)->assertSee('That is not one of the options for this setting.');
            $this->assertSame($option, $this->savedValue($key));
        }
    }

    public function test_the_default_tag_can_be_unset(): void
    {
        $this->save('default_tag', '0-dash');
        $this->save('default_tag', '')->assertSee(__('app.alert.success.setting_updated'));

        $this->assertSame('', (string) $this->savedValue('default_tag'));
    }

    public function test_clearing_a_select_setting_brings_back_its_default(): void
    {
        $this->save('window_target', '_blank');

        $this->post(route('settings.clear', $this->setting('window_target')->id))
            ->assertRedirect(route('settings.index'));

        $this->assertSame('heimdall', Setting::fetch('window_target'));
    }

    public function test_an_svg_background_is_refused_with_a_readable_message(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><path d="M0 0h1v1z"/></svg>';

        $this->save('background_image', UploadedFile::fake()->createWithContent('bg.svg', $svg))
            ->assertSee('Use a JPG, PNG, GIF, BMP or WebP image.')
            ->assertDontSee('app.alert.error');

        $this->assertNull($this->savedValue('background_image'));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_background_the_server_did_not_accept_is_reported_as_too_big(): void
    {
        $this->save('background_image', new UploadedFile('', 'bg.png', null, UPLOAD_ERR_INI_SIZE, true))
            ->assertSee('File is too big.')
            ->assertDontSee('app.alert.error');
    }

    public function test_saving_without_choosing_a_background_keeps_the_current_one(): void
    {
        $this->store('background_image', 'backgrounds/current.png');

        $this->save('background_image', null)
            ->assertSee('Choose a file first.')
            ->assertDontSee('File is too big.');

        $this->assertSame('backgrounds/current.png', $this->savedValue('background_image'));
    }

    public function test_a_background_that_cannot_be_stored_keeps_the_current_one(): void
    {
        $this->store('background_image', 'backgrounds/current.png');
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('putFileAs')->once()->andReturn(false);
        Storage::set('public', $disk);

        $this->save('background_image', UploadedFile::fake()->image('bg.png'))
            ->assertSee('File could not be stored.')
            ->assertDontSee(__('app.alert.success.setting_updated'));

        $this->assertSame('backgrounds/current.png', $this->savedValue('background_image'));
    }

    public function test_a_png_background_is_stored(): void
    {
        $this->save('background_image', UploadedFile::fake()->image('bg.png'))
            ->assertSee(__('app.alert.success.setting_updated'));

        Storage::disk('public')->assertExists($this->savedValue('background_image'));
    }
}
