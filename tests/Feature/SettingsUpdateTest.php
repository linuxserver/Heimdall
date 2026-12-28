<?php

namespace Tests\Feature;

use App\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SettingsUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function setting(string $key): Setting
    {
        return Setting::where('key', $key)->firstOrFail();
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
}
