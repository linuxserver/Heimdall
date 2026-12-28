<?php

namespace Tests\Feature;

use App\Setting;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Where the custom_js and custom_css settings are output.
 */
class CustomCodeTest extends TestCase
{
    use RefreshDatabase;

    private const SAVED = [
        'custom_js' => 'window.fromCustomJs = 1;',
        'custom_css' => '.from-custom-css { color: red; }',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function setting(string $key): Setting
    {
        return Setting::where('key', $key)->firstOrFail();
    }

    private function saveCustomCode(User $user): void
    {
        foreach (self::SAVED as $key => $value) {
            $user->settings()->attach($this->setting($key)->id, ['uservalue' => $value]);
        }
    }

    private function visitAs(User $user): User
    {
        $this->withSession(['current_user' => $user]);

        return $user;
    }

    public function test_the_auth_pages_leave_custom_code_out(): void
    {
        $user = User::find(1);
        $user->forceFill(['password' => Hash::make('secret')])->save();
        $this->saveCustomCode($user);

        foreach (['login', 'password.request'] as $name) {
            if (! Route::has($name)) {
                continue;
            }

            $response = $this->get(route($name))->assertOk();

            foreach (self::SAVED as $key => $value) {
                $response->assertDontSee($value, false)->assertDontSee('id="'.$key.'"', false);
            }
        }
    }

    public function test_the_login_page_keeps_its_look(): void
    {
        $user = User::find(1);
        $user->forceFill(['password' => Hash::make('secret')])->save();
        $image = $this->setting('background_image')->id;
        $user->settings()->attach($image, ['uservalue' => 'backgrounds/mine.png']);

        $this->get('/login')->assertOk()
            ->assertSee('style="background-image: url(storage/backgrounds/mine.png)"', false)
            ->assertSee('id="config-buttons"', false);

        $user->settings()->attach($this->setting('trianglify')->id, ['uservalue' => '1']);

        $this->get('/login')->assertOk()
            ->assertSee('js/trianglify.js', false)
            ->assertSee(', seed: "heimdall"', false);
    }

    public function test_the_dashboard_runs_the_custom_code_its_user_has_saved(): void
    {
        $user = $this->visitAs(User::factory()->create(['password' => null]));
        $this->saveCustomCode($user);

        $response = $this->get('/')->assertOk();

        foreach (self::SAVED as $value) {
            $response->assertSee($value, false);
        }
    }
}
