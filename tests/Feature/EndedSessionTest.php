<?php

namespace Tests\Feature;

use App\Http\Middleware\StartSession;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\FileSessionHandler;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * Straight through the middleware, as PHP remembers that a file is there
     * only until it looks at another one or deletes one itself.
     */
    public function test_a_session_file_that_another_process_deletes_does_not_come_back(): void
    {
        $folder = Storage::fake('sessions')->path('');
        session()->setHandler(new FileSessionHandler(app('files'), $folder, config('session.lifetime')));
        $browser = $this->onlySessionCookie($this->logInWithForm(User::find(1)));
        $this->assertCount(1, File::files($folder));

        $response = response('done');

        app(StartSession::class)->handle(
            Request::create('/slow', cookies: $browser),
            function () use ($folder, $response) {
                proc_close(proc_open(['rm', $folder.session()->getId()], [], $pipes));

                return $response;
            }
        );

        $this->assertSame([], $response->headers->getCookies());
        $this->assertCount(0, File::files($folder));
    }

    /**
     * Have the session of this browser end right after a request has read it
     * this many times. The first is to see if it is there, the second loads it.
     */
    private function endOnceRead(array $browser, int $times = 1): ArraySessionHandler
    {
        $sessions = new class(config('session.lifetime')) extends ArraySessionHandler {
            public ?string $endsOnceRead = null;
            public int $readsLeft = 0;

            public function read($sessionId): string|false
            {
                $data = parent::read($sessionId);
                if ($sessionId === $this->endsOnceRead && --$this->readsLeft === 0) {
                    $this->destroy($sessionId);
                }

                return $data;
            }
        };
        $id = $browser[config('session.cookie')];
        $sessions->write($id, session()->getHandler()->read($id));
        $sessions->endsOnceRead = $id;
        $sessions->readsLeft = $times;
        session()->setHandler($sessions);

        return $sessions;
    }

    public function test_a_session_that_ends_while_it_is_loaded_does_not_come_back(): void
    {
        $browser = $this->onlySessionCookie($this->logInWithForm(User::find(1)));
        $id = $browser[config('session.cookie')];
        $sessions = $this->endOnceRead($browser);

        $this->browse($browser, 'GET', '/quick')->assertOk();

        // A form on this page is sent with the token of the new session
        $this->assertNotEmpty(session()->token());
        $this->assertSame('', $sessions->read($id));
        $this->assertNotSame($id, $browser[config('session.cookie')]);
        $this->browse($browser, 'GET', '/settings')->assertRedirect(route('login'));
    }

    public function test_a_login_loaded_from_a_session_that_then_ends_is_not_used(): void
    {
        $browser = $this->onlySessionCookie($this->logInWithForm(User::find(1)));
        $id = $browser[config('session.cookie')];
        $sessions = $this->endOnceRead($browser, 2);

        $this->browse($browser, 'GET', '/settings')->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSame('', $sessions->read($id));
        $this->assertNotSame($id, $browser[config('session.cookie')]);
    }

    public function test_a_script_whose_session_ends_while_it_is_loaded_gets_no_other(): void
    {
        // With the remember cookie, which would log in again
        $browser = $this->logInWithForm(User::find(1));
        $id = $browser[config('session.cookie')];
        $sessions = $this->endOnceRead($browser);

        $response = $this->browse($browser, 'GET', '/get_stats/1', [], ['HTTP_ACCEPT' => 'application/json']);

        $response->assertCookieMissing(config('session.cookie'));
        $this->assertSame('', $sessions->read($id));
        $this->assertSame('', $sessions->read(session()->getId()));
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

    /**
     * Ways for the user of a browser to end its session.
     */
    public static function waysToEndASession(): array
    {
        return [
            'log out' => ['/logout'],
            'switch user' => ['/userselect/2'],
        ];
    }

    /**
     * Sent before the browser had the answer to the other request, but handled
     * after it. It names the old session and still has the remember cookie.
     */
    #[DataProvider('waysToEndASession')]
    public function test_a_script_that_comes_too_late_does_not_replace_the_new_session(string $uri): void
    {
        User::factory()->create(['id' => 2, 'password' => null]);
        $browser = $this->logInWithForm(User::find(1));
        $late = $browser;
        $this->browse($browser, 'POST', $uri)->assertRedirect();

        $response = $this->browse($late, 'GET', '/get_stats/1', [], ['HTTP_ACCEPT' => 'application/json']);

        $response->assertCookieMissing(config('session.cookie'));
        $this->assertSame('', session()->getHandler()->read($late[config('session.cookie')]));
        $this->browse($browser, 'GET', '/settings');
        $this->assertGuest();
    }

    public function test_a_page_gets_a_new_session_for_one_that_is_gone(): void
    {
        $browser = $this->logInWithForm(User::find(1));
        session()->getHandler()->destroy($browser[config('session.cookie')]);

        $this->browse($browser, 'GET', '/settings')->assertOk()->assertCookie(config('session.cookie'));

        $browser = $this->onlySessionCookie($browser);
        $this->browse($browser, 'GET', '/settings')->assertOk();
    }

    public function test_a_script_without_a_session_gets_one(): void
    {
        $browser = [];

        $this->browse($browser, 'GET', '/quick', [], ['HTTP_ACCEPT' => 'application/json'])
            ->assertOk()->assertCookie(config('session.cookie'));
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
