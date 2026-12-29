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
 * back.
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
     * Whether another request ended the session while this one ran.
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
            // that has only just expired is still there, and goes on.
            $this->ended = $this->stored && $session->getId() === $id
                && ! $session->getHandler()->validateId($id);

            return $response;
        });
    }

    /**
     * Looks before loading, as the session may end between the two.
     *
     * @param  Session  $session
     */
    protected function startSession(Request $request, $session): Session
    {
        $session->setRequestOnHandler($request);
        $this->stored = (string) $session->getHandler()->read($session->getId()) !== '';

        return parent::startSession($request, $session);
    }

    protected function addCookieToResponse(Response $response, Session $session): void
    {
        if (! $this->ended) {
            parent::addCookieToResponse($response, $session);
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
