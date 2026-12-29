<?php

namespace Tests\Feature;

use App\Item;
use App\Services\LoginAttempts;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\InteractsWithBrowsers;
use Tests\Feature\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * A login that comes with the request counts for the whole page: it is made
 * before the page reads any items, also when the default user's dashboard is
 * public.
 */
class ServerLoginPagesTest extends TestCase
{
    use InteractsWithBrowsers;
    use InteractsWithRoles;
    use RefreshDatabase;

    private const PASSWORD = 'S3cretPass!';

    private const REMOTE_USER = ['REMOTE_USER' => 'member'];

    private const BASIC = ['PHP_AUTH_USER' => 'member', 'PHP_AUTH_PW' => self::PASSWORD];

    private const WRONG_BASIC = ['PHP_AUTH_USER' => 'member', 'PHP_AUTH_PW' => 'other'];

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->admin = User::find(1);
        $this->member = User::factory()->create(['username' => 'member', 'password' => Hash::make(self::PASSWORD)]);
        $this->protectAdmin(true);
        $this->addItem($this->admin, 'Item of admin');
        $this->addItem($this->member, 'Item of member');
    }

    private function protectAdmin(bool $publicFront): void
    {
        $this->admin->forceFill(['password' => Hash::make(self::PASSWORD), 'public_front' => $publicFront])->save();
    }

    private function addItem(User $user, string $title): void
    {
        $item = Item::factory()->create([
            'title' => $title,
            'user_id' => $user->id,
            'pinned' => 1,
            'type' => 0,
            'role' => 'family',
        ]);
        $item->parents()->sync([0]);
    }

    public static function logins(): array
    {
        $cases = [];
        foreach (['REMOTE_USER' => self::REMOTE_USER, 'Basic' => self::BASIC] as $name => $server) {
            $cases[$name.', public default user'] = [$server, true, false];
            $cases[$name.', default user with a login'] = [$server, false, false];
            $cases[$name.', roles mode'] = [$server, true, true];
        }

        return $cases;
    }

    #[DataProvider('logins')]
    public function test_the_first_page_is_the_dashboard_of_the_user_logged_in(array $server, bool $publicFront, bool $roles): void
    {
        $this->protectAdmin($publicFront);
        if ($roles) {
            $this->enableRolesMode();
            $server['HTTP_X_ROLES'] = 'family';
        }

        $browser = [];
        $this->browse($browser, 'GET', '/', [], $server)
            ->assertOk()->assertSee('Item of member')->assertDontSee('Item of admin');

        $this->assertAuthenticatedAs($this->member);
        $this->assertSame($this->member->id, session('current_user_id'));
    }

    #[DataProvider('logins')]
    public function test_the_login_may_open_other_pages_right_away(array $server, bool $publicFront, bool $roles): void
    {
        $this->protectAdmin($publicFront);
        if ($roles) {
            $this->enableRolesMode();
            $server['HTTP_X_ROLES'] = 'admin';
        }

        $browser = [];
        $this->browse($browser, 'GET', '/items', [], $server)
            ->assertOk()->assertSee('Item of member')->assertDontSee('Item of admin');
    }

    #[DataProvider('logins')]
    public function test_the_login_may_search_right_away(array $server, bool $publicFront, bool $roles): void
    {
        $this->protectAdmin($publicFront);
        if ($roles) {
            $this->enableRolesMode();
        }

        $browser = [];
        $this->browse($browser, 'GET', '/search?provider=google&q=heimdall', [], $server)
            ->assertRedirect('https://www.google.com/search?q=heimdall');

        $this->assertAuthenticatedAs($this->member);
    }

    public function test_the_web_servers_login_goes_on_after_its_session(): void
    {
        $browser = [];
        $this->browse($browser, 'GET', '/', [], self::REMOTE_USER);
        $browser = $this->onlyRememberCookie($browser);

        $this->browse($browser, 'GET', '/', [], self::REMOTE_USER)
            ->assertOk()->assertSee('Item of member')->assertDontSee('Item of admin');
    }

    public static function requestsWithoutALogin(): array
    {
        return [
            'unknown REMOTE_USER' => [['REMOTE_USER' => 'someone']],
            'wrong Basic password' => [self::WRONG_BASIC],
            'REMOTE_USER from a wrong Basic password' => [self::REMOTE_USER + self::WRONG_BASIC],
        ];
    }

    #[DataProvider('requestsWithoutALogin')]
    public function test_without_a_right_login_the_public_dashboard_is_all_there_is(array $server): void
    {
        $browser = [];
        $this->browse($browser, 'GET', '/', [], $server)
            ->assertOk()->assertSee('Item of admin')->assertDontSee('Item of member');
        $this->assertGuest();

        $this->browse($browser, 'GET', '/items', [], $server)->assertRedirect(route('login'));
    }

    public function test_a_page_counts_as_one_attempt(): void
    {
        $browser = [];
        for ($i = 1; $i < LoginAttempts::MAX; $i++) {
            $this->browse($browser, 'GET', '/', [], self::WRONG_BASIC)->assertOk();
        }

        $this->browse($browser, 'GET', '/', [], self::BASIC);

        $this->assertAuthenticatedAs($this->member);
    }

    public function test_the_right_password_waits_once_the_attempts_are_used_up(): void
    {
        $browser = [];
        for ($i = 1; $i <= LoginAttempts::MAX; $i++) {
            $this->browse($browser, 'GET', '/', [], self::WRONG_BASIC)->assertOk();
        }

        $this->browse($browser, 'GET', '/', [], self::BASIC)
            ->assertOk()->assertSee('Item of admin')->assertDontSee('Item of member');

        $this->assertGuest();
    }

    /**
     * A public dashboard behind a proxy with a password of its own sends that
     * password with every update of its live stats.
     */
    public function test_the_scripts_of_a_page_use_up_no_attempts(): void
    {
        $browser = [];
        for ($i = 1; $i <= LoginAttempts::MAX; $i++) {
            $this->browse($browser, 'GET', '/get_stats/1', [], self::WRONG_BASIC + ['HTTP_ACCEPT' => 'application/json'])
                ->assertUnauthorized();
        }

        $this->browse($browser, 'GET', '/', [], self::BASIC);

        $this->assertAuthenticatedAs($this->member);
    }
}
