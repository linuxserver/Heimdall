<?php

namespace Tests\Feature;

use App\Item;
use App\Providers\AppServiceProvider;
use App\Search;
use App\SearchInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Yaml\Yaml;
use Tests\Feature\Concerns\InstallsAppClasses;
use Tests\Feature\Concerns\InteractsWithSettings;
use Tests\TestCase;

class SettingsOutputTestSearchApp implements SearchInterface
{
    public string $type = 'external';

    public function getResults($query, $providerdetails)
    {
        return null;
    }
}

/**
 * Settings and the names they refer to are text: every page shows them as they
 * were typed.
 */
class SettingsOutputTest extends TestCase
{
    use InstallsAppClasses;
    use InteractsWithSettings;
    use RefreshDatabase;

    private const TEXT = '"><b class=\'x\'>A & B</b>';

    private const ESCAPED = '&quot;&gt;&lt;b class=&#039;x&#039;&gt;A &amp; B&lt;/b&gt;';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function assertShownAsText(string $path, string $escaped = self::ESCAPED): void
    {
        $this->get($path)->assertOk()->assertSee($escaped, false)->assertDontSee(self::TEXT, false);
    }

    /**
     * The search form with other providers in searchproviders.yaml, a file
     * installs can edit.
     */
    private function searchFormWith(array $providers): string
    {
        $original = storage_path();
        $storage = sys_get_temp_dir().'/'.uniqid('heimdall-storage-');
        File::ensureDirectoryExists($storage.'/app');
        File::put($storage.'/app/searchproviders.yaml', Yaml::dump($providers));
        $this->app->useStoragePath($storage);

        try {
            return Search::form();
        } finally {
            $this->app->useStoragePath($original);
            File::deleteDirectory($storage);
        }
    }

    public function test_text_settings_are_shown_as_typed(): void
    {
        foreach (['trianglify_seed', 'custom_css', 'custom_js'] as $key) {
            $setting = $this->store($key, self::TEXT);

            // The whole page would also hold the custom code itself
            $this->assertSame(self::ESCAPED, $setting->list_value);
            $this->assertStringContainsString(self::ESCAPED, $setting->edit_value);
            $this->assertStringNotContainsString(self::TEXT, $setting->edit_value);
            $this->get('/settings')->assertOk()->assertSee(self::ESCAPED, false)
                ->assertDontSee(e(self::ESCAPED), false);

            $this->store($key, '');
        }
    }

    public function test_a_text_setting_is_not_taken_for_a_translation(): void
    {
        // "app" is the name of a translation file
        $this->store('trianglify_seed', 'app');

        $this->get('/settings')->assertOk();
    }

    public function test_the_background_image_is_linked_to_as_text(): void
    {
        $setting = $this->store('background_image', self::TEXT);

        foreach ([$setting->list_value, $setting->edit_value] as $html) {
            $this->assertStringContainsString('href="'.e(asset('storage/'.self::TEXT)).'"', $html);
            $this->assertStringNotContainsString(self::TEXT, $html);
        }
    }

    public function test_the_background_address_is_percent_encoded_in_the_style(): void
    {
        $this->store('background_image', 'backgrounds/A & (B) \'c\'; "d".png');

        $this->get('/')->assertOk()->assertSee(
            '<div id="app" style="background-image: url(storage/backgrounds/'
                .'A%20%26%20%28B%29%20%27c%27%3B%20%22d%22.png)">',
            false
        );
    }

    public function test_tag_titles_are_shown_as_typed(): void
    {
        Item::factory()->create(['title' => self::TEXT, 'url' => 'media', 'type' => 1, 'pinned' => 1]);
        $setting = $this->store('default_tag', 'media');

        $this->assertShownAsText('/settings');
        $this->assertShownAsText(
            route('settings.edit', $setting->id),
            '<option value="media" selected>'.self::ESCAPED.'</option>'
        );
    }

    public function test_a_tag_title_is_not_taken_for_a_translation(): void
    {
        Item::factory()->create(['title' => 'app', 'url' => 'app', 'type' => 1, 'pinned' => 1]);
        $setting = $this->store('default_tag', 'app');

        $this->get('/settings')->assertOk();
        $this->get(route('settings.edit', $setting->id))->assertOk()
            ->assertSee('<option value="app" selected>app</option>', false);
    }

    public function test_search_app_titles_are_shown_as_typed(): void
    {
        $app = Item::factory()->create([
            'title' => self::TEXT, 'pinned' => 1, 'class' => $this->installAppClass(SettingsOutputTestSearchApp::class, 'SettingsOutputTestSearchApp'),
        ]);
        $setting = $this->store('search_provider', (string) $app->id);
        $this->store('homepage_search', '1');

        $this->assertShownAsText('/settings');
        $this->assertShownAsText(
            route('settings.edit', $setting->id),
            '<option value="'.$app->id.'" selected>'.self::ESCAPED.'</option>'
        );
        $this->assertStringContainsString(
            '<option value="'.$app->id.'" selected="selected">'.self::ESCAPED.'</option>',
            Search::form()
        );
        $this->assertStringNotContainsString(self::TEXT, Search::form());
    }

    public function test_a_lone_search_provider_is_output_as_text(): void
    {
        $this->store('homepage_search', '1');
        $this->store('search_provider', 'google');
        $form = $this->searchFormWith([
            self::TEXT => ['id' => self::TEXT, 'name' => 'Mine', 'url' => 'https://search.test'],
        ]);

        $this->assertStringContainsString('name="provider" value="'.self::ESCAPED.'"', $form);
    }

