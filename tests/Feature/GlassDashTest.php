<?php

namespace Tests\Feature;

use App\Item;
use App\ItemTag;
use App\User;
use App\Widget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * heimdall-gusgato: the Glass dashboard at "/" and the classic one at /classic.
 */
class GlassDashTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gusgato.dash' => 'glass']);
    }

    private function pinnedItem(string $title, int $tagId = 0): Item
    {
        $item = Item::factory()->create(['title' => $title, 'pinned' => 1]);
        ItemTag::factory()->create(['item_id' => $item->id, 'tag_id' => $tagId]);

        return $item;
    }

    private function tag(string $title): Item
    {
        return Item::factory()->create([
            'title' => $title,
            'url' => strtolower($title),
            'type' => 1,
            'pinned' => 1,
        ]);
    }

    /**
     * The markup of the grid itself. The page also holds <template>s for the
     * "Add widget" menu, so widget types appear outside the grid too.
     */
    private function grid($response): string
    {
        $html = $response->getContent();
        $start = strpos($html, 'id="glass-grid"');
        $this->assertNotFalse($start, 'no Glass grid on the page');

        return substr($html, $start, strpos($html, '</main>', $start) - $start);
    }

    public function test_empty_glass_dash_loads_with_the_default_widgets(): void
    {
        $this->seed();

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('id="glass-grid"', false);
        $grid = $this->grid($response);
        $this->assertStringContainsString('data-type="clock"', $grid);
        $this->assertStringContainsString('data-type="apps"', $grid);
        $response->assertSee('No apps pinned yet');
    }

    public function test_pinned_items_show_and_unpinned_items_do_not(): void
    {
        $this->seed();
        $this->pinnedItem('Plex');
        Item::factory()->create(['title' => 'Hidden App', 'pinned' => 0]);

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Plex');
        $response->assertDontSee('Hidden App');
    }

    public function test_pinned_tags_become_tabs_and_tiles_carry_their_tags(): void
    {
        $this->seed();
        $media = $this->tag('Media');
        $this->pinnedItem('Sonarr', $media->id);

        $response = $this->get('/');

        $response->assertSee('data-filter="'.$media->id.'"', false);
        $response->assertSee('data-tags=" '.$media->id.' "', false);
    }

    public function test_a_saved_layout_is_rendered_instead_of_the_default(): void
    {
        $this->seed();
        Widget::create(['user_id' => 1, 'type' => 'clock', 'x' => 8, 'y' => 0, 'w' => 4, 'h' => 3, 'config' => []]);

        $response = $this->get('/');

        $grid = $this->grid($response);
        $this->assertStringContainsString('gs-x="8"', $grid);
        $this->assertStringNotContainsString('data-type="apps"', $grid);
    }

    public function test_another_users_layout_is_not_used(): void
    {
        $this->seed();
        $other = User::factory()->create();
        Widget::create(['user_id' => $other->id, 'type' => 'clock', 'x' => 8, 'y' => 0, 'w' => 4, 'h' => 3]);

        $response = $this->get('/');

        $grid = $this->grid($response);
        $this->assertStringNotContainsString('gs-x="8"', $grid);
        $this->assertStringContainsString('data-type="apps"', $grid);
    }

    public function test_classic_dashboard_is_still_reachable(): void
    {
        $this->seed();
        $this->pinnedItem('Plex');

        $response = $this->get('/classic');

        $response->assertStatus(200);
        $response->assertSee('id="sortable"', false);
        $response->assertSee('Plex');
    }

    public function test_classic_mode_renders_the_upstream_dashboard_at_root(): void
    {
        $this->seed();
        config(['gusgato.dash' => 'classic']);

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertDontSee('id="glass-grid"', false);
    }
}
