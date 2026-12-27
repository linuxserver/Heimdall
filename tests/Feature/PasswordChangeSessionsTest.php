<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Changing a user's password ends that user's logins everywhere except in the
 * session that made the change.
 *
 * Each "browser" is an array of the cookies it holds; see browse().
 */
class PasswordChangeSessionsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'S3cretPass!';

    private const NEW_PASSWORD = 'An0therPass!';

    private const AUTOLOGIN = '5b0a1f5e-6d0a-4c53-8a50-0d9d6a1f0c11';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    /**
     * Send a request with only the given browser's cookies, and store the ones
     * it gets back. The test client reuses the application, so what the last
     * request left in memory is cleared first.
     */
    private function browse(array &$browser, string $method, string $uri, array $data = [], array $server = []): TestResponse
    {
        session()->flush();
        Auth::forgetGuards();
        Cookie::flushQueuedCookies();
        $this->defaultCookies = $browser;

        $response = $this->call($method, $uri, $data, $this->prepareCookiesForRequest(), [], $server);

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($browser[$cookie->getName()]);
            } else {
                $browser[$cookie->getName()] = $response->getCookie($cookie->getName())->getValue();
            }
        }

        return $response;
    }

    private function assertLoggedIn(array &$browser): void
    {
        $this->browse($browser, 'GET', '/settings')->assertOk();
        $this->assertAuthenticated();
    }

    private function assertSentToLogin(array &$browser): void
    {
        $this->browse($browser, 'GET', '/settings')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    private function setPassword(User $user, ?string $password): void
    {
        $user->forceFill([
            'password' => $password === null ? null : Hash::make($password),
            'autologin' => self::AUTOLOGIN,
        ])->save();
    }

    private function logInWithForm(User $user, string $password = self::PASSWORD): array
    {
        $browser = [];
        $this->browse($browser, 'GET', '/userselect/'.$user->id);
        $this->browse($browser, 'POST', '/login', ['password' => $password]);
        $this->assertAuthenticatedAs($user);

        return $browser;
    }

    private function changeThroughForm(array &$browser, User $user, array $data = []): void
    {
        $this->browse($browser, 'PATCH', '/users/'.$user->id, $data + [
            'username' => $user->username,
            'email' => $user->email,
            'public_front' => 1,
            'autologin_allow' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect(route('dash'));
    }

    private function changePassword(array &$browser, User $user): void
    {
        $this->changeThroughForm($browser, $user, [
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ]);
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
    }

    private function onlyCookie(array $browser, string $name): array
    {
        $this->assertArrayHasKey($name, $browser);

        return [$name => $browser[$name]];
    }

    private function onlyRememberCookie(array $browser): array
    {
        return $this->onlyCookie($browser, Auth::guard()->getRecallerName());
    }

    private function onlySessionCookie(array $browser): array
    {
        return $this->onlyCookie($browser, config('session.cookie'));
    }

    public function test_changing_your_own_password_ends_your_other_sessions(): void
    {
        $user = User::find(1);
        $this->setPassword($user, self::PASSWORD);
        $own = $this->logInWithForm($user);
        $other = $this->logInWithForm($user);
        $this->assertLoggedIn($own);
        $this->assertLoggedIn($other);

        $this->changePassword($own, $user);

        $this->assertSentToLogin($other);
        // Still logged out on the next request, now without the old cookies
        $this->assertSentToLogin($other);
        $this->assertLoggedIn($own);
        $this->assertLoggedIn($own);

        $again = $this->logInWithForm($user, self::NEW_PASSWORD);
        $this->assertLoggedIn($again);
    }

    public function test_changing_your_own_password_replaces_only_your_own_remember_cookie(): void
    {
        $user = User::find(1);
        $this->setPassword($user, self::PASSWORD);
        $own = $this->logInWithForm($user);
        $other = $this->onlyRememberCookie($this->logInWithForm($user));
        $copy = $other;
        $this->assertLoggedIn($copy);
        $ownBefore = $this->onlyRememberCookie($own);

        $this->changePassword($own, $user);

        $this->assertSentToLogin($other);
        $this->assertSentToLogin($ownBefore);
        $ownAfter = $this->onlyRememberCookie($own);
        $this->assertLoggedIn($ownAfter);
    }

    public function test_a_session_restored_from_a_remember_cookie_ends_too(): void
    {
        $user = User::find(1);
        $this->setPassword($user, self::PASSWORD);
        $own = $this->logInWithForm($user);
        $restored = $this->onlyRememberCookie($this->logInWithForm($user));
        $this->assertLoggedIn($restored);
        $restored = $this->onlySessionCookie($restored);
        $this->assertLoggedIn($restored);

        $this->changePassword($own, $user);

        $this->assertSentToLogin($restored);
    }

    public static function passwordlessLogins(): array
    {
        return [
            'autologin link' => ['/autologin/'.self::AUTOLOGIN, []],
            'REMOTE_USER' => ['/', ['REMOTE_USER' => 'admin']],
        ];
    }

    /**
     * Nothing is requested between the login and the change, so the login
     * itself has to record that there was no password.
     */
    #[DataProvider('passwordlessLogins')]
    public function test_a_session_from_before_the_first_password_ends(string $uri, array $server): void
    {
        $user = User::find(1);
        $this->setPassword($user, null);
        $own = [];
        $this->browse($own, 'GET', $uri, [], $server);
        $this->assertAuthenticatedAs($user);
        $other = [];
        $this->browse($other, 'GET', $uri, [], $server);
        $this->assertAuthenticatedAs($user);

        $this->changePassword($own, $user);

        $this->assertSentToLogin($other);
        $this->assertLoggedIn($own);
        $ownRemember = $this->onlyRememberCookie($own);
        $this->assertLoggedIn($ownRemember);
    }

    public function test_setting_the_first_password_without_being_logged_in_asks_for_it(): void
    {
        $user = User::find(1);
        $this->setPassword($user, null);
        $browser = [];
        $this->browse($browser, 'GET', '/settings')->assertOk();
        $this->assertGuest();

        $this->changePassword($browser, $user);

        $this->assertSentToLogin($browser);
    }

    public function test_changing_another_users_password_ends_their_session_and_keeps_yours(): void
    {
        $admin = User::find(1);
        $this->setPassword($admin, self::PASSWORD);
        $member = User::factory()->create(['password' => Hash::make(self::PASSWORD)]);
        $adminBrowser = $this->logInWithForm($admin);
        $memberBrowser = $this->logInWithForm($member);
        $this->assertLoggedIn($adminBrowser);
        // Only the first user may open the users pages
        $this->browse($memberBrowser, 'GET', '/users')->assertRedirect(route('dash'));

        $this->changePassword($adminBrowser, $member);

        $this->assertLoggedIn($adminBrowser);
        $this->assertAuthenticatedAs($admin);
        // Refused as an ended session, before the check on the users pages
        $this->browse($memberBrowser, 'GET', '/users')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_saving_the_form_without_a_password_keeps_every_session(): void
    {
        $user = User::find(1);
        $this->setPassword($user, self::PASSWORD);
        $own = $this->logInWithForm($user);
        $other = $this->logInWithForm($user);

        $before = $this->onlySessionCookie($own);

        $this->changeThroughForm($own, $user, ['email' => 'new@example.com']);

        $this->assertSame('new@example.com', $user->fresh()->email);
        // Not logged in again either, which would have started a new session
        $this->assertSame($before, $this->onlySessionCookie($own));
        $this->assertLoggedIn($own);
        $this->assertLoggedIn($other);
    }

    public function test_a_session_without_a_stored_hash_is_kept_until_the_next_change(): void
    {
        $user = User::find(1);
        $this->setPassword($user, self::PASSWORD);
        $own = $this->logInWithForm($user);
        $old = $this->onlySessionCookie($this->logInWithForm($user));

        // As a passwordless login left it before logins recorded the hash
        session()->flush();
        session()->setId($old[config('session.cookie')]);
        session()->start();
        $this->assertNotNull(session()->pull('password_hash_web'));
        session()->save();

        $this->assertLoggedIn($old);

        $this->changePassword($own, $user);

        $this->assertSentToLogin($old);
    }

    public function test_an_ended_session_can_log_in_with_an_autologin_link(): void
    {
        $user = User::find(1);
        $this->setPassword($user, self::PASSWORD);
        $own = $this->logInWithForm($user);
        $other = $this->logInWithForm($user);

        $this->changePassword($own, $user);

        $this->browse($other, 'GET', '/autologin/'.self::AUTOLOGIN)->assertRedirect(route('dash'));
        $this->assertLoggedIn($other);
        $remember = $this->onlyRememberCookie($other);
        $this->assertLoggedIn($remember);
    }

    public function test_an_ended_session_can_switch_user_and_log_in(): void
    {
        $user = User::find(1);
        $this->setPassword($user, self::PASSWORD);
        $member = User::factory()->create(['password' => Hash::make(self::PASSWORD)]);
        $own = $this->logInWithForm($user);
        $other = $this->logInWithForm($user);

        $this->changePassword($own, $user);

        // Not sent to log in first, only to be logged out by this page afterwards
        $this->browse($other, 'GET', '/userselect')->assertOk()->assertSee($member->username);
        $this->assertSentToLogin($other);
        $this->browse($other, 'GET', '/userselect/'.$member->id)->assertRedirect(route('dash'));
        $this->browse($other, 'POST', '/login', ['password' => self::PASSWORD]);
        $this->assertLoggedIn($other);
        $this->assertAuthenticatedAs($member);
        $this->assertLoggedIn($own);
    }

    public function test_an_ended_session_is_not_revived_by_an_unknown_autologin_link(): void
    {
        $user = User::find(1);
        $this->setPassword($user, self::PASSWORD);
        $own = $this->logInWithForm($user);
        $other = $this->logInWithForm($user);

        $this->changePassword($own, $user);

        $this->browse($other, 'GET', '/autologin/unknown')->assertRedirect(route('dash'));
        $this->assertSentToLogin($other);
    }
}
