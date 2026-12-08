<?php

namespace Tests\Feature;

use App\Appearance;
use App\Setting;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * heimdall-gusgato: the Appearance panel (POST /appearance) and how the Glass
 * dashboard draws a user's look.
 */
class AppearanceTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES_SERVER_KEY = 'HTTP_X_ROLES';

    protected function setUp(): void
    {
        parent::setUp();
        config(['gusgato.dash' => 'glass']);
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        unset($_SERVER[self::ROLES_SERVER_KEY]);

        parent::tearDown();
    }

    private function actAs(array $attributes = []): User
    {
        $user = User::factory()->create(array_merge(['password' => null], $attributes));
        $this->withSession(['current_user' => $user]);

        return $user;
    }

    private function fields(array $extra = []): array
    {
        return $extra + ['dim' => 40, 'blur' => 12, 'focus_x' => 30, 'focus_y' => 70, 'accent' => '#86efac'];
    }

    private function backgroundFor(User $user): ?string
    {
        $setting = Setting::where('key', 'background_image')->first();

        return $user->settings()->where('settings.id', $setting->id)->first()?->pivot->uservalue;
    }

    public function test_saves_the_look_for_the_current_user(): void
    {
        $this->seed();
        $user = $this->actAs();

        $this->postJson('/appearance', $this->fields())
            ->assertOk()
            ->assertJson(['accent' => '#86EFAC', 'accent_ink' => '#0B0F14']);

        $saved = Appearance::where('user_id', $user->id)->first();
        $this->assertSame([40, 12, 30, 70, '#86EFAC'], [$saved->dim, $saved->blur, $saved->focus_x, $saved->focus_y, $saved->accent]);
    }

    public function test_desktop_picture_goes_into_the_upstream_background_setting(): void
    {
        $this->seed();
        $user = $this->actAs();

        $response = $this->post('/appearance', $this->fields([
            'desktop' => UploadedFile::fake()->image('bg.jpg', 1920, 1080),
            'phone' => UploadedFile::fake()->image('phone.jpg', 1170, 2532),
        ]), ['Accept' => 'application/json']);

        $response->assertOk();
        $desktop = $this->backgroundFor($user);
        $this->assertStringStartsWith('backgrounds/', $desktop);
        Storage::disk('public')->assertExists($desktop);
        $phone = Appearance::where('user_id', $user->id)->first()->phone_image;
        Storage::disk('public')->assertExists($phone);
    }

    public function test_removing_pictures_keeps_the_files(): void
    {
        $this->seed();
        $user = $this->actAs();
        $this->post('/appearance', $this->fields([
            'desktop' => UploadedFile::fake()->image('bg.jpg', 800, 600),
            'phone' => UploadedFile::fake()->image('phone.jpg', 600, 800),
        ]), ['Accept' => 'application/json'])->assertOk();
        $desktop = $this->backgroundFor($user);
        $phone = Appearance::where('user_id', $user->id)->first()->phone_image;

        $this->postJson('/appearance', $this->fields(['remove_desktop' => '1', 'remove_phone' => '1']))
            ->assertOk()
            ->assertJson(['desktop' => null, 'phone' => null]);

        $this->assertNull($this->backgroundFor($user));
        $this->assertNull(Appearance::where('user_id', $user->id)->first()->phone_image);
        Storage::disk('public')->assertExists($desktop);
        Storage::disk('public')->assertExists($phone);
    }

    public function test_rejects_files_that_are_not_images(): void
    {
        $this->seed();
        $this->actAs();

        $this->post('/appearance', $this->fields([
            'desktop' => UploadedFile::fake()->create('evil.svg', 10, 'image/svg+xml'),
        ]), ['Accept' => 'application/json'])->assertStatus(422);

        $this->post('/appearance', $this->fields([
            'phone' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ]), ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_rejects_pictures_over_10_mb(): void
    {
        $this->seed();
        $this->actAs();

        $this->post('/appearance', $this->fields([
            'desktop' => UploadedFile::fake()->image('big.jpg', 1000, 1000)->size(10241),
        ]), ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_rejects_out_of_range_values(): void
    {
        $this->seed();
        $this->actAs();

        $this->postJson('/appearance', $this->fields(['dim' => 95]))->assertStatus(422);
        $this->postJson('/appearance', $this->fields(['blur' => -1]))->assertStatus(422);
        $this->postJson('/appearance', $this->fields(['focus_x' => 101]))->assertStatus(422);
        $this->postJson('/appearance', $this->fields(['accent' => 'red; background:url(x)']))->assertStatus(422);
    }

    public function test_one_users_look_does_not_touch_anothers(): void
    {
        $this->seed();
        $other = User::factory()->create();
        Appearance::create(['user_id' => $other->id, 'dim' => 10, 'blur' => 5, 'accent' => '#C4B5FD']);
        $this->actAs();

        $this->postJson('/appearance', $this->fields())->assertOk();

        $theirs = Appearance::where('user_id', $other->id)->first();
        $this->assertSame([10, 5, '#C4B5FD'], [$theirs->dim, $theirs->blur, $theirs->accent]);
    }

    public function test_a_user_with_a_password_who_is_not_logged_in_cannot_save(): void
    {
        $this->seed();
        $user = User::find(1);
        $user->update(['password' => bcrypt('secret')]);
        $this->withSession(['current_user' => $user->fresh()]);

        $this->postJson('/appearance', $this->fields())->assertStatus(401);
        $this->assertSame(0, Appearance::count());
    }

    public function test_roles_mode_needs_the_admin_role(): void
    {
        $this->seed();
        config([
            'app.auth_roles_enable' => true,
            'app.auth_roles_header' => 'X-Roles',
            'app.auth_roles_http_header' => self::ROLES_SERVER_KEY,
            'app.auth_roles_admin' => 'admin',
            'app.auth_roles_delimiter' => ',',
        ]);
        $_SERVER[self::ROLES_SERVER_KEY] = 'family';

        $this->postJson('/appearance', $this->fields(), ['X-Roles' => 'family'])->assertStatus(403);
    }

    public function test_dash_draws_the_saved_look(): void
    {
        $this->seed();
        $user = $this->actAs();
        Appearance::create([
            'user_id' => $user->id, 'dim' => 40, 'blur' => 12, 'focus_x' => 30, 'focus_y' => 70,
            'accent' => '#1E3A8A', 'phone_image' => 'backgrounds/phone.jpg',
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('--accent: #1E3A8A', false);
        $response->assertSee('--accent-ink: #FFFFFF', false);
        $response->assertSee('--dim: 0.4', false);
        $response->assertSee('--blur: 12px', false);
        $response->assertSee('--focus: 30% 70%', false);
        $response->assertSee('has-phone-bg', false);
        $response->assertSee('id="glass-appearance"', false);
    }

    public function test_dash_uses_the_defaults_without_a_saved_look(): void
    {
        $this->seed();

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('--accent: #7DD3FC', false);
        $response->assertSee('--dim: 0.25', false);
        $response->assertDontSee('has-phone-bg', false);
    }
}
