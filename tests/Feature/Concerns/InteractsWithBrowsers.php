<?php

namespace Tests\Feature\Concerns;

use App\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Testing\TestResponse;

/**
 * Several browsers in one test. Each "browser" is an array of the cookies it
 * holds; see browse().
 */
trait InteractsWithBrowsers
{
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

    /**
     * A browser in which the user has logged in with the login form.
     */
    private function logInWithForm(User $user, string $password = 'S3cretPass!'): array
    {
        $browser = [];
        $this->browse($browser, 'GET', '/userselect/'.$user->id)->assertRedirect(route('dash'));
        $this->browse($browser, 'POST', '/login', ['password' => $password]);
        $this->assertAuthenticatedAs($user);

        return $browser;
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
}
