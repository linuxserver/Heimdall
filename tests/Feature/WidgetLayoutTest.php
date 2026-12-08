<?php

namespace Tests\Feature;

use App\Item;
use App\User;
use App\Widget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * heimdall-gusgato: saving a Glass dashboard layout (PUT /widgets).
 */
class WidgetLayoutTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES_SERVER_KEY = 'HTTP_X_ROLES';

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

    private function put_layout(array $widgets)
    {
        return $this->putJson('/widgets', ['widgets' => $widgets]);
    }

    public function test_saves_the_layout_for_the_current_user(): void
    {
        $this->seed();
        $user = $this->actAs();

        $response = $this->put_layout([
            ['type' => 'clock', 'x' => 0, 'y' => 0, 'w' => 4, 'h' => 3, 'config' => []],
            ['type' => 'apps', 'x' => 4, 'y' => 0, 'w' => 8, 'h' => 5, 'config' => ['tag' => 'all']],
        ]);

        $response->assertOk()->assertJson(['saved' => 2]);
        $this->assertSame(2, Widget::where('user_id', $user->id)->count());
        $apps = Widget::where('user_id', $user->id)->where('type', 'apps')->first();
        $this->assertSame([4, 0, 8, 5], [$apps->x, $apps->y, $apps->w, $apps->h]);
        $this->assertSame(['tag' => 'all'], $apps->config);
    }

    public function test_saving_replaces_the_previous_layout_and_leaves_other_users_alone(): void
    {
        $this->seed();
        $other = User::factory()->create();
        Widget::create(['user_id' => $other->id, 'type' => 'clock', 'x' => 0, 'y' => 0, 'w' => 4, 'h' => 3]);
        $user = $this->actAs();
        Widget::create(['user_id' => $user->id, 'type' => 'clock', 'x' => 0, 'y' => 0, 'w' => 4, 'h' => 3]);
        Widget::create(['user_id' => $user->id, 'type' => 'clock', 'x' => 4, 'y' => 0, 'w' => 4, 'h' => 3]);

        $this->put_layout([
            ['type' => 'apps', 'x' => 0, 'y' => 0, 'w' => 12, 'h' => 4],
        ])->assertOk();

        $this->assertSame(['apps'], Widget::where('user_id', $user->id)->pluck('type')->all());
        $this->assertSame(1, Widget::where('user_id', $other->id)->count());
    }

    public function test_an_empty_layout_is_allowed(): void
    {
        $this->seed();
        $user = $this->actAs();
        Widget::create(['user_id' => $user->id, 'type' => 'clock', 'x' => 0, 'y' => 0, 'w' => 4, 'h' => 3]);

        $this->put_layout([])->assertOk()->assertJson(['saved' => 0]);
        $this->assertSame(0, Widget::where('user_id', $user->id)->count());
    }

    public function test_rejects_unknown_widget_types(): void
    {
        $this->seed();
        $this->actAs();

        $this->put_layout([
            ['type' => 'shell', 'x' => 0, 'y' => 0, 'w' => 4, 'h' => 3],
        ])->assertStatus(422);
    }

    public function test_rejects_widgets_past_the_right_edge(): void
    {
        $this->seed();
        $user = $this->actAs();

        $this->put_layout([
            ['type' => 'clock', 'x' => 10, 'y' => 0, 'w' => 4, 'h' => 3],
        ])->assertStatus(422);
        $this->assertSame(0, Widget::where('user_id', $user->id)->count());
    }

    public function test_sizes_below_the_minimum_are_raised(): void
    {
        $this->seed();
        $user = $this->actAs();

        $this->put_layout([
            ['type' => 'clock', 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1],
        ])->assertOk();

        $clock = Widget::where('user_id', $user->id)->first();
        $this->assertSame([2, 2], [$clock->w, $clock->h]);
    }

    public function test_a_tag_the_user_cannot_see_falls_back_to_all(): void
    {
        $this->seed();
        $other = User::factory()->create();
        $theirs = Item::factory()->create(['type' => 1, 'title' => 'Theirs', 'url' => 'theirs', 'user_id' => $other->id]);
        $user = $this->actAs();
        $mine = Item::factory()->create(['type' => 1, 'title' => 'Mine', 'url' => 'mine', 'user_id' => $user->id]);

        $this->put_layout([
            ['type' => 'apps', 'x' => 0, 'y' => 0, 'w' => 6, 'h' => 4, 'config' => ['tag' => (string) $theirs->id]],
            ['type' => 'apps', 'x' => 6, 'y' => 0, 'w' => 6, 'h' => 4, 'config' => ['tag' => (string) $mine->id]],
            ['type' => 'apps', 'x' => 0, 'y' => 4, 'w' => 6, 'h' => 4, 'config' => ['tag' => 'nonsense']],
        ])->assertOk();

        $tags = Widget::where('user_id', $user->id)->orderBy('y')->orderBy('x')->get()
            ->map(fn ($w) => $w->config['tag'])->all();
        $this->assertSame(['all', (string) $mine->id, 'all'], $tags);
    }

    public function test_a_user_with_a_password_who_is_not_logged_in_cannot_save(): void
    {
        $this->seed();
        // The visitor lands on user 1, who has a password and no session login.
        $user = User::find(1);
        $user->update(['password' => bcrypt('secret')]);
        // The session user was cached while booting, before the password was set
        $this->withSession(['current_user' => $user->fresh()]);

        $this->put_layout([
            ['type' => 'clock', 'x' => 0, 'y' => 0, 'w' => 4, 'h' => 3],
        ])->assertStatus(401);
        $this->assertSame(0, Widget::count());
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

        $body = ['widgets' => [['type' => 'clock', 'x' => 0, 'y' => 0, 'w' => 4, 'h' => 3]]];

        $this->putJson('/widgets', $body, ['X-Roles' => 'family'])->assertStatus(403);

        $_SERVER[self::ROLES_SERVER_KEY] = 'admin';
        $this->putJson('/widgets', $body, ['X-Roles' => 'admin'])->assertOk();
    }
}
