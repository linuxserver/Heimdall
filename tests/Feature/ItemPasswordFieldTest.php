<?php

namespace Tests\Feature;

use App\Facades\Form;
use App\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * What the edit page tells its script about the password of the item, which
 * never needs the password itself.
 */
class ItemPasswordFieldTest extends TestCase
{
    use RefreshDatabase;

    private const NOTE = 'data-password-note="If you changed the password, enter it again."';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function editPage(?string $config, array $session = []): TestResponse
    {
        $item = Item::factory()->create(['description' => $config]);

        return $this->withSession($session)->get(route('items.edit', $item->id))->assertOk();
    }

    public function test_the_form_says_that_a_password_is_stored(): void
    {
        $this->editPage('{"password":"secret"}')
            ->assertSee('data-password-stored', false)
            ->assertDontSee('data-password-note', false);
    }

    #[TestWith([null])]
    #[TestWith(['{"apikey":"key"}'])]
    #[TestWith(['{"password":null}'])]
    #[TestWith(['{"password":""}'])]
    public function test_the_form_does_not_say_so_without_one(?string $config): void
    {
        $this->editPage($config)->assertDontSee('data-password-stored', false);
    }

    public function test_the_form_has_a_note_after_a_refused_save(): void
    {
        $item = Item::factory()->create(['description' => '{"password":"secret"}']);
        $page = route('items.edit', $item->id);

        $this->followingRedirects()->from($page)
            ->patch(route('items.update', $item->id), ['title' => '', 'url' => 'http://nas'])
            ->assertSee(self::NOTE, false);

        // Only on that page
        $this->get($page)->assertDontSee('data-password-note', false);
    }

    /**
     * The config views of the apps make their fields with Form::input().
     */
    public function test_a_browser_is_told_not_to_fill_in_its_login_for_heimdall(): void
    {
        $asked = 'autocomplete="new-password"';

        $this->assertStringContainsString($asked, Form::input('password', 'config[password]', ''));
        $this->assertStringContainsString($asked, Form::password('config[password]'));
        $this->assertStringNotContainsString('autocomplete', Form::input('text', 'config[username]', ''));
        // The choice of the app comes first
        $this->assertStringContainsString(
            'autocomplete="off"',
            Form::input('password', 'config[apikey]', '', ['autocomplete' => 'off'])
        );
    }

    public function test_a_message_about_the_password_stays_until_it_is_dismissed(): void
    {
        $this->editPage(null, ['errors' => $this->errors('password')])
            ->assertSee('class="message-close"', false);
    }

    public function test_other_messages_do_not_stay(): void
    {
        $this->editPage(null, ['errors' => $this->errors('title')])
            ->assertSee('alert-danger', false)
            ->assertDontSee('class="message-close"', false);
    }

    private function errors(string $field): ViewErrorBag
    {
        return (new ViewErrorBag)->put('default', new MessageBag([$field => 'A message']));
    }
}