    public function test_option_values_are_output_as_text(): void
    {
        // Slugs hold no such characters, but this is also how the search
        // providers are output, and installs can edit those
        Item::factory()->create(['title' => 'Media', 'url' => self::TEXT, 'type' => 1, 'pinned' => 1]);
        $this->assertStringContainsString(
            '<option value="'.self::ESCAPED.'" >Media</option>',
            $this->setting('default_tag')->edit_value
        );

        $this->store('homepage_search', '1');
        $form = $this->searchFormWith([
            'google' => ['id' => 'google', 'name' => 'Google', 'url' => 'https://search.test'],
            self::TEXT => ['id' => self::TEXT, 'name' => 'Mine', 'url' => 'https://search.test'],
        ]);
        $this->assertStringContainsString('<option value="'.self::ESCAPED.'">Mine</option>', $form);
    }

    public function test_link_targets_are_output_as_text(): void
    {
        $this->store('window_target', self::TEXT);
        $this->store('homepage_search', '1');
        $this->store('search_provider', 'google');

        $target = ' target="'.self::ESCAPED.'"';
        $this->assertSame($target, Item::factory()->make(['type' => 0])->link_target);
        $this->assertSame('', Item::factory()->make(['type' => 1])->link_target);
        $this->assertStringContainsString('/search"'.$target.' method="get"', Search::form());

        $this->store('window_target', '_blank');
        $this->assertSame(' target="_blank"', Item::factory()->make(['type' => 0])->link_target);

        $this->store('window_target', 'current');
        $this->assertSame('', Item::factory()->make(['type' => 0])->link_target);
    }

    public function test_translated_labels_and_the_support_links_are_escaped_once(): void
    {
        $labels = [
            'settings.window_target.one' => 'Same & "only" tab',
            'settings.language' => 'Your & "my" language',
            'settings.search' => 'Find & "go"',
            'settings.view' => 'View & "see"',
            'settings.remove' => 'Remove & "drop"',
            'settings.reset' => 'Reset & "undo"',
            'options.yes' => 'Yes & yes',
            'options.no' => 'No & no',
            'options.none' => 'None & none',
        ];
        app('translator')->setLoaded(['*' => ['app' => ['en' => $labels + require lang_path('en/app.php')]]]);
        $this->store('homepage_search', '1');
        $window = $this->setting('window_target');
        $background = $this->setting('background_image');

        $this->get('/settings')->assertOk()
            ->assertSee('Same &amp; &quot;only&quot; tab', false)
            ->assertSee('Yes &amp; yes', false)
            ->assertSee('No &amp; no', false)
            ->assertSee('title="Edit Your &amp; &quot;my&quot; language"', false)
            ->assertSee('<a rel="noopener" target="_blank" href="https://discord.gg/CCjHKn4">Discord</a> | ', false)
            ->assertSee('<a rel="noopener" target="_blank" href="https://www.paypal.me/heimdall">Paypal</a>', false)
            ->assertSee(config('app.version'));

        $this->get(route('settings.edit', $window->id))->assertOk()
            ->assertSee('<option value="heimdall" selected>Same &amp; &quot;only&quot; tab</option>', false);

        $this->assertSame('None &amp; none', $background->list_value);
        $this->store('background_image', 'backgrounds/mine.png');
        $view = 'View &amp; &quot;see&quot;';
        $this->assertStringEndsWith('" title="'.$view.'" target="_blank">'.$view.'</a>', $background->list_value);
        $this->assertStringContainsString('title="'.$view.'"', $background->edit_value);
        $this->assertStringContainsString(
            'title="Remove &amp; &quot;drop&quot;">Reset &amp; &quot;undo&quot;</button>',
            $background->edit_value
        );

        $this->assertStringContainsString('placeholder="Find &amp; &quot;go&quot;..."', Search::form());
        $this->assertStringContainsString('<button type="submit">Find &amp; &quot;go&quot;</button>', Search::form());
    }

    public function test_the_trianglify_seed_is_output_as_json(): void
    {
        $this->store('trianglify', '1');
        $seed = "it's </script> \\ \"5\"";
        $this->store('trianglify_seed', $seed);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, preg_match('/, seed: ("(?:[^"\\\\]|\\\\.)*")/', $html, $match));
        $this->assertSame($seed, json_decode($match[1]));
        $this->assertStringNotContainsString('</script>', $match[1]);
    }

    public function test_a_trianglify_seed_that_is_not_utf8_is_still_output(): void
    {
        $this->store('trianglify', '1');
        $this->store('trianglify_seed', "caf\xE9");

        $this->get('/')->assertOk()->assertSee(', seed: "caf\ufffd"', false);
    }

    public static function selects(): array
    {
        return [
            'language' => ['language'],
            'treat_tags_as' => ['treat_tags_as'],
            'default_tag' => ['default_tag'],
            'search_provider' => ['search_provider'],
            'window_target' => ['window_target'],
        ];
    }

    #[DataProvider('selects')]
    public function test_a_stored_value_that_is_no_longer_an_option_does_no_harm(string $key): void
    {
        $setting = $this->store($key, self::TEXT);
        $this->store('homepage_search', '1');
        // The language is applied when the application starts
        $this->app->getProvider(AppServiceProvider::class)->boot();

        $this->assertSame(e(__('app.options.none')), $setting->list_value);
        foreach (['/', '/settings', route('settings.edit', $setting->id)] as $path) {
            $this->get($path)->assertOk()->assertDontSee(self::TEXT, false);
        }
    }
}
