<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\InteractsWithBrowsers;
use Tests\TestCase;

/**
 * A request that is still running when another one ends its session, as when a
 * dashboard in one tab waits for live stats and the user logs out in another.
 */
class EndedSessionTest extends TestCase
{
    use InteractsWithBrowsers;
    use RefreshDatabase;

    private const PASSWORD = 'S3cretPass!';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        User::find(1)->forceFill(['password' => Hash::make(self::PASSWORD), 'public_front' => 0])->save();

        // Does to the session in the store what logging out elsewhere does
        Route::middleware('web')->get('/slow', function () {
            session()->getHandler()->destroy(session()->getId());

            return 'done';
        });
        Route::middleware('web')->get('/quick', fn () => 'done');
    }

    public function test_a_request_does_not_bring_back_a_session_that_ended_meanwhile(): void
    {
        $browser = $this->onlySessionCookie($this->logInWithForm(User::find(1)));
        $id = $browser[config('session.cookie')];

        $response = $this->browse($browser, 'GET', '/slow')->assertOk()->assertSee('done');

        // The browser may hold the cookie of a new session by now
        $response->assertCookieMissing(config('session.cookie'));
        $this->assertSame('', session()->getHandler()->read($id));
        $this->browse($browser, 'GET', '/settings')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_session_that_ends_while_it_is_loaded_does_not_come_back(): void
    {
        $sessions = new class(config('session.lifetime')) extends ArraySessionHandler {
            public ?string $endsOnceRead = null;

            public function read($sessionId): string|false
            {
                $data = parent::read($sessionId);
                if ($sessionId === $this->endsOnceRead) {
                    $this->destroy($sessionId);
                }

                return $data;
            }
        };
        session()->setHandler($sessions);
        $browser = $this->onlySessionCookie($this->logInWithForm(User::find(1)));
        $id = $browser[config('session.cookie')];
        $sessions->endsOnceRead = $id;

        $this->browse($browser, 'GET', '/quick')->assertOk()->assertCookieMissing(config('session.cookie'));

        $this->assertSame('', $sessions->read($id));
    }

    public function test_a_session_that_expires_during_its_own_request_goes_on(): void
    {
        Route::middleware('web')->get('/expires', function () {
            $this->travel(config('session.lifetime') + 1)->minutes();

            return 'done';
        });
        $browser = $this->onlySessionCookie($this->logInWithForm(User::find(1)));

        $this->browse($browser, 'GET', '/expires')->assertOk()->assertCookie(config('session.cookie'));

        $this->browse($browser, 'GET', '/settings')->assertOk();
    }

    public function test_any_other_request_keeps_its_session(): void
    {
        $browser = $this->onlySessionCookie($this->logInWithForm(User::find(1)));

        $this->browse($browser, 'GET', '/quick')->assertOk()->assertCookie(config('session.cookie'));

        $this->browse($browser, 'GET', '/settings')->assertOk();
    }

    public function test_a_first_request_starts_a_session(): void
    {
        $browser = [];

        $this->browse($browser, 'GET', '/quick')->assertOk()->assertCookie(config('session.cookie'));

        $this->assertNotSame('', session()->getHandler()->read($browser[config('session.cookie')]));
    }
}
