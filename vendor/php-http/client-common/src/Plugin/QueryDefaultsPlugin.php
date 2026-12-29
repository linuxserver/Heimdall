<?php

declare(strict_types=1);

namespace Http\Client\Common\Plugin;

use Http\Client\Common\Plugin;
use Http\Promise\Promise;
use Psr\Http\Message\RequestInterface;

/**
 * Set query to default value if it does not exist.
 *
 * If a given query parameter already exists, the value won't be replaced and the request won't be changed.
 *
 * If the parameters contain credentials, and you configure this plugin together with the RedirectPlugin, make sure to
 * configure its redirect_target properly or limit this plugin to trusted hosts with the RequestMatcherPlugin.
 * Otherwise, you risk leaking credentials to malicious hosts.
 *
 * @see RedirectPlugin
 *
 * @author Tobias Nyholm <tobias.nyholm@gmail.com>
 */
final class QueryDefaultsPlugin implements Plugin
{
    /**
     * @var array
     */
    private $queryParams = [];

    /**
     * @param array $queryParams Hashmap of query name to query value. Names and values must not be url encoded as
     *                           this plugin will encode them
     */
    public function __construct(array $queryParams)
    {
        $this->queryParams = $queryParams;
    }

    public function handleRequest(RequestInterface $request, callable $next, callable $first): Promise
    {
        $uri = $request->getUri();
        $query = $uri->getQuery();

        $existing = [];
        if ('' !== $query) {
            foreach (explode('&', $query) as $pair) {
                $name = urldecode(explode('=', $pair, 2)[0]);
                // "filter[x]" marks both "filter[x]" and "filter" as present
                $existing[$name] = true;
                $existing[explode('[', $name, 2)[0]] = true;
            }
        }

        $missing = http_build_query(array_diff_key($this->queryParams, $existing), '', '&');
        if ('' !== $missing) {
            // The existing query is kept as is, so names such as "a.b", repeated names and valueless names survive
            $request = $request->withUri(
                $uri->withQuery('' === $query ? $missing : $query.'&'.$missing)
            );
        }

        return $next($request);
    }
}
