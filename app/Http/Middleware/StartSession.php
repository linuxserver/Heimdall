<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession as Middleware;
use Illuminate\Session\SessionManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keep a session that another request has ended from coming back.
 *
 * A request can outlast its session: one for live stats may run for seconds
 * while another tab logs out. Laravel would then save the session as this
 * request found it, with the login in it, and give the browser its old cookie
 * back. A request sent before the logout but handled after it would start a
 * session of its own, logged in by the remember cookie it still has.
 *
 * The cookie driver keeps sessions in the browser only, where the server cannot
 * see that one has ended.
 */
class StartSession extends Middleware
{
    /**
     * Whether there was a session to load.
     */
    private bool $stored = false;

    /**
     * Whether another request ended the session, before or while this one ran.
     */
    private bool $ended = false;

    public function __construct(SessionManager $manager, CacheFactory $cache)
    {
        parent::__construct($manager, fn () => $cache);
    }

    /**
     * @param  Session  $session
     */
    protected function handleStatefulRequest(Request $request, $session, Closure $next): Response
    {
        return parent::handleStatefulRequest($request, $session, function (Request $request) use ($session, $next) {
            $id = $session->getId();

            $response = $next($request);

            // Under a new id it is this request that ended the old session. One
            // that has only just expired is mostly still there, and goes on. A
            // cache such as Redis drops it at once, as if it had been ended.
            $this->ended = $this->stored
                ? $session->getId() === $id && $this->isGone($session)
                : $this->isLateScript($request, $session);

            return $response;
        });
    }

    /**
     * Looks before and after loading, as the session may end in between. It
     * then counts as one that was gone already, whatever was loaded.
     *
     * @param  Session  $session
     */
    protected function startSession(Request $request, $session): Session
    {
        $session->setRequestOnHandler($request);
        $this->stored = (string) $session->getHandler()->read($session->getId()) !== '';

        parent::startSession($request, $session);

        if ($this->stored && $this->isGone($session)) {
            $this->stored = false;
            $session->invalidate();
            $session->regenerateToken();
        }

        return $session;
    }

    /**
     * PHP may remember a session file that another process has deleted since.
     */
    private function isGone(Session $session): bool
    {
        clearstatcache();

        return ! $session->getHandler()->validateId($session->getId());
    }

    /**
     * Whether a script names a session that is gone. The cookie expires along
     * with the session, so another request has most likely ended it, and the
     * browser has the cookie of a new one by now. The script gets its answer
     * without a session. A page that is opened does start a new one.
     */
    private function isLateScript(Request $request, Session $session): bool
    {
        return $request->expectsJson() && $session->isValidId($request->cookies->get($session->getName()));
    }

    protected function addCookieToResponse(Response $response, Session $session): void
    {
        if (! $this->ended) {
            parent::addCookieToResponse($response, $session);
        }
    }

    /**
     * The way back for a browser that sends no Referer.
     *
     * @param  Session  $session
     */
    protected function storeCurrentUrl(Request $request, $session): void
    {
        parent::storeCurrentUrl($request, $session);

        if ($address = $session->previousUrl()) {
            $session->setPreviousUrl(addressForLinks($address, $request));
        }
    }

    /**
     * @param  Request  $request
     */
    protected function saveSession($request): void
    {
        if (! $this->ended) {
            parent::saveSession($request);
        }
    }
}
