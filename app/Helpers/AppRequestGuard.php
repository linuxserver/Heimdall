<?php

namespace App\Helpers;

use App\Exceptions\BlockedUrlException;
use Closure;
use CurlHandle;
use GuzzleHttp\Handler\ProxyEnvironment;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Utils;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\UriInterface;

/**
 * Keeps the requests of enhanced apps away from addresses no app runs on.
 *
 * Apps usually run on the local network, so private and loopback addresses are
 * allowed. Link-local addresses are not: there a cloud's metadata service gives
 * out credentials. BLOCK_INTERNAL_APP_REQUESTS=true refuses the private ones
 * as well.
 *
 * Everything else about a request is left to Guzzle and cURL. So a host is not
 * looked up here, which could give another answer than cURL gets; instead the
 * address is checked once cURL is connected, before it sends the request. Only
 * when that one is refused is the host looked up, to use its other addresses.
 *
 * An old cURL cannot be asked for the address, and neither can PHP's own HTTP
 * client. With those the host is looked up first, and the request goes to an
 * address that was checked.
 */
class AppRequestGuard
{
    public function __construct(private HostResolver $resolver)
    {
    }

    /**
     * The same Guzzle handler, with every request it sends checked.
     */
    public function protect(callable $handler): callable
    {
        if (! $handler instanceof HandlerStack) {
            return $this->middleware($handler);
        }

        // The last one pushed comes after the middleware that follows
        // redirects, so it sees each of them. The app may use its own stack
        // again.
        $stack = clone $handler;
        $stack->push($this->middleware(...), 'app_request_guard');

        return $stack;
    }

    /**
     * Checks as much as is known about a host before connecting to it: a host
     * that is an address, and with $lookUp or BLOCK_INTERNAL_APP_REQUESTS also
     * the addresses of a name.
     *
     * @return string[] the addresses to use, if they are known
     * @throws BlockedUrlException
     */
    public function checkHost(string $host, bool $lookUp = false): array
    {
        $host = trim($host, '[]');

        if (! $lookUp && ! self::blocksInternal() && HostResolver::address($host) === null) {
            return [];
        }

        $ips = $this->resolver->resolve($host);
        if ($ips === []) {
            throw new BlockedUrlException('Host could not be resolved: ' . $host);
        }

        // The setting refuses a name when any of its addresses is private
        if (! self::blocksInternal()) {
            $ips = self::allowed($ips) ?: $ips;
        }
        $this->checkAddresses($ips);

        return $ips;
    }

    /**
     * @param string[] $ips
     * @throws BlockedUrlException when one of them is refused
     */
    public function checkAddresses(array $ips): void
    {
        foreach ($ips as $ip) {
            $refusal = self::refusal($ip);
            if ($refusal !== null) {
                throw new BlockedUrlException($refusal);
            }
        }
    }

    /**
     * The addresses of a name that apps can use. With mDNS a server on the
     * local network often has a link-local address next to its usual one.
     *
     * @return string[]
     */
    public function allowedAddresses(string $host): array
    {
        return self::allowed($this->resolver->resolve($host));
    }

    /**
     * @param string[] $ips
     * @return string[]
     */
    private static function allowed(array $ips): array
    {
        return array_values(array_filter($ips, fn (string $ip) => self::refusal($ip) === null));
    }

    /**
     * Why apps cannot use this address, or null when they can.
     */
    private static function refusal(string $ip): ?string
    {
        return match (true) {
            IpAddress::isLinkLocal($ip) => 'Apps cannot use link-local or cloud metadata addresses.',
            self::blocksInternal() && ! IpAddress::isPublic($ip)
                => 'BLOCK_INTERNAL_APP_REQUESTS does not let apps use private addresses.',
            default => null,
        };
    }

    private static function blocksInternal(): bool
    {
        return (bool) config('app.block_internal_app_requests');
    }

    /**
     * Whether Guzzle sends requests with cURL. It uses PHP's own HTTP client
     * when these functions are missing or turned off in php.ini.
     */
    protected function sendsWithCurl(): bool
    {
        return function_exists('curl_exec') || function_exists('curl_multi_exec');
    }

    /**
     * Whether cURL can tell which address it is connected to before it sends
     * the request. That takes version 7.80, also when PHP was built.
     */
    protected function checksOnceConnected(): bool
    {
        return defined('CURLOPT_PREREQFUNCTION') && version_compare(curl_version()['version'], '7.80', '>=');
    }

