<?php

namespace Tests\Feature;

use App\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_displays_the_settings_page(): void
    {
        $this->seed();

        $response = $this->get('/settings');

        $response->assertStatus(200);
        $response->assertSeeInOrder([
            'Version',
            'Language',
            'Support',
            'Donate',
            'Background Image',
            'Trianglify',
            'Trianglify Random Seed',
            'Homepage Search',
            'Default Search Provider',
            'Link opens in',
            'Custom CSS',
            'Custom JavaScript',
        ]);
    }

    /**
     * Saves an image under a name of its own choosing. The type is detected from
     * the file, which UploadedFile::fake() would take from the name instead.
     */
    private function saveBackground(string $name, string $contents): TestResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'background');
        file_put_contents($path, $contents);
        $id = Setting::where('key', 'background_image')->value('id');

        try {
            return $this->patch("/settings/edit/$id", ['value' => new UploadedFile($path, $name, null, null, true)]);
        } finally {
            unlink($path);
        }
    }

    public function test_a_background_image_is_stored_unchanged_whatever_its_name(): void
    {
        $this->seed();
        Storage::fake('public');
        $png = file_get_contents(public_path('img/heimdall-icon-small.png'));

        foreach (['photo.png', 'photo.svg'] as $name) {
            $this->saveBackground($name, $png)->assertSessionHas('success');

            $this->assertSame($png, Storage::disk('public')->get(Setting::fetch('background_image')), $name);
        }
    }

    public function test_an_svg_background_image_is_refused(): void
    {
        $this->seed();
        Storage::fake('public');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><rect width="1" height="1"/></svg>';

        foreach (['photo.svg', 'photo.png'] as $name) {
            $this->saveBackground($name, $svg)->assertSessionHas('errors');
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
