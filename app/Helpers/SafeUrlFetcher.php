<?php

namespace App\Helpers;

use App\Exceptions\BlockedUrlException;
use App\Setting;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\DroppingStream;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;

/**
 * Fetches caller-supplied URLs server-side without letting them reach
 * internal services.
 *
 * Every hop, including each redirect target, goes through the same guard:
 * the scheme must be http(s), the host must resolve, and every resolved
 * address must be public. The resolved addresses are pinned via CURLOPT_RESOLVE
 * so the connection goes to one that was checked. Redirects are not
 * delegated to Guzzle; they are followed here one at a time so the guard
 * runs again for each Location.
 *
 * Set ALLOW_INTERNAL_REQUESTS=true to disable the address check for installs
 * that deliberately point Heimdall at LAN services. The certificate is then not
 * checked either, because those often have one that Heimdall cannot check. The
 * skip_tls_verification setting does the same on its own.
 */
class SafeUrlFetcher
{
    public const MAX_REDIRECTS = 5;

    public const MAX_PAGE_BYTES = 2 * 1024 * 1024;

    public const MAX_ICON_BYTES = 5 * 1024 * 1024;

    private ?HandlerStack $handler;

    public function __construct(?HandlerStack $handler = null)
    {
        $this->handler = $handler;
    }

    /**
     * Fetch $url with GET, following up to MAX_REDIRECTS redirects and
     * re-checking each target. Returns null on a transport failure.
     *
     * A page over MAX_PAGE_BYTES is cut off there, not refused: its title and
     * icons are in its first part.
     *
     * The timeout option is for all redirects together, and starts with the
     * first request.
     *
     * @throws BlockedUrlException when the URL or any redirect target is refused
     */
    public function fetch(string $url, array $clientOptions = [], array $requestOptions = []): ?ResponseInterface
    {
        return $this->read($url, self::MAX_PAGE_BYTES, $clientOptions, $requestOptions);
    }

    /**
     * Same, for a file that is of no use when a part of it is missing.
     *
     * @throws BlockedUrlException also when the file is over $maxBytes
     */
    public function fetchWhole(string $url, int $maxBytes): ?ResponseInterface
    {
        $response = $this->read($url, $maxBytes);

        if ($response?->getBody()->getSize() > $maxBytes) {
            throw new BlockedUrlException(sprintf('The file is larger than %d MB.', $maxBytes / 1024 / 1024));
        }

        return $response;
    }

    /**
     * Reads one byte over $maxBytes at most, counted after decompression.
     */
    private function read(
        string $url,
        int $maxBytes,
        array $clientOptions = [],
        array $requestOptions = []
    ): ?ResponseInterface {
        $clientOptions = array_merge([
            'http_errors' => false,
            'timeout' => 15,
            'connect_timeout' => 15,
            'verify' => ! config('app.allow_internal_requests') && ! Setting::fetch('skip_tls_verification'),
        ], $clientOptions);

        // Redirects are handled below so every hop is checked.
        $clientOptions['allow_redirects'] = false;

        if ($this->handler !== null) {
            $clientOptions['handler'] = $this->handler;
        }

        $current = $url;
        $end = microtime(true) + $clientOptions['timeout'];

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $resolved = $this->assertAllowed($current);

            // cURL counts in milliseconds, and takes 0 as no limit
            $timeLeft = $end - microtime(true);
            if ($timeLeft < 0.001) {
                Log::warning('Outbound request took too long.', ['url' => UrlRedactor::url($current)]);
                return null;
            }

            $options = $clientOptions;
            $options['timeout'] = $timeLeft;
            if ($resolved['ips'] !== []) {
                $options['curl'][CURLOPT_RESOLVE] = HostResolver::curlEntries(
                    $resolved['host'],
                    $resolved['port'],
                    $resolved['ips']
                );
            }

            // Takes no more than its limit, at which cURL ends the request.
            // The "stream" option would do too, but it does not use cURL, and
            // so not the address that was checked.
            $options['sink'] = new DroppingStream(Utils::streamFor(), $maxBytes + 1);

            try {
                $response = (new Client($options))->request('GET', $current, $requestOptions);
            } catch (GuzzleException | MalformedUriException $e) {
                $response = $e instanceof RequestException ? $e->getResponse() : null;

                if ($response === null || $response->getBody()->getSize() <= $maxBytes) {
                    Log::warning('Outbound request failed: ' . UrlRedactor::message($e));
                    return null;
                }
            }

            $location = $this->redirectTarget($current, $response);
            if ($location === null) {
                return $response;
            }

            $current = $location;
        }

        throw new BlockedUrlException('Too many redirects while fetching ' . UrlRedactor::url($url));
    }

    /**
     * Validate a URL against the guard and resolve its host.
     *
     * @return array{host: string, port: int, ips: string[]} all addresses of
     *         the host, as this machine may have IPv4 or IPv6 only; none when
     *         internal requests are allowed and pinning is skipped
     * @throws BlockedUrlException
     */
    public function assertAllowed(string $url): array
    {
        $parts = parse_url($url);
        if ($parts === false) {
            throw new BlockedUrlException('URL could not be parsed.');
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new BlockedUrlException('Only http and https URLs can be fetched.');
        }

        $host = $parts['host'] ?? '';
        if ($host === '') {
            throw new BlockedUrlException('URL has no host.');
        }

        // IPv6 literals arrive bracketed from parse_url.
        $host = trim($host, '[]');
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        if (config('app.allow_internal_requests', false)) {
            return ['host' => $host, 'port' => $port, 'ips' => []];
        }

        $ips = app(HostResolver::class)->resolve($host);
        if ($ips === []) {
            throw new BlockedUrlException('Host could not be resolved: ' . $host);
        }

        foreach ($ips as $ip) {
            if (!IpAddress::isPublic($ip)) {
                Log::warning('Blocked access to private or reserved IPs.', ['ip' => $ip, 'host' => $host]);
                throw new BlockedUrlException('Access to private or reserved IPs is not allowed.');
            }
        }

        return ['host' => $host, 'port' => $port, 'ips' => $ips];
    }

    /**
     * Absolute redirect target for a 3xx response, or null when the response
     * is not a redirect.
     *
     * @throws BlockedUrlException when the target is not a valid URL
     */
    private function redirectTarget(string $current, ResponseInterface $response): ?string
    {
        if (!in_array($response->getStatusCode(), [301, 302, 303, 307, 308], true)) {
            return null;
        }

        $location = $response->getHeaderLine('Location');
        if ($location === '') {
            return null;
        }

        try {
            return (string) UriResolver::resolve(new Uri($current), new Uri($location));
        } catch (InvalidArgumentException) {
            throw new BlockedUrlException('The redirect does not lead to a valid URL.');
        }
    }
}