    private function middleware(callable $handler): Closure
    {
        return function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
            $uri = $request->getUri();
            $host = trim($uri->getHost(), '[]');
            // Guzzle streams with PHP's own client, unless php.ini keeps that
            // from opening URLs
            $curl = $this->sendsWithCurl() && (empty($options['stream']) || ! ini_get('allow_url_fopen'));
            $usesProxy = self::usesProxy($uri, $options, $curl);

            $ips = $this->checkHost($host, lookUp: ! $usesProxy && ! ($curl && $this->checksOnceConnected()));
            if ($usesProxy && $ips === []) {
                // The proxy does the lookup, and may know hosts that are not
                // known here. The others can be checked.
                $this->checkAddresses($this->resolver->resolve($host));
            }

            if ($curl) {
                return $this->send($handler, $request, $options, $ips, $usesProxy);
            }

            return Create::promiseFor($handler(
                ...($usesProxy ? [$request, $options] : self::connectTo($ips[0], $request, $options))
            ));
        };
    }

    /**
     * Sends a request with cURL.
     *
     * @param string[] $ips the checked addresses to connect to, or none to
     *     leave the lookup to cURL
     */
    private function send(
        callable $handler,
        RequestInterface $request,
        array $options,
        array $ips,
        bool $usesProxy = false
    ): PromiseInterface {
        $uri = $request->getUri();
        $host = trim($uri->getHost(), '[]');
        $curl = $options['curl'] ?? [];

        if ($ips !== []) {
            $port = $uri->getPort() ?? ($uri->getScheme() === 'https' ? 443 : 80);
            // cURL uses the last entry for a host, so an app's own one stays
            $curl[CURLOPT_RESOLVE] = [
                ...HostResolver::curlEntries($host, $port, $ips),
                ...$curl[CURLOPT_RESOLVE] ?? [],
            ];
        }

        $refusal = null;
        if ($this->checksOnceConnected()) {
            $next = $curl[CURLOPT_PREREQFUNCTION] ?? null;
            // cURL calls this between connecting and sending the request
            $check = function (CurlHandle $ch, string $ip, ...$rest) use ($curl, $usesProxy, $next, &$refusal): int {
                // An app's own Unix socket has a path here and no address. It
                // is on this machine, like loopback.
                $address = isset($curl[CURLOPT_UNIX_SOCKET_PATH]) ? '127.0.0.1' : $ip;

                try {
                    // This is the proxy's address if there is one, which may be
                    // private: whoever runs Heimdall chose it
                    if (! $usesProxy || IpAddress::isLinkLocal($address)) {
                        $this->checkAddresses([$address]);
                    }
                } catch (BlockedUrlException $e) {
                    $refusal = $e;

                    return CURL_PREREQFUNC_ABORT;
                }

                return $next === null ? CURL_PREREQFUNC_OK : $next($ch, $ip, ...$rest);
            };
            $curl[CURLOPT_PREREQFUNCTION] = $check;
        }

        return Create::promiseFor($handler($request, ['curl' => $curl] + $options))->then(
            null,
            function ($reason) use ($handler, $request, $options, $ips, $host, $usesProxy, &$refusal) {
                // Nothing was sent yet, so the request can go to another
                // address of the host. That is only done once, and not with a
                // body that can be read only once: Guzzle may have read it.
                if ($refusal !== null && $ips === [] && ! $usesProxy && $request->getBody()->isSeekable()) {
                    $ips = $this->allowedAddresses($host);
                    if ($ips !== []) {
                        return $this->send($handler, $request, $options, $ips);
                    }
                }

                return Create::rejectionFor($refusal ?? $reason);
            }
        );
    }

    /**
     * Whether Guzzle will send this request to a proxy. Only cURL 8.7 and up
     * can tell by itself.
     *
     * @param bool $curl whether it is sent with cURL. PHP's own HTTP client
     *     only uses a proxy from the options, to which Guzzle adds some of the
     *     ones in the environment.
     */
    private static function usesProxy(UriInterface $uri, array $options, bool $curl): bool
    {
        $proxy = $options['proxy'] ?? [];
        if (! is_array($proxy)) {
            return (string) $proxy !== '';
        }

        $scheme = $uri->getScheme();
        if (isset($proxy[$scheme])) {
            return $proxy[$scheme] !== '' && ! Utils::isUriInNoProxy($uri, $proxy['no'] ?? []);
        }

        return $curl
            && ProxyEnvironment::getProxyForScheme($scheme) !== null
            && ! Utils::isUriInNoProxy($uri, ProxyEnvironment::splitNoProxy(ProxyEnvironment::getNoProxy() ?? ''));
    }

    /**
     * PHP's HTTP client can neither be told which address a host has nor asked
     * which one it used. So the address takes the place of the host in the URL,
     * and the host stays in the Host header and in the certificate check.
     *
     * @return array{RequestInterface, array}
     */
    private static function connectTo(string $ip, RequestInterface $request, array $options): array
    {
        $uri = $request->getUri();
        $host = trim($uri->getHost(), '[]');

        if ($ip !== $host) {
            $request = $request->withUri($uri->withHost(HostResolver::bracket($ip)), true);
            $options['stream_context']['ssl']['peer_name'] ??= $host;
        }

        return [$request, $options];
    }
}
