<?php

namespace Tests\Feature;

use App\Setting;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * The custom_js and custom_css settings: where they are output, and who may
 * change them. That is the admin only: user 1, or the admin role in roles mode.
 */
class CustomCodeTest extends TestCase
{
    use InteractsWithRoles;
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

    private function savedValue(User $user, string $key): ?string
    {
        return $user->settings()->where('key', $key)->first()?->pivot->uservalue;
    }

    /**
     * Save custom code for $user, as it was before only the admin could.
     */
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

    public static function keys(): array
    {
        return ['custom_js' => ['custom_js'], 'custom_css' => ['custom_css']];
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

    #[DataProvider('keys')]
    public function test_user_1_can_change_and_clear_custom_code(string $key): void
    {
        $user = $this->visitAs(User::find(1));
        $setting = $this->setting($key);
        $edit = route('settings.edit', $setting->id);

        $this->get('/settings')->assertOk()->assertSee('href="'.$edit.'"', false);
        $this->get($edit)->assertOk()->assertSee('<textarea name="value"', false);

        $this->patch($edit, ['value' => 'mine'])->assertRedirect(route('settings.index'));
        $this->assertSame('mine', $this->savedValue($user, $key));

        $this->post(route('settings.clear', $setting->id))->assertRedirect(route('settings.index'));
        $this->assertSame('', $this->savedValue($user, $key));
    }

    #[DataProvider('keys')]
    public function test_other_users_keep_custom_code_but_cannot_change_it(string $key): void
    {
        $user = $this->visitAs(User::factory()->create(['password' => null]));
        $this->saveCustomCode($user);
        $setting = $this->setting($key);
        $edit = route('settings.edit', $setting->id);

        $this->get('/settings')->assertOk()
            ->assertSee(self::SAVED[$key])
            ->assertDontSee('href="'.$edit.'"', false)
            // Everything else is still theirs to change
            ->assertSee('href="'.route('settings.edit', $this->setting('trianglify_seed')->id).'"', false);

        $this->get($edit)->assertForbidden();
        $this->patch($edit, ['value' => 'changed'])->assertForbidden();
        $this->post(route('settings.clear', $setting->id))->assertForbidden();

        $this->assertSame(self::SAVED[$key], $this->savedValue($user, $key));
    }

    #[DataProvider('keys')]
    public function test_in_roles_mode_the_admin_role_decides(string $key): void
    {
        $this->enableRolesMode();
        $edit = route('settings.edit', $this->setting($key)->id);

        // Whoever's settings are shown, user 1 or not
        foreach ([User::find(1), User::factory()->create(['password' => null])] as $user) {
            $this->visitAs($user);

            $this->patch($edit, ['value' => 'changed'], $this->rolesHeaders('media'))->assertForbidden();
            $this->assertNull($this->savedValue($user, $key));

            $this->patch($edit, ['value' => 'mine'], $this->rolesHeaders('admin'))->assertRedirect();
            $this->assertSame('mine', $this->savedValue($user, $key));
        }
    }
}
