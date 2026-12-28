<?php

namespace Tests\Feature;

use App\Application;
use App\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Fixture app that records the config its connection test was given.
 */
class RecordingTestConfigApp
{
    public static ?object $tested = null;

    public $config;

    public function test()
    {
        self::$tested = $this->config;
    }
}

/**
 * End-to-end coverage for the AJAX POST endpoints that the dashboard relies
 * on (order / appload / test_config).
 *
 * CSRF itself is disabled while running unit tests, so these tests deliberately
 * do NOT assert "an un-tokened POST succeeds" (that would be meaningless).
 * Instead they exercise the controller + routing end-to-end with realistic
 * input and assert the real, observable behaviour, which is what would break
 * if the controller or router regressed on a framework upgrade.
 */
class AjaxPostEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_endpoint_persists_the_new_item_order(): void
    {
        $this->seed();

        $first = Item::factory()->create(['order' => 5]);
        $second = Item::factory()->create(['order' => 9]);

        // POST the ids in reverse: index 0 => $second, index 1 => $first.
        $response = $this->post('/order', [
            'order' => [$second->id, $first->id],
        ]);

        $response->assertStatus(200);

        $this->assertSame(0, (int) $second->fresh()->order);
        $this->assertSame(1, (int) $first->fresh()->order);
    }

    public function test_order_endpoint_reorders_categories_around_the_home_tag(): void
    {
        $this->seed();

        // The seeder creates the home dashboard tag at id 0. It can be one of
        // the categories, but it is every user's, so it keeps its own order.
        $media = Item::factory()->create(['title' => 'Media', 'type' => 1, 'order' => 0]);
        $work = Item::factory()->create(['title' => 'Work', 'type' => 1, 'order' => 1]);

        $response = $this->post('/order', [
            'order' => [$work->id, '0', $media->id],
        ]);

        $response->assertStatus(200);

        $this->assertSame(0, (int) $work->fresh()->order);
        $this->assertSame(0, (int) Item::find(0)->order);
        $this->assertSame(2, (int) $media->fresh()->order);
    }

    public function test_order_endpoint_skips_ids_that_no_longer_exist(): void
    {
        $this->seed();

        $first = Item::factory()->create(['order' => 5]);
        $second = Item::factory()->create(['order' => 9]);

        $response = $this->post('/order', [
            'order' => [$second->id, 999999, $first->id],
        ]);

        $response->assertStatus(200);

        // Positions are taken from the posted list, so the missing id leaves
        // a gap rather than shifting the items after it.
        $this->assertSame(0, (int) $second->fresh()->order);
        $this->assertSame(2, (int) $first->fresh()->order);
    }

    public function test_appload_returns_null_for_the_none_selection(): void
    {
        $this->seed();

        $response = $this->post('/appload', ['app' => 'null']);

        $response->assertStatus(200);
        $this->assertSame('', $response->getContent());
    }

    public function test_appload_surfaces_a_not_found_error_for_an_unknown_app(): void
    {
        $this->seed();

        $response = $this->post('/appload', ['app' => 'this-app-does-not-exist']);

        // For an unknown app the controller returns a genuine 404 JSON
        // response. appload() is declared to return
        // JsonResponse|string|null, so the JsonResponse is served as-is
        // (correct status + JSON body) rather than being coerced through
        // Response::__toString() into a raw HTTP message served as a 200.
        $response->assertStatus(404);
        $response->assertExactJson(['error' => 'Application not found.']);
    }

    /**
     * The edit form's script sends the item's id with appload. Without it
     * the form is filled from the first item of that app instead.
     */
    public function test_the_edit_form_sends_its_own_item_id_with_appload(): void
    {
        $this->seed();
        $item = Item::factory()->create();

        $html = $this->get(route('items.edit', $item->id))->assertStatus(200)->getContent();

        $this->assertSame(1, preg_match('/const itemId = \$\(\'input\[name="(\w+)"\]\'\)/', $html, $field));
        $input = (new \DOMXPath(tap(new \DOMDocument, fn ($dom) => @$dom->loadHTML($html))))
            ->query('//form[@id="itemform"]//input[@name="' . $field[1] . '"]');
        $this->assertCount(1, $input);
        $this->assertSame((string) $item->id, $input->item(0)->getAttribute('value'));
    }

    public static function storedConfigs(): array
    {
        return [
            'a stored password' => [['enabled' => true, 'password' => 'secret'], 'secret'],
            'a config without a password' => [['enabled' => true], null],
            'no config' => [null, null],
        ];
    }

    #[DataProvider('storedConfigs')]
    public function test_test_config_fills_a_blank_password_from_the_item(?array $config, ?string $expected): void
    {
        $this->seed();
        RecordingTestConfigApp::$tested = null;
        $class = Application::classFromName('Recording Test Config App');
        if (! class_exists($class, false)) {
            class_alias(RecordingTestConfigApp::class, $class);
        }
        $app = new Application;
        $app->appid = 'recording-test-config-app';
        $app->name = 'Recording Test Config App';
        $app->sha = 'recording-test-config-sha';
        $app->save();
        $item = Item::factory()->create(['description' => $config === null ? null : json_encode($config)]);

        $response = $this->post('/test_config', ['data' => [
            'type' => $app->appid,
            'id' => $item->id,
            'url' => 'http://app.test',
            'password' => '',
        ]]);

        $response->assertStatus(200);
        $this->assertSame($expected, RecordingTestConfigApp::$tested->password);
    }
}
