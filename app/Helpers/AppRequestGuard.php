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

    private function middleware(callable $handler): Closure
    {
        return function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
            // Guzzle sends these with PHP's own HTTP client
            if (! empty($options['stream']) || ! extension_loaded('curl')) {
                return Create::promiseFor($handler(...$this->connectToChecked($request, $options)));
            }

            return $this->send($handler, $request, $options, $this->checkHost(
                $request->getUri()->getHost(),
                lookUp: ! defined('CURLOPT_PREREQFUNCTION')
            ));
        };
    }

    /**
     * Sends a request with cURL.
     *
     * @param string[] $ips the checked addresses to connect to, or none to
     *     leave the lookup to cURL
     */
    private function send(callable $handler, RequestInterface $request, array $options, array $ips): PromiseInterface
    {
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

        $usesProxy = self::usesProxy($uri, $options);
        if ($usesProxy) {
            // The proxy does the lookup, and may know hosts that are not known
            // here. The others can be checked.
            $this->checkAddresses($this->resolver->resolve($host));
        }

        $refusal = null;
        if (defined('CURLOPT_PREREQFUNCTION')) {
            $next = $curl[CURLOPT_PREREQFUNCTION] ?? null;
            // cURL calls this between connecting and sending the request
            $check = function (CurlHandle $handle, string $ip, ...$rest) use ($usesProxy, $next, &$refusal): int {
                try {
                    // This is the proxy's address if there is one, which may be
                    // private: whoever runs Heimdall chose it
                    if (! $usesProxy || IpAddress::isLinkLocal($ip)) {
                        $this->checkAddresses([$ip]);
                    }
                } catch (BlockedUrlException $e) {
                    $refusal = $e;

                    return CURL_PREREQFUNC_ABORT;
                }

                return $next === null ? CURL_PREREQFUNC_OK : $next($handle, $ip, ...$rest);
            };
            $curl[CURLOPT_PREREQFUNCTION] = $check;
        }

        return Create::promiseFor($handler($request, ['curl' => $curl] + $options))->then(
            null,
            function ($reason) use ($handler, $request, $options, $ips, $host, $usesProxy, &$refusal) {
                // Nothing was sent yet, so the request can go to another
                // address of the host. That is only done once.
                if ($refusal !== null && $ips === [] && ! $usesProxy) {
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
     * Whether Guzzle's cURL handler will send this request to a proxy. Only
     * cURL 8.7 and up can tell by itself.
     */
    private static function usesProxy(UriInterface $uri, array $options): bool
    {
        $proxy = $options['proxy'] ?? [];
        if (! is_array($proxy)) {
            return $proxy !== '';
        }

        $scheme = $uri->getScheme();
        if (isset($proxy[$scheme])) {
            return $proxy[$scheme] !== '' && ! Utils::isUriInNoProxy($uri, $proxy['no'] ?? []);
        }

        return ProxyEnvironment::getProxyForScheme($scheme) !== null
            && ! Utils::isUriInNoProxy($uri, ProxyEnvironment::splitNoProxy(ProxyEnvironment::getNoProxy() ?? ''));
    }

    /**
     * PHP's HTTP client can neither be told which address a host has nor asked
     * which one it used. So the address takes the place of the host in the URL,
     * and the host stays in the Host header and in the certificate check.
     *
     * @return array{RequestInterface, array}
     */
    private function connectToChecked(RequestInterface $request, array $options): array
    {
        $uri = $request->getUri();
        $host = trim($uri->getHost(), '[]');
        $ip = $this->checkHost($host, lookUp: true)[0];

        if ($ip !== $host) {
            $request = $request->withUri($uri->withHost(HostResolver::bracket($ip)), true);
            $options['stream_context']['ssl']['peer_name'] ??= $host;
        }

        return [$request, $options];
    }
}
