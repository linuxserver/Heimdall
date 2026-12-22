<?php

namespace Tests\Feature;

use App\Item;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The AJAX routes the item form, the importer and the dashboard post to
 * (order, appload, test_config) need a CSRF token like every other POST.
 *
 * Laravel's request-forgery middleware lets everything through while unit
 * tests run, so these tests swap in a copy that does check.
 */
class CsrfAjaxRoutesTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'csrf-ajax-routes-test-token';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    /**
     * The AJAX routes, as [uri, data].
     */
    public static function ajaxRoutes(): array
    {
        return [
            'order' => ['order', ['order' => []]],
            'appload' => ['appload', ['app' => 'null']],
            'test_config' => ['test_config', ['data' => ['type' => 'null']]],
        ];
    }

    #[DataProvider('ajaxRoutes')]
    public function test_a_post_without_a_token_is_rejected(string $uri, array $data): void
    {
        $this->withSession(['_token' => self::TOKEN])
            ->post($uri, $data)
            ->assertStatus(419);
    }

    #[DataProvider('ajaxRoutes')]
    public function test_a_post_with_the_wrong_token_is_rejected(string $uri, array $data): void
    {
        $this->withSession(['_token' => self::TOKEN])
            ->post($uri, $data, ['X-CSRF-TOKEN' => 'not-the-token'])
            ->assertStatus(419);
    }

    #[DataProvider('ajaxRoutes')]
    public function test_a_post_with_the_token_header_gets_through(string $uri, array $data): void
    {
        $response = $this->withSession(['_token' => self::TOKEN])
            ->post($uri, $data, ['X-CSRF-TOKEN' => self::TOKEN]);

        $this->assertNotSame(419, $response->getStatusCode());
    }

    public function test_order_without_a_token_changes_nothing(): void
    {
        $first = Item::factory()->create(['order' => 0]);
        $second = Item::factory()->create(['order' => 1]);

        $this->withSession(['_token' => self::TOKEN])
            ->post('order', ['order' => [$second->id, $first->id]])
            ->assertStatus(419);

        $this->assertSame(0, $first->fresh()->order);
        $this->assertSame(1, $second->fresh()->order);
    }

    public function test_order_with_the_token_saves_the_order(): void
    {
        $first = Item::factory()->create(['order' => 0]);
        $second = Item::factory()->create(['order' => 1]);

        $this->withSession(['_token' => self::TOKEN])
            ->post('order', ['order' => [$second->id, $first->id]], ['X-CSRF-TOKEN' => self::TOKEN])
            ->assertStatus(200);

        $this->assertSame(1, $first->fresh()->order);
        $this->assertSame(0, $second->fresh()->order);
    }

    /**
     * The jQuery prefilter in app.js reads the token from this meta tag.
     */
    public function test_the_layout_carries_the_token_for_the_scripts(): void
    {
        $this->withSession(['_token' => self::TOKEN])
            ->get('/')
            ->assertStatus(200)
            ->assertSee('<meta name="csrf-token" content="'.self::TOKEN.'">', false);
    }
}
