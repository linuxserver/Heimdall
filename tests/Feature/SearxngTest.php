<?php

namespace Tests\Feature;

use App\Search;
use App\Setting;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearxngTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Setting::where('key', 'homepage_search')->update(['value' => '1']);
        Setting::where('key', 'search_provider')->update(['value' => 'ddg']);
    }

    private function settingId(string $key): int
    {
        return Setting::where('key', $key)->value('id');
    }

    private function setUserSetting(string $key, string $value): void
    {
        $setting = Setting::where('key', $key)->first();
        $user = User::find(1);
        $user->settings()->detach($setting->id);
        $user->settings()->save($setting, ['uservalue' => $value]);
    }

    public function test_urls_are_tidied_and_only_http_is_accepted(): void
    {
        $this->assertSame(
            'https://searx.example.org',
            Search::normalizeSearxngUrl(' https://searx.example.org/search/ ')
        );
        $this->assertSame('http://10.0.0.5:8080/searx', Search::normalizeSearxngUrl('http://10.0.0.5:8080/searx/'));
        $this->assertNull(Search::normalizeSearxngUrl('searx.example.org'));
        $this->assertNull(Search::normalizeSearxngUrl('javascript:alert(1)'));
        $this->assertNull(Search::normalizeSearxngUrl('ftp://searx.example.org'));
        $this->assertNull(Search::normalizeSearxngUrl(''));
    }

    public function test_choosing_searxng_without_a_url_is_refused(): void
    {
        $id = $this->settingId('search_provider');

        $response = $this->patch(route('settings.edit', $id), ['value' => 'searxng', 'searxng_url' => '']);

        $response->assertRedirect(route('settings.edit', $id));
        $response->assertSessionHas('errors');
        $this->assertSame('ddg', Setting::fetch('search_provider'));
    }

    public function test_choosing_searxng_saves_its_url(): void
    {
        $response = $this->patch(route('settings.edit', $this->settingId('search_provider')), [
            'value' => 'searxng',
            'searxng_url' => 'https://searx.example.org/',
        ]);

        $response->assertRedirect(route('settings.index'));
        $this->assertSame('searxng', Setting::fetch('search_provider'));
        $this->assertSame('https://searx.example.org', Setting::fetch('searxng_url'));
    }

    public function test_the_edit_page_asks_for_the_url(): void
    {
        $this->get(route('settings.edit', $this->settingId('search_provider')))
            ->assertOk()
            ->assertSee('name="searxng_url"', false)
            ->assertSee('<option value="searxng"', false);
    }

    public function test_searches_go_to_the_instance(): void
    {
        $this->setUserSetting('searxng_url', 'https://searx.example.org');

        $this->get(route('search', ['provider' => 'searxng', 'q' => 'hello world']))
            ->assertRedirect('https://searx.example.org/search?q=hello+world');
        $this->get(route('search', ['provider' => 'searxng', 'q' => '']))
            ->assertRedirect('https://searx.example.org');
    }

    public function test_searxng_is_left_out_until_it_has_a_url(): void
    {
        $this->get('/')->assertDontSee('data-value="searxng"', false);
        $this->get(route('search', ['provider' => 'searxng', 'q' => 'x']))->assertNotFound();

        $this->setUserSetting('searxng_url', 'https://searx.example.org');

        $this->get('/')->assertSee('data-value="searxng"', false);
    }

    public function test_the_url_cannot_be_emptied_while_searxng_is_in_use(): void
    {
        $this->setUserSetting('searxng_url', 'https://searx.example.org');
        $this->setUserSetting('search_provider', 'searxng');
        $id = $this->settingId('searxng_url');

        $this->patch(route('settings.edit', $id), ['value' => ''])
            ->assertRedirect(route('settings.edit', $id))
            ->assertSessionHas('errors');
        $this->assertSame('https://searx.example.org', Setting::fetch('searxng_url'));

        $this->patch(route('settings.edit', $id), ['value' => 'not a url'])
            ->assertSessionHas('errors');
        $this->patch(route('settings.edit', $id), ['value' => 'https://other.example.org/search'])
            ->assertRedirect(route('settings.index'));
        $this->assertSame('https://other.example.org', Setting::fetch('searxng_url'));
    }
}
