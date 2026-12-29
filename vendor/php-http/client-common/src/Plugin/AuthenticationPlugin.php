<?php

declare(strict_types=1);

namespace Http\Client\Common\Plugin;

use Http\Client\Common\Plugin;
use Http\Message\Authentication;
use Http\Promise\Promise;
use Psr\Http\Message\RequestInterface;

/**
 * Send an authenticated request.
 *
 * If you configure this plugin together with the RedirectPlugin, make sure to configure its redirect_target properly
 * or limit this plugin to trusted hosts with the RequestMatcherPlugin. Otherwise, you risk leaking credentials to
 * malicious hosts.
 *
 * @see RedirectPlugin
 *
 * @author Joel Wurtz <joel.wurtz@gmail.com>
 */
final class AuthenticationPlugin implements Plugin
{
    /**
     * @var Authentication An authentication system
     */
    private $authentication;

    public function __construct(Authentication $authentication)
    {
        $this->authentication = $authentication;
    }

    public function handleRequest(RequestInterface $request, callable $next, callable $first): Promise
    {
        $request = $this->authentication->authenticate($request);

        return $next($request);
    }
}
