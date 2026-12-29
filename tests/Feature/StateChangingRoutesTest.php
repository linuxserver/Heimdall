<?php

namespace Tests\Feature;

use App\Item;
use App\Jobs\ProcessApps;
use App\Setting;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\ChecksCsrfTokens;
use Tests\Feature\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Routes that change items, tags or settings, or end a login, take POST with
 * a CSRF token, so another site cannot trigger them with a link or an image
 * tag in a logged-in visitor's browser. The pages that call them submit forms
 * or post from JavaScript.
 *
 * Two links do change something: userselect/{user} picks a user for a visitor
 * without a login, and a valid autologin link logs its user in.
 */
class StateChangingRoutesTest extends TestCase
{
    use ChecksCsrfTokens;
    use InteractsWithRoles;
    use RefreshDatabase;

    private Item $item;

    private Item $tag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Bus::fake();

        $this->tag = $this->addTag('Infrastructure');
        $this->item = $this->addItemForRole('Unifi Controller', null);
    }

    /**
     * Every state-changing route that used to take GET, as [uri].
     */
    public static function stateChangingRoutes(): array
    {
        return [
            'items pin' => ['items/pin/{item}'],
            'items unpin' => ['items/unpin/{item}'],
            'items pintoggle' => ['items/pintoggle/{item}'],
            'items pintoggle ajax' => ['items/pintoggle/{item}/true/0'],
            'items restore' => ['items/restore/{item}'],
            'tag add' => ['tag/add/{tag}/{item}'],
            'tag restore' => ['tag/restore/{tag}'],
            'settings clear' => ['settings/clear/{setting}'],
            'check_app_list' => ['check_app_list'],
        ];
    }

    private function uri(string $uri): string
    {
        return strtr($uri, [
            '{item}' => $this->item->id,
            '{tag}' => $this->tag->id,
            '{setting}' => $this->backgroundImage()->id,
        ]);
    }

    private function backgroundImage(): Setting
    {
        return Setting::where('key', 'background_image')->firstOrFail();
    }

    #[DataProvider('stateChangingRoutes')]
    public function test_a_get_is_refused_and_changes_nothing(string $uri): void
    {
        $this->item->delete();

        $this->get($this->uri($uri))->assertStatus(405);

        $this->assertSoftDeleted($this->item);
        Bus::assertNotDispatched(ProcessApps::class);
    }

    #[DataProvider('stateChangingRoutes')]
    public function test_a_post_without_a_token_is_refused(string $uri): void
    {
        $this->checkCsrfTokens();

        $this->post($this->uri($uri))->assertStatus(419);
    }

    public function test_pin_unpin_and_pintoggle_change_the_pinned_flag(): void
    {
        $this->post($this->uri('items/unpin/{item}'))->assertRedirect(route('dash'));
        $this->assertFalse((bool) $this->item->fresh()->pinned);

        $this->post($this->uri('items/pin/{item}'))->assertRedirect(route('dash'));
        $this->assertTrue((bool) $this->item->fresh()->pinned);

        $this->post($this->uri('items/pintoggle/{item}/true/0'))->assertStatus(200);
        $this->assertFalse((bool) $this->item->fresh()->pinned);
    }

    public function test_restore_brings_back_a_deleted_item_and_tag(): void
    {
        $this->item->delete();
        $this->tag->delete();

        $this->post($this->uri('items/restore/{item}'))->assertRedirect(route('items.index'));
        $this->post($this->uri('tag/restore/{tag}'))->assertRedirect(route('tags.index'));

        $this->assertNotSoftDeleted($this->item);
        $this->assertNotSoftDeleted($this->tag);
    }

    public function test_tag_add_files_the_item_under_the_tag(): void
    {
        $this->post($this->uri('tag/add/{tag}/{item}'))->assertStatus(200)->assertSee('1');

        $this->assertTrue($this->tag->children()->whereKey($this->item->id)->exists());
    }

    public function test_tag_add_files_an_item_once(): void
    {
        $this->post($this->uri('tag/add/{tag}/{item}'))->assertStatus(200)->assertSee('1');
        $this->post($this->uri('tag/add/{tag}/{item}'))->assertStatus(200)->assertSee('1');

        $this->assertSame(1, $this->tag->children()->whereKey($this->item->id)->count());
    }

    public function test_tag_add_only_files_under_a_tag(): void
    {
        $other = $this->addItemForRole('Plex', null);

        $this->post('tag/add/'.$other->id.'/'.$this->item->id)->assertStatus(200)->assertSee('0');

        $this->assertDatabaseMissing('item_tag', ['tag_id' => $other->id]);
    }

    public function test_pintoggle_answers_for_a_tag_that_is_gone(): void
    {
        $this->post($this->uri('items/pintoggle/{item}/true/999999'))
            ->assertStatus(200)
            ->assertDontSee('data-name=', false);

        $this->assertFalse((bool) $this->item->fresh()->pinned);
    }

    public function test_pintoggle_draws_the_dash_while_the_home_tag_is_in_the_trash(): void
    {
        $this->addItemForRole('Plex', null);
        Item::find(0)->delete();

        $toggled = $this->post($this->uri('items/pintoggle/{item}/true/0'));
        foreach ([$toggled, $this->get('/')] as $response) {
            $response->assertStatus(200)
                ->assertSee('data-name="Infrastructure"', false)
                ->assertDontSee('data-name="Plex"', false);
        }

        $this->assertFalse((bool) $this->item->fresh()->pinned);
    }

    public function test_settings_clear_empties_the_users_value(): void
    {
        $setting = $this->backgroundImage();
        User::find(1)->settings()->attach($setting->id, ['uservalue' => 'backgrounds/old.png']);

        $this->post($this->uri('settings/clear/{setting}'))->assertRedirect(route('settings.index'));

        $this->assertSame('', User::find(1)->settings()->find($setting->id)->pivot->uservalue);
    }

    public function test_check_app_list_queues_the_apps_list_update(): void
    {
        $this->post('check_app_list')->assertRedirect(route('items.index'));

        Bus::assertDispatched(ProcessApps::class);
    }

    /**
     * The pages post to these routes
     */

    public function test_the_trash_pages_restore_with_a_post_form(): void
    {
        $this->item->delete();
        $this->tag->delete();

        $this->get('items?trash=1')->assertStatus(200)
            ->assertSee('<form method="POST" action="'.route('items.restore', $this->item->id).'"', false);
        $this->get('tags?trash=1')->assertStatus(200)
            ->assertSee('<form method="POST" action="'.route('tags.restore', $this->tag->id).'"', false);
    }

    public function test_the_item_list_downloads_the_apps_list_with_a_post_form(): void
    {
        $this->get('items')->assertStatus(200)
            ->assertSee('<form method="POST" action="'.route('applist').'" id="download-apps"', false)
            ->assertSee('form="download-apps"', false);
    }

    public function test_the_background_image_setting_clears_with_a_post_form(): void
    {
        $setting = $this->backgroundImage();
        User::find(1)->settings()->attach($setting->id, ['uservalue' => 'backgrounds/old.png']);

        $this->get(route('settings.edit', $setting->id))->assertStatus(200)
            ->assertSee('<form method="POST" action="'.route('settings.clear', $setting->id).'" id="setting-clear"', false)
            ->assertSee('form="setting-clear"', false);
    }

    public function test_the_pin_list_posts_from_javascript_rather_than_linking(): void
    {
        $response = $this->get('/')->assertStatus(200);

        $response->assertSee('data-url="'.route('items.pintoggle', [$this->item->id, 'true', 0]).'"', false);
        $response->assertDontSee('href="'.route('items.pintoggle', [$this->item->id]).'"', false);
    }

    /**
     * Logins
     */

    public static function linksThatKeepTheLogin(): array
    {
        return [
            'user list' => ['userselect', 200],
            'pick another user' => ['userselect/{other}', 302],
            'unknown autologin link' => ['autologin/unknown', 302],
        ];
    }

    #[DataProvider('linksThatKeepTheLogin')]
    public function test_a_get_does_not_end_a_login(string $uri, int $status): void
    {
        $user = User::find(1);
        $user->forceFill(['password' => bcrypt('secret'), 'remember_token' => 'token'])->save();
        $this->actingAs($user);

        $this->get(str_replace('{other}', User::factory()->create()->id, $uri))->assertStatus($status);

        $this->assertAuthenticatedAs($user);
        $this->assertSame('token', $user->fresh()->remember_token);
        $this->assertSame(1, User::currentUser()->id);
    }

    public function test_switching_user_without_a_token_is_refused(): void
    {
        $user = User::find(1);
        $this->actingAs($user)->checkCsrfTokens();

        $this->post('userselect/'.User::factory()->create()->id)->assertStatus(419);

        $this->assertAuthenticatedAs($user);
    }
}
