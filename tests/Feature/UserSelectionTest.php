<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\ChecksCsrfTokens;
use Tests\Feature\Concerns\InteractsWithBrowsers;
use Tests\Feature\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Picking whose dashboard to see: the user list, the choice made on it, and
 * the links that log a user in.
 */
class UserSelectionTest extends TestCase
{
    use ChecksCsrfTokens;
    use InteractsWithBrowsers;
    use InteractsWithRoles;
    use RefreshDatabase;

    private const PASSWORD = 'S3cretPass!';

    private const AUTOLOGIN = '5b0a1f5e-6d0a-4c53-8a50-0d9d6a1f0c11';

    private User $admin;

    private User $member;

    private User $open;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->admin = User::find(1);
        $this->admin->forceFill(['password' => Hash::make(self::PASSWORD), 'public_front' => 0])->save();
        $this->member = User::factory()->create([
            'username' => 'member',
            'password' => Hash::make(self::PASSWORD),
            'public_front' => 0,
            'autologin' => self::AUTOLOGIN,
        ]);
        $this->open = User::factory()->create(['username' => 'open', 'password' => null, 'public_front' => 0]);
    }

    private function pick(array &$browser, User $user, array $server = []): TestResponse
    {
        return $this->browse($browser, 'POST', '/userselect/'.$user->id, [], $server)->assertRedirect(route('dash'));
    }

    /**
     * The visitor sees this user's dashboard, and is logged in as $login.
     */
    private function assertOnDashboardOf(User $user, ?User $login, array &$browser, array $server = []): void
    {
        $this->browse($browser, 'GET', '/', [], $server)->assertOk();
        $this->assertSame($user->id, session('current_user_id'));
        $this->assertSame($login?->id, Auth::id());
    }

    private function assertRemembered(User $user, array $browser): void
    {
        $remembered = $this->onlyRememberCookie($browser);
        $this->browse($remembered, 'GET', '/login');
        $this->assertAuthenticatedAs($user);
    }

    public function test_opening_the_user_list_keeps_the_login(): void
    {
        $browser = $this->logInWithForm($this->member);
        $token = $this->member->fresh()->remember_token;
        $this->assertNotEmpty($token);

        $this->browse($browser, 'GET', '/userselect')->assertOk()->assertSee('admin')->assertSee('open');

        $this->assertSame($token, $this->member->fresh()->remember_token);
        $this->assertOnDashboardOf($this->member, $this->member, $browser);
        $this->assertRemembered($this->member, $browser);
    }

    public function test_the_list_offers_a_login_a_form_and_a_visitor_a_link(): void
    {
        $action = 'action="'.route('user.switch', $this->open->id).'"';
        $href = 'href="'.route('user.set', $this->open->id).'"';

        $visitor = [];
        $this->browse($visitor, 'GET', '/userselect')->assertOk()
            ->assertSee($href, false)->assertDontSee($action, false);

        $browser = $this->logInWithForm($this->admin);
        $this->browse($browser, 'GET', '/userselect')->assertOk()
            ->assertSee($action, false)->assertDontSee($href, false)
            ->assertSee('name="_token"', false);
    }

    public function test_the_dashboard_links_to_the_user_list(): void
    {
        $browser = $this->logInWithForm($this->admin);

        $this->browse($browser, 'GET', '/')->assertSee('href="'.route('user.select').'"', false);
    }

    public function test_switching_to_a_user_without_a_password_opens_their_dashboard(): void
    {
        $browser = $this->logInWithForm($this->admin);
        $other = $this->logInWithForm($this->admin);

        $this->pick($browser, $this->open);

        $this->assertOnDashboardOf($this->open, null, $browser);
        $this->assertArrayNotHasKey(Auth::guard()->getRecallerName(), $browser);
        // Only this device is logged out
        $this->assertRemembered($this->admin, $other);
        $this->assertOnDashboardOf($this->admin, $this->admin, $other);
    }

    public function test_switching_to_a_user_with_a_password_asks_for_it(): void
    {
        $browser = $this->logInWithForm($this->admin);

        $this->pick($browser, $this->member);

        $this->browse($browser, 'GET', '/')->assertRedirect(route('login'));
        $this->browse($browser, 'GET', '/login')->assertOk()->assertSee('member');
        $this->assertGuest();
        $this->browse($browser, 'POST', '/login', ['password' => 'wrong']);
        $this->assertGuest();
        $this->browse($browser, 'POST', '/login', ['password' => self::PASSWORD]);
        $this->assertOnDashboardOf($this->member, $this->member, $browser);
    }

    public function test_switching_to_a_public_dashboard_shows_it_without_a_login(): void
    {
        $this->member->forceFill(['public_front' => 1])->save();
        $browser = $this->logInWithForm($this->admin);

        $this->pick($browser, $this->member);

        $this->assertOnDashboardOf($this->member, null, $browser);
        $this->browse($browser, 'GET', '/settings')->assertRedirect(route('login'));
    }

    public function test_picking_yourself_keeps_the_login(): void
    {
        $browser = $this->logInWithForm($this->member);

        $this->pick($browser, $this->member);

        $this->assertOnDashboardOf($this->member, $this->member, $browser);
        $this->assertRemembered($this->member, $browser);
    }

    public function test_a_remembered_login_gets_back_to_its_dashboard_from_the_list(): void
    {
        // The session is over, so nothing says yet whose dashboard to show
        $browser = $this->onlyRememberCookie($this->logInWithForm($this->member));

        $this->browse($browser, 'GET', '/')->assertRedirect(route('user.select'));
        $this->browse($browser, 'GET', '/userselect')->assertOk();
        $this->pick($browser, $this->member);

        $this->assertOnDashboardOf($this->member, $this->member, $browser);
    }

    /**
     * What the scripts of a page left open ask for.
     */
    public static function requestsOfAScript(): array
    {
        return [
            'live stats' => ['GET', '/get_stats/1', ['HTTP_ACCEPT' => 'application/json']],
            'a new order' => ['POST', '/order', ['HTTP_ACCEPT' => '*/*', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']],
        ];
    }

    #[DataProvider('requestsOfAScript')]
    public function test_a_script_is_refused_where_a_page_would_get_the_list(string $method, string $uri, array $server): void
    {
        $browser = $this->onlyRememberCookie($this->logInWithForm($this->member));

        $this->browse($browser, $method, $uri, [], $server)->assertUnauthorized();
    }

    /**
     * Ways to pick the user "open", as [method, whether there is a login].
     */
    public static function waysToPick(): array
    {
        return [
            'leaving a login' => ['POST', true],
            'without a login' => ['GET', false],
        ];
    }

    #[DataProvider('waysToPick')]
    public function test_a_request_still_running_does_not_undo_the_choice(string $method, bool $login): void
    {
        $browser = [];
        if ($login) {
            $browser = $this->logInWithForm($this->admin);
        } else {
            $this->browse($browser, 'GET', '/userselect/'.$this->member->id);
        }
        $sessions = session()->getHandler();
        $id = $browser[config('session.cookie')];
        $before = $sessions->read($id);
        $this->assertNotEmpty($before);

        $this->browse($browser, $method, '/userselect/'.$this->open->id)->assertRedirect(route('dash'));
        // The other request ends, and saves the session as it was at its start
        $sessions->write($id, $before);

        $this->assertOnDashboardOf($this->open, null, $browser);
    }

    public function test_an_address_asked_for_before_the_choice_is_forgotten(): void
    {
        $this->member->forceFill(['public_front' => 1])->save();
        $browser = [];
        $this->browse($browser, 'GET', '/userselect/'.$this->admin->id);
        $this->browse($browser, 'GET', '/settings')->assertRedirect(route('login'));

        $this->browse($browser, 'GET', '/userselect/'.$this->member->id)->assertRedirect(route('dash'));
        $this->browse($browser, 'POST', '/login', ['password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($this->member);

        $this->browse($browser, 'GET', '/login')->assertRedirect(route('dash'));
    }

    public static function requestsFromTheList(): array
    {
        return [
            'user list' => ['GET', '/userselect'],
            'pick a user' => ['GET', '/userselect/{open}'],
            'switch user' => ['POST', '/userselect/{open}'],
            'log out' => ['POST', '/logout'],
        ];
    }

    /**
     * The login page would ask for the password of the default user.
     */
    #[DataProvider('requestsFromTheList')]
    public function test_a_session_that_has_ended_gets_the_list(string $method, string $uri): void
    {
        $browser = $this->logInWithForm($this->member);
        $this->member->forceFill(['password' => Hash::make('changed elsewhere')])->save();

        $this->browse($browser, $method, str_replace('{open}', $this->open->id, $uri))
            ->assertRedirect(route('user.select'));

        $this->browse($browser, 'GET', '/userselect')->assertOk();
        $this->assertGuest();
    }

    public function test_a_session_that_has_ended_is_not_sent_to_the_list_in_roles_mode(): void
    {
        $browser = $this->logInWithForm($this->member);
        $this->member->forceFill(['password' => Hash::make('changed elsewhere')])->save();
        $this->enableRolesMode();

        $this->browse($browser, 'POST', '/logout')->assertRedirect(route('login'));
    }

    public function test_a_login_is_only_switched_from_the_list_itself(): void
    {
        $browser = $this->logInWithForm($this->admin);
        $this->checkCsrfTokens();

        $this->browse($browser, 'POST', '/userselect/'.$this->open->id)->assertStatus(419);
        $this->assertOnDashboardOf($this->admin, $this->admin, $browser);

        $this->browse($browser, 'GET', '/userselect/'.$this->open->id)->assertRedirect(route('dash'));
        $this->assertOnDashboardOf($this->admin, $this->admin, $browser);
    }

    public function test_a_bookmark_picks_a_user_for_a_visitor_without_a_login(): void
    {
        $browser = [];
        $this->browse($browser, 'GET', '/userselect/'.$this->open->id)->assertRedirect(route('dash'));
        $this->assertOnDashboardOf($this->open, null, $browser);

        $this->browse($browser, 'GET', '/userselect/'.$this->member->id)->assertRedirect(route('dash'));
        $this->browse($browser, 'GET', '/')->assertRedirect(route('login'));
    }

    /**
     * Logins the web server or the browser repeats with every request.
     */
    public static function repeatedLogins(): array
    {
        return [
            'REMOTE_USER' => [['REMOTE_USER' => 'member']],
            'Basic' => [['PHP_AUTH_USER' => 'member', 'PHP_AUTH_PW' => self::PASSWORD]],
        ];
    }

    #[DataProvider('repeatedLogins')]
    public function test_a_login_sent_with_every_request_stays_the_one_that_counts(array $server): void
    {
        $browser = [];
        $this->browse($browser, 'GET', '/login', [], $server);
        $this->assertAuthenticatedAs($this->member);
        $token = $this->member->fresh()->remember_token;

        $this->browse($browser, 'GET', '/userselect', [], $server)->assertOk();
        $this->pick($browser, $this->open, $server);

        $this->assertSame($this->member->id, session('current_user_id'));
        $this->assertOnDashboardOf($this->member, $this->member, $browser, $server);
        $this->assertSame($token, $this->member->fresh()->remember_token);
    }

    /**
     * Such as the name and password of a .htpasswd file in front of Heimdall.
     */
    public static function loginsOfNoUser(): array
    {
        return [
            'REMOTE_USER' => [['REMOTE_USER' => 'someone']],
            'Basic, unknown user' => [['PHP_AUTH_USER' => 'someone', 'PHP_AUTH_PW' => self::PASSWORD]],
            'Basic, another password' => [['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'other']],
        ];
    }

    #[DataProvider('loginsOfNoUser')]
    public function test_switching_works_behind_a_web_server_with_its_own_users(array $server): void
    {
        $browser = $this->logInWithForm($this->admin);

        $this->pick($browser, $this->open, $server);

        $this->assertOnDashboardOf($this->open, null, $browser, $server);
    }

    public function test_an_unknown_autologin_link_changes_nothing(): void
    {
        $browser = $this->logInWithForm($this->admin);
        $token = $this->admin->fresh()->remember_token;
        $this->assertNotEmpty($token);

        $this->browse($browser, 'GET', '/autologin/unknown')->assertRedirect(route('dash'));

        $this->assertSame($token, $this->admin->fresh()->remember_token);
        $this->assertOnDashboardOf($this->admin, $this->admin, $browser);
        $this->assertRemembered($this->admin, $browser);
    }

    public function test_an_autologin_link_logs_in_and_leaves_other_devices_alone(): void
    {
        $adminElsewhere = $this->logInWithForm($this->admin);
        $memberElsewhere = $this->logInWithForm($this->member);
        $adminHere = $this->logInWithForm($this->admin);
        $memberHere = $this->logInWithForm($this->member);

        foreach ([$adminHere, $memberHere, []] as $browser) {
            $this->browse($browser, 'GET', '/autologin/'.self::AUTOLOGIN)->assertRedirect(route('dash'));
            $this->assertOnDashboardOf($this->member, $this->member, $browser);
            $this->assertRemembered($this->member, $browser);
        }

        $this->assertRemembered($this->member, $memberElsewhere);
        $this->assertRemembered($this->admin, $adminElsewhere);
    }

    public static function selectionRoutes(): array
    {
        return [
            'user list' => ['GET', '/userselect'],
            'pick a user' => ['GET', '/userselect/{open}'],
            'switch user' => ['POST', '/userselect/{open}'],
            'autologin link' => ['GET', '/autologin/'.self::AUTOLOGIN],
            'unknown autologin link' => ['GET', '/autologin/unknown'],
        ];
    }

    /**
     * In roles mode the proxy says who the visitor is.
     */
    #[DataProvider('selectionRoutes')]
    public function test_roles_mode_has_no_user_selection(string $method, string $uri): void
    {
        $uri = str_replace('{open}', $this->open->id, $uri);
        $visitor = [];
        $browser = $this->logInWithForm($this->admin);
        $token = $this->admin->fresh()->remember_token;
        $this->enableRolesMode();

        $this->browse($visitor, $method, $uri)->assertNotFound();
        $this->browse($browser, $method, $uri)->assertNotFound();

        $this->assertSame($token, $this->admin->fresh()->remember_token);
        $this->assertOnDashboardOf($this->admin, $this->admin, $browser);
    }

    public function test_roles_mode_does_not_link_to_the_user_selection(): void
    {
        $browser = $this->logInWithForm($this->admin);
        $this->browse($browser, 'GET', '/users')->assertOk()->assertSee('/autologin/'.self::AUTOLOGIN);
        $this->enableRolesMode();
        $admin = ['HTTP_X_ROLES' => 'admin'];

        foreach (['/', '/users', '/users/'.$this->member->id.'/edit', '/settings'] as $uri) {
            $this->browse($browser, 'GET', $uri, [], $admin)->assertOk()
                ->assertDontSee('userselect')->assertDontSee('autologin/');
        }
        $visitor = [];
        $this->browse($visitor, 'GET', '/login')->assertOk()->assertDontSee('userselect');
    }

    public function test_roles_mode_shows_a_remembered_login_its_own_dashboard(): void
    {
        $remembered = $this->onlyRememberCookie($this->logInWithForm($this->member));
        $this->enableRolesMode();

        $browser = $remembered;
        $this->assertOnDashboardOf($this->member, $this->member, $browser);
        // The page asked for, unless it is for the first user only
        $browser = $remembered;
        $this->browse($browser, 'GET', '/users')->assertRedirect(route('dash'));
    }
}
