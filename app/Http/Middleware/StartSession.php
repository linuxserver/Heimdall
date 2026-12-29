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
 */
class StartSession extends Middleware
{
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
            $stored = $this->isStored($session);

            $response = $next($request);

            // Under a new id it is this request that ended the old session
            $this->ended = $stored && $session->getId() === $id && ! $this->isStored($session);

            return $response;
        });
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

    private function isStored(Session $session): bool
    {
        return (string) $session->getHandler()->read($session->getId()) !== '';
    }
}
