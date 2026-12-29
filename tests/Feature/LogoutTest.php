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
 * Logging out: the user list, which the dashboard links to, has a button for
 * it whenever there is a login to end.
 */
class LogoutTest extends TestCase
{
    use ChecksCsrfTokens;
    use InteractsWithBrowsers;
    use InteractsWithRoles;
    use RefreshDatabase;

    private const PASSWORD = 'S3cretPass!';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->user = User::find(1);
        $this->protect($this->user);
    }

    private function protect(User $user, ?string $password = self::PASSWORD, bool $publicFront = false): void
    {
        $user->forceFill([
            'password' => $password === null ? null : Hash::make($password),
            'public_front' => $publicFront,
        ])->save();
    }

    private function logIn(User $user): array
    {
        $browser = [];
        $this->browse($browser, 'GET', '/userselect/'.$user->id);
        $this->browse($browser, 'POST', '/login', ['password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($user);

        return $browser;
    }

    private function assertButton(TestResponse $page): void
    {
        $page->assertOk()
            ->assertSee('method="POST" action="'.route('logout').'"', false)
            ->assertSee('Log out');
    }

    private function assertNoButton(TestResponse $page): void
    {
        $page->assertOk()->assertDontSee('action="'.route('logout').'"', false)->assertDontSee('Log out');
    }

    private function assertLinksToTheList(TestResponse $page, bool $links = true): void
    {
        $href = 'href="'.route('user.select').'"';
        $page->assertOk();
        $links ? $page->assertSee($href, false) : $page->assertDontSee($href, false);
    }

    public function test_the_only_user_can_log_out(): void
    {
        $this->assertSame(1, User::count());
        $browser = $this->logIn($this->user);

        $this->assertLinksToTheList($this->browse($browser, 'GET', '/'));
        $this->assertButton($this->browse($browser, 'GET', '/userselect'));
        $this->browse($browser, 'POST', '/logout')->assertRedirect(route('user.select'));

        $this->assertArrayNotHasKey(Auth::guard()->getRecallerName(), $browser);
        $this->assertNoButton($this->browse($browser, 'GET', '/userselect'));
        $this->browse($browser, 'GET', '/settings')->assertRedirect(route('login'));
        $this->browse($browser, 'GET', '/')->assertRedirect(route('login'));
        $this->browse($browser, 'GET', '/login')->assertOk()->assertSee('name="password"', false);
        $this->assertGuest();
    }

    public function test_logging_out_forgets_which_user_was_picked(): void
    {
        $member = User::factory()->create(['username' => 'member']);
        $this->protect($member);
        $browser = $this->logIn($member);

        $this->assertButton($this->browse($browser, 'GET', '/userselect'));
        $this->browse($browser, 'POST', '/logout')->assertRedirect(route('user.select'));

        $this->browse($browser, 'GET', '/userselect')->assertOk()->assertSee('member');
        $this->assertGuest();
        $this->assertSame(1, User::currentUser()->id);
    }

    public function test_other_devices_stay_logged_in(): void
    {
        $browser = $this->logIn($this->user);
        $other = $this->logIn($this->user);
        $remembered = $this->onlyRememberCookie($other);

        $this->browse($browser, 'POST', '/logout')->assertRedirect();

        foreach ([$other, $remembered] as $elsewhere) {
            $this->browse($elsewhere, 'GET', '/settings')->assertOk();
            $this->assertAuthenticatedAs($this->user);
        }
    }

    public function test_logging_out_takes_a_token(): void
    {
        $browser = $this->logIn($this->user);
        $this->browse($browser, 'GET', '/userselect')->assertSee('name="_token"', false);
        $this->checkCsrfTokens();

        $this->browse($browser, 'POST', '/logout')->assertStatus(419);

        $this->browse($browser, 'GET', '/settings')->assertOk();
    }

    public static function visitorsWithoutALogin(): array
    {
        return [
            'no password' => [null, false],
            'public dashboard' => [self::PASSWORD, true],
        ];
    }

    #[DataProvider('visitorsWithoutALogin')]
    public function test_a_visitor_without_a_login_gets_no_button(?string $password, bool $publicFront): void
    {
        $this->protect($this->user, $password, $publicFront);

        $visitor = [];
        $this->assertLinksToTheList($this->browse($visitor, 'GET', '/'), false);
        $this->assertNoButton($this->browse($visitor, 'GET', '/userselect'));

        User::factory()->create();
        $this->assertLinksToTheList($this->browse($visitor, 'GET', '/'));
        $this->assertNoButton($this->browse($visitor, 'GET', '/userselect'));
    }

    public function test_a_login_the_web_server_repeats_gets_no_button(): void
    {
        $server = ['REMOTE_USER' => $this->user->username];
        $browser = [];
        $this->browse($browser, 'GET', '/login', [], $server);
        $this->assertAuthenticatedAs($this->user);

        $this->assertLinksToTheList($this->browse($browser, 'GET', '/', [], $server), false);
        $this->assertNoButton($this->browse($browser, 'GET', '/userselect', [], $server));
    }

    /**
     * Logins of the web server that are not the one of the visitor.
     */
    public static function otherServerLogins(): array
    {
        return [
            'REMOTE_USER, no user here' => [['REMOTE_USER' => 'someone']],
            'REMOTE_USER from a Basic header' => [[
                'REMOTE_USER' => 'admin',
                'PHP_AUTH_USER' => 'admin',
                'PHP_AUTH_PW' => 'other',
            ]],
        ];
    }

    #[DataProvider('otherServerLogins')]
    public function test_a_login_the_web_server_does_not_repeat_can_be_ended(array $server): void
    {
        $browser = $this->logIn($this->user);

        $this->assertButton($this->browse($browser, 'GET', '/userselect', [], $server));
        $this->browse($browser, 'POST', '/logout', [], $server);

        $this->browse($browser, 'GET', '/userselect', [], $server)->assertOk();
        $this->assertGuest();
    }

    public function test_roles_mode_has_no_button(): void
    {
        $browser = $this->logIn($this->user);
        $this->enableRolesMode();

        $page = $this->browse($browser, 'GET', '/', [], ['HTTP_X_ROLES' => 'admin']);

        $this->assertLinksToTheList($page, false);
        $this->assertNoButton($page);
        // Nor does logging out lead to the list, which is not there
        $this->browse($browser, 'POST', '/logout')->assertRedirect(route('dash'));
    }

    public function test_every_language_names_the_button(): void
    {
        foreach (glob(lang_path('*/app.php')) as $file) {
            $this->assertNotEmpty((require $file)['user.log_out'] ?? '', $file);
        }
    }
}
