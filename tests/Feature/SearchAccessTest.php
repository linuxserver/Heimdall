<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustProxies;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\InteractsWithBrowsers;
use Tests\Feature\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * The search box is on the dashboard, so searching and its suggestions are
 * open to whoever may see the dashboard.
 */
class SearchAccessTest extends TestCase
{
    use InteractsWithBrowsers;
    use InteractsWithRoles;
    use RefreshDatabase;

    private const SEARCH = '/search?provider=google&q=heimdall';

    private const SUGGESTIONS = '/search/autocomplete?provider=ddg&q=';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Http::fake(['duckduckgo.com/*' => Http::response('["heimdall",["heimdall docker"]]')]);
    }

    private function protectUser(bool $publicFront): User
    {
        $user = User::find(1);
        $user->forceFill(['password' => bcrypt('secret'), 'public_front' => $publicFront])->save();

        return $user;
    }

    /**
     * As the dashboard's script asks for them.
     */
    private function suggestions(string $query): TestResponse
    {
        return $this->get(self::SUGGESTIONS.urlencode($query), ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*']);
    }

    private function assertMaySearch(): void
    {
        $this->get('/')->assertOk();
        $this->get(self::SEARCH)->assertRedirect('https://www.google.com/search?q=heimdall');
        $this->suggestions('heimdall')->assertOk()->assertExactJson(['heimdall docker']);
    }

    public function test_a_passwordless_user_may_search(): void
    {
        $this->assertMaySearch();
    }

    public function test_a_logged_in_user_may_search(): void
    {
        $this->actingAs($this->protectUser(false));

        $this->assertMaySearch();
    }

    public function test_a_visitor_of_a_public_dashboard_may_search_but_not_list_every_app(): void
    {
        $this->protectUser(true);

        $this->assertMaySearch();
        $this->get('/search/items')->assertRedirect(route('login'));
    }

    public function test_a_visitor_who_has_to_log_in_may_not_search(): void
    {
        $this->protectUser(false);

        $this->get('/')->assertRedirect(route('login'));
        $this->get(self::SEARCH)->assertRedirect(route('login'));
        $this->suggestions('heimdall')->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_a_search_goes_on_after_logging_in(): void
    {
        $user = $this->protectUser(false);
        $browser = [];

        // As from a browser that has Heimdall as its search engine
        $this->browse($browser, 'GET', self::SEARCH)->assertRedirect(route('login'));
        $this->browse($browser, 'POST', '/login', ['password' => 'secret']);
        $this->assertAuthenticatedAs($user);

        $this->browse($browser, 'GET', '/login')->assertRedirect(self::SEARCH);
        $this->browse($browser, 'GET', self::SEARCH)->assertRedirect('https://www.google.com/search?q=heimdall');
    }

    public static function modes(): array
    {
        return ['user list' => [false], 'roles mode' => [true]];
    }

    /**
     * The session is over, and the default user is another one with a password.
     */
    #[DataProvider('modes')]
    public function test_a_remembered_login_may_search_at_once(bool $roles): void
    {
        $this->protectUser(false);
        $member = User::factory()->create(['password' => bcrypt('secret'), 'public_front' => 0]);
        $remembered = $this->onlyRememberCookie($this->logInWithForm($member, 'secret'));
        if ($roles) {
            $this->enableRolesMode();
        }

        $browser = $remembered;
        $this->browse($browser, 'GET', self::SEARCH)->assertRedirect('https://www.google.com/search?q=heimdall');
        // With the search providers of their own, not those of the default user
        $this->assertSame($member->id, User::currentUser()->id);

        $browser = $remembered;
        $this->browse($browser, 'GET', self::SUGGESTIONS.'heimdall', [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'])
            ->assertOk()->assertExactJson(['heimdall docker']);
    }

    /**
     * Another request can delete the user after this one has found the login.
     */
    #[DataProvider('modes')]
    public function test_a_login_whose_user_is_deleted_meanwhile_has_to_log_in(bool $roles): void
    {
        $this->protectUser(false);
        $member = User::factory()->create(['password' => bcrypt('secret')]);
        if ($roles) {
            $this->enableRolesMode();
        }
        $this->actingAs($member);
        User::whereKey($member->id)->delete();

        $this->get($roles ? '/' : self::SEARCH)->assertRedirect(route('login'));
    }

    public function test_a_search_for_zero_is_a_search(): void
    {
        $this->get('/search?provider=google&q=0')->assertRedirect('https://www.google.com/search?q=0');
        $this->get('/search?provider=google&q=+')->assertRedirect('https://www.google.com/search');
    }

    public function test_typing_without_a_break_for_a_minute_stays_within_the_limit(): void
    {
        // The dashboard waits 300 ms for the next letter before it asks
        for ($i = 0; $i < 60 / 0.3; $i++) {
            $this->suggestions('query '.$i)->assertOk();
        }
    }

    public function test_suggestions_are_limited_for_every_address_a_user_comes_from(): void
    {
        // The client then has the address it names in X-Forwarded-For
        TrustProxies::at('172.17.0.1');

        $status = 200;
        for ($i = 0; $i < 400 && $status === 200; $i++) {
            $status = $this->withServerVariables(['REMOTE_ADDR' => '172.17.0.1'])
                ->get(self::SUGGESTIONS.'heimdall', ['X-Forwarded-For' => '198.51.100.'.($i % 250)])
                ->getStatusCode();
        }

        $this->assertSame(429, $status);
        Http::assertSentCount($i - 1);
        // The search itself still works
        $this->get(self::SEARCH)->assertRedirect('https://www.google.com/search?q=heimdall');
    }

    public function test_a_long_query_gets_suggestions(): void
    {
        $this->suggestions(str_repeat('ü', 200))->assertOk()->assertExactJson(['heimdall docker']);
    }

    public static function queriesWithoutSuggestions(): array
    {
        return [
            'too long' => ['q='.str_repeat('a', 201)],
            'a list' => ['q[]=heimdall'],
            'blank' => ['q=+'],
            'missing' => [''],
        ];
    }

    #[DataProvider('queriesWithoutSuggestions')]
    public function test_nothing_is_sent_for_a_query_that_cannot_have_suggestions(string $query): void
    {
        $this->get('/search/autocomplete?provider=ddg&'.$query)->assertOk()->assertExactJson([]);

        Http::assertNothingSent();
    }

    public function test_a_list_in_place_of_a_value_counts_as_none(): void
    {
        $this->get('/search?provider=google&q[]=heimdall')->assertRedirect('https://www.google.com/search');
        $this->get('/search?provider[]=google&q=heimdall')->assertNotFound();
        $this->get('/search/autocomplete?provider[]=ddg&q=heimdall')->assertOk()->assertExactJson([]);
    }
}
