<?php

namespace Tests\Feature;

use App\Item;
use App\Search;
use App\Setting;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchProviderPinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Setting::where('key', 'homepage_search')->update(['value' => '1']);
        Setting::where('key', 'search_provider')->update(['value' => 'ddg']);
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_X_ROLES']);

        parent::tearDown();
    }

    private function setUserSetting(string $key, string $value): void
    {
        $setting = Setting::where('key', $key)->first();
        $user = User::find(1);
        $user->settings()->detach($setting->id);
        $user->settings()->save($setting, ['uservalue' => $value]);
    }

    private function addTag(string $title): Item
    {
        return Item::factory()->create([
            'title' => $title,
            'url' => strtolower($title),
            'type' => 1,
            'pinned' => 1,
        ]);
    }

    private function pinnedOn(string $uri): ?string
    {
        preg_match('/class="[a-z ]*pinned"\s+data-value="([a-z0-9]+)"/', $this->get($uri)->getContent(), $match);

        return $match[1] ?? null;
    }

    public function test_the_dashboard_renders_the_styled_dropdown_with_pins(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('class="provider-picker"', false);
        $response->assertSee('<select name="provider" class="provider-native"', false);
        $response->assertSee('class="provider-pin"', false);
        $response->assertSee('<span class="provider-current">DuckDuckGo</span>', false);
        $this->assertSame('ddg', $this->pinnedOn('/'));
    }

    public function test_pinning_for_every_folder_changes_the_default_provider(): void
    {
        $this->addTag('Media');

        $response = $this->postJson(route('search.pin'), ['provider' => 'google', 'tag' => 0]);

        $response->assertOk()->assertJson(['pinned' => 'google', 'scope' => 'global']);
        $this->assertSame('google', Setting::fetch('search_provider'));
        $this->assertSame('google', $this->pinnedOn('/'));
        $this->assertSame('google', $this->pinnedOn('tag/media'));
    }

    public function test_pinning_per_folder_only_changes_that_folder(): void
    {
        $this->setUserSetting('search_pin_scope', 'folder');
        $media = $this->addTag('Media');

        $response = $this->postJson(route('search.pin'), ['provider' => 'bing', 'tag' => $media->id]);

        $response->assertOk()->assertJson(['pinned' => 'bing', 'scope' => 'folder', 'tag' => $media->id]);
        $this->assertSame('bing', $this->pinnedOn('tag/media'));
        $this->assertSame('ddg', $this->pinnedOn('/'));
        $this->assertSame('ddg', Setting::fetch('search_provider'));
    }

    public function test_pinning_a_folders_pinned_provider_again_falls_back_to_the_default(): void
    {
        $this->setUserSetting('search_pin_scope', 'folder');
        $media = $this->addTag('Media');

        $this->postJson(route('search.pin'), ['provider' => 'bing', 'tag' => $media->id]);
        $response = $this->postJson(route('search.pin'), ['provider' => 'bing', 'tag' => $media->id]);

        $response->assertOk()->assertJson(['pinned' => 'ddg']);
        $this->assertSame('ddg', Search::pinnedProvider($media->id));
    }

    public function test_an_unknown_provider_cannot_be_pinned(): void
    {
        $this->postJson(route('search.pin'), ['provider' => 'nope'])->assertStatus(422);

        $this->assertSame('ddg', Setting::fetch('search_provider'));
    }

    public function test_visitors_without_the_admin_role_cannot_pin(): void
    {
        config([
            'app.auth_roles_enable' => true,
            'app.auth_roles_header' => 'X-Roles',
            'app.auth_roles_http_header' => 'HTTP_X_ROLES',
            'app.auth_roles_admin' => 'admin',
        ]);
        $_SERVER['HTTP_X_ROLES'] = 'staff';

        $this->postJson(route('search.pin'), ['provider' => 'google'], ['X-Roles' => 'staff'])
            ->assertStatus(403);

        $this->assertSame('ddg', Setting::fetch('search_provider'));
        $this->get('/', ['X-Roles' => 'staff'])->assertDontSee('class="provider-pin"', false);
    }
}
