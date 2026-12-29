<?php

namespace Tests\Feature;

use App\Item;
use App\ItemTag;
use App\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BreadcrumbsTest extends TestCase
{
    use RefreshDatabase;

    private function enableBreadcrumbs(): void
    {
        Setting::where('key', 'breadcrumbs')->update(['value' => '1']);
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

    private function homeLink(): string
    {
        return '<a href="'.route('dash').'"><i class="fas fa-th"></i><span>Home</span></a>';
    }

    private function current(string $label, ?string $icon = null): string
    {
        $icon = $icon ? '<i class="fas fa-'.$icon.'"></i>' : '';

        return '<span class="current" aria-current="page">'.$icon.'<span>'.$label.'</span></span>';
    }

    public function test_breadcrumbs_are_hidden_by_default(): void
    {
        $this->seed();

        $this->assertSame('0', Setting::where('key', 'breadcrumbs')->value('value'));

        foreach (['/', '/settings', '/items'] as $page) {
            $response = $this->get($page);

            $response->assertStatus(200);
            $response->assertDontSee('id="breadcrumbs"', false);
        }
    }

    public function test_the_setting_turns_breadcrumbs_on_and_off(): void
    {
        $this->seed();

        $id = Setting::where('key', 'breadcrumbs')->value('id');

        $this->get('/settings')->assertSee('Show breadcrumbs');

        $this->patch(route('settings.edit', $id), ['value' => '1'])->assertRedirect(route('settings.index'));
        $this->get('/')->assertSee('id="breadcrumbs"', false);

        $this->patch(route('settings.edit', $id), ['value' => '0'])->assertRedirect(route('settings.index'));
        $this->get('/')->assertDontSee('id="breadcrumbs"', false);
    }

    public function test_seeding_again_keeps_the_chosen_value(): void
    {
        $this->seed();
        $this->enableBreadcrumbs();
        $this->seed();

        $this->assertSame('1', Setting::where('key', 'breadcrumbs')->value('value'));
    }

    public function test_the_dashboard_marks_home_as_the_current_page(): void
    {
        $this->seed();
        $this->enableBreadcrumbs();

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('id="breadcrumbs"', false);
        $response->assertSee($this->current('Home', 'th'), false);
        $response->assertDontSee($this->homeLink(), false);
    }

    public function test_a_tag_page_links_back_home_and_names_the_tag(): void
    {
        $this->seed();
        $this->enableBreadcrumbs();

        $tag = $this->addTag('Media');
        $item = Item::factory()->create(['title' => 'Plex', 'pinned' => 1]);
        ItemTag::factory()->create(['item_id' => $item->id, 'tag_id' => $tag->id]);

        foreach (['tag/media', 'tags/media'] as $page) {
            $response = $this->get($page);

            $response->assertStatus(200);
            $response->assertSeeInOrder([$this->homeLink(), $this->current('Media', 'tag')], false);
        }
    }

    public function test_editing_an_item_shows_the_item_list_and_the_item_title(): void
    {
        $this->seed();
        $this->enableBreadcrumbs();

        $item = Item::factory()->create(['title' => 'Sonarr']);

        $response = $this->get(route('items.edit', $item->id));

        $response->assertStatus(200);
        $response->assertSeeInOrder([
            $this->homeLink(),
            '<a href="'.route('items.index').'"><span>Application list</span></a>',
            $this->current('Sonarr'),
        ], false);
    }

    public function test_the_trash_view_adds_a_trash_crumb_under_its_list(): void
    {
        $this->seed();
        $this->enableBreadcrumbs();

        $response = $this->get('/tags?trash=1');

        $response->assertStatus(200);
        $response->assertSeeInOrder([
            $this->homeLink(),
            '<a href="'.route('tags.index').'"><span>Tags list</span></a>',
            $this->current('Trash'),
        ], false);
    }

    public function test_the_settings_page_is_the_current_crumb(): void
    {
        $this->seed();
        $this->enableBreadcrumbs();

        $response = $this->get('/settings');

        $response->assertStatus(200);
        $response->assertSeeInOrder([$this->homeLink(), $this->current('Settings')], false);
    }
}
