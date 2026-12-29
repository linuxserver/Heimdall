<?php

namespace App\Services;

use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\ServerBag;

/**
 * Logins that come with the request itself: REMOTE_USER from a web server that
 * has authenticated the visitor, and HTTP Basic credentials.
 */
final class ServerLogin
{
    /**
     * Log in the user the request names, unless there is a login already.
     */
    public static function attempt(Request $request): void
    {
        if (Auth::check()) {
            // The remember cookie outlives the session, and with it the choice
            // of the current user.
            if (Auth::viaRemember() && Auth::user()->is(self::remoteUser($request))) {
                Auth::user()->makeCurrent();
            }

            return;
        }

        // Symfony parses the Basic header (and Apache's REDIRECT_ copy),
        // ignoring other schemes and keeping colons in the password. It
        // would also take a client's own Php-Auth-User/Php-Auth-Pw
        // headers as the credentials, so those are dropped first.
        $server = Arr::except(
            $request->server->all(),
            ['HTTP_PHP_AUTH_USER', 'HTTP_PHP_AUTH_PW']
        );
        $auth = (new ServerBag($server))->getHeaders();
        $basicUser = (string) ($auth['PHP_AUTH_USER'] ?? '');
        $basicPassword = (string) ($auth['PHP_AUTH_PW'] ?? '');
        if ($basicUser !== '' && $basicPassword !== '') {
            self::attemptBasicAuth($request, $basicUser, $basicPassword);
        } elseif ($user = self::remoteUser($request)) {
            Auth::login($user, true);
            $user->makeCurrent();
        }
    }

    /**
     * Whether there is a login that ends by logging out. It does not when
     * REMOTE_USER would log the same user in again on the next page. The right
     * Basic password would too, but telling means checking it on every page
     * view, so such a login counts as one that ends.
     */
    public static function canLogOut(Request $request): bool
    {
        return Auth::check() && ! Auth::user()->is(self::remoteUser($request));
    }

    /**
     * The user the web server has logged in, if it has.
     */
    private static function remoteUser(Request $request): ?User
    {
        $server = $request->server->all();

        if (self::hasBasicHeader($server) || empty($server['REMOTE_USER'])) {
            return null;
        }

        return User::where('username', $server['REMOTE_USER'])->first();
    }

    /**
     * Whether the client sent a Basic Authorization header, readable or not.
     *
     * nginx takes $remote_user from that header without checking a password,
     * and many setups pass it on as REMOTE_USER. So REMOTE_USER only counts as
     * a login made by the web server when there is no such header.
     *
     * A server may also keep the header to itself and pass on PHP_AUTH_USER and
     * PHP_AUTH_PW, which can be empty without one. PHP_AUTH_USER alone says
     * nothing: Apache's PHP module fills it in for any login Apache has made.
     */
    private static function hasBasicHeader(array $server): bool
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            if (preg_match('/^\s*basic\b/i', (string) ($server[$key] ?? ''))) {
                return true;
            }
        }

        return ($server['PHP_AUTH_USER'] ?? '') !== '' && isset($server['PHP_AUTH_PW']);
    }

    /**
     * Log in with HTTP Basic credentials, within the LoginAttempts budget.
     *
     * This runs for every page and rendered view, so without a limit any page
     * would accept unlimited password guesses. The key is the resolved user, which
     * also covers spellings MySQL treats as equal (trailing spaces). Anyone
     * can use up a user's Basic attempts for a minute, and the login form's
     * separate per-user counter just as easily.
     */
    private static function attemptBasicAuth(Request $request, string $username, string $password): void
    {
        // A page renders several views; try the credentials once per request
        // so a single wrong guess is not counted once per view.
        if ($request->attributes->get('heimdall.basic_auth_attempted')) {
            return;
        }
        $request->attributes->set('heimdall.basic_auth_attempted', true);

        $user = User::where('username', $username)->first();
        if (! $user) {
            return;
        }

        $throttleKey = 'basic-auth|'.$user->getKey();
        if (! LoginAttempts::allow($throttleKey)) {
            return;
        }

        if (Auth::attempt(['username' => $username, 'password' => $password], true)) {
            LoginAttempts::clear($throttleKey);
            $user->makeCurrent();
        }
    }
}
