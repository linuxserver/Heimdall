<?php

declare(strict_types=1);

namespace Http\Client\Common\Plugin;

use Http\Client\Common\Plugin;
use Http\Promise\Promise;
use Psr\Http\Message\RequestInterface;

/**
 * Set headers on the request.
 *
 * If the header does not exist, it wil be set, if the header already exists, it will be replaced.
 *
 * If the headers contain credentials, and you configure this plugin together with the RedirectPlugin, make sure to
 * configure its redirect_target properly or limit this plugin to trusted hosts with the RequestMatcherPlugin.
 * Otherwise, you risk leaking credentials to malicious hosts.
 *
 * @see RedirectPlugin
 *
 * @author Soufiane Ghzal <sghzal@gmail.com>
 */
final class HeaderSetPlugin implements Plugin
{
    /**
     * @var array
     */
    private $headers;

    /**
     * @param array $headers Hashmap of header name to header value
     */
    public function __construct(array $headers)
    {
        $this->headers = $headers;
    }

    public function handleRequest(RequestInterface $request, callable $next, callable $first): Promise
    {
        foreach ($this->headers as $header => $headerValue) {
            $request = $request->withHeader($header, $headerValue);
        }

        return $next($request);
    }
}
