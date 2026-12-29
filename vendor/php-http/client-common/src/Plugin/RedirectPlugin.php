<?php

declare(strict_types=1);

namespace Http\Client\Common\Plugin;

use GuzzleHttp\Psr7\Utils;
use Http\Client\Common\Exception\CircularRedirectionException;
use Http\Client\Common\Exception\DisallowedRedirectionException;
use Http\Client\Common\Exception\MultipleRedirectionException;
use Http\Client\Common\Plugin;
use Http\Client\Exception\HttpException;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Promise\Promise;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Follow redirections.
 *
 * @author Joel Wurtz <joel.wurtz@gmail.com>
 */
final class RedirectPlugin implements Plugin
{
    /**
     * Pattern of the redirect_target option: scheme://host[:port].
     */
    private const TARGET_PATTERN = '~^(?<scheme>https?|\*)://(?<host>\*|(?:\*\.)?[^\s*/:?#@\[\]]+|\[[0-9a-f:.]+\])(?::(?<port>\d+))?$~iD';

    /**
     * Rule on how to redirect, change method for the new request.
     *
     * @var array
     */
    private $redirectCodes = [
        300 => [
            'switch' => [
                'unless' => ['GET', 'HEAD'],
                'to' => 'GET',
            ],
            'multiple' => true,
            'permanent' => false,
        ],
        301 => [
            'switch' => [
                'unless' => ['GET', 'HEAD'],
                'to' => 'GET',
            ],
            'multiple' => false,
            'permanent' => true,
        ],
        302 => [
            'switch' => [
                'unless' => ['GET', 'HEAD'],
                'to' => 'GET',
            ],
            'multiple' => false,
            'permanent' => false,
        ],
        303 => [
            'switch' => [
                'unless' => ['GET', 'HEAD'],
                'to' => 'GET',
            ],
            'multiple' => false,
            'permanent' => false,
        ],
        307 => [
            'switch' => false,
            'multiple' => false,
            'permanent' => false,
        ],
        308 => [
            'switch' => false,
            'multiple' => false,
            'permanent' => true,
        ],
    ];

    /**
     * Determine how header should be preserved from old request.
     *
     * @var bool|array
     *
     * true     will keep all previous headers (default value)
     * false    will ditch all previous headers
     * string[] will keep only headers with the specified names
     *
     * Regardless of this setting, Authorization, Proxy-Authorization and Cookie are only sent to a different origin if the
     * redirect targets name it specifically.
     */
    private $preserveHeader;

    /**
     * Where redirections may lead to in addition to the same origin: "*" or patterns.
     *
     * @var string[]
     */
    private $redirectTargets;

    /**
     * Store all previous redirect from 301 / 308 status code.
     *
     * @var array
     */
    private $redirectStorage = [];

    /**
     * Whether the location header must be directly used for a multiple redirection status code (300).
     *
     * @var bool
     */
    private $useDefaultForMultiple;

    /**
     * @var string[][] Chain identifier => list of URLs for this chain
     */
    private $circularDetection = [];

    /**
     * @var StreamFactoryInterface|null
     */
    private $streamFactory;

    /**
     * @param array{'preserve_header'?: bool|string[], 'use_default_for_multiple'?: bool, 'strict'?: bool, 'stream_factory'?:StreamFactoryInterface, 'redirect_target'?: string|string[]} $config
     *
     * Configuration options:
     *   - preserve_header: True keeps all headers, false remove all of them, an array is interpreted as a list of header names to keep.
     *     Regardless of this option, the Authorization, Proxy-Authorization and Cookie headers are removed when redirecting
     *     to a different origin, unless redirect_target names it specifically
     *   - use_default_for_multiple: Whether the location header must be directly used for a multiple redirection status code (300)
     *   - strict: When true, redirect codes 300, 301, 302 will not modify request method and body
     *   - stream_factory: If set, must be a PSR-17 StreamFactoryInterface - if not set, we try to discover one
     *   - redirect_target: Where redirections may lead to, other redirections throw a DisallowedRedirectionException.
     *     The same scheme, host and port are always allowed, and so is the upgrade from HTTP to HTTPS on the default ports.
     *       - []: Nothing else
     *       - "*": Everything. This is the default, but relying on the default is deprecated. It will be [] in version 3
     *       - A pattern scheme://host[:port] or an array of patterns, for example "https://example.com" or
     *         "*://*.example.com:8080". The scheme is http, https or "*". The host can be "*" or start with "*." to match all
     *         subdomains. Without a port, only the default port matches.
     *     Targets that match a pattern with a specific host, such as "https://example.com" or "https://*.example.com", also
     *     receive the credentials of the request, as far as preserve_header keeps them. Credentials are removed if only a
     *     generic pattern matches: "*", any host ("https://*"), a top level domain ("https://*.com"), or any scheme
     *     ("*://example.com") when the redirection downgrades from HTTPS to HTTP.
     */
    public function __construct(array $config = [])
    {
        if (!array_key_exists('redirect_target', $config)) {
            @trigger_error('Not setting the "redirect_target" option of the RedirectPlugin is deprecated. The default will change from "*" to an empty array in version 3.0, to only allow redirections to the same origin.', \E_USER_DEPRECATED);
            $config['redirect_target'] = '*';
        }

        $resolver = new OptionsResolver();
        $resolver->setDefined('redirect_target');
        $resolver->setDefaults([
            'preserve_header' => true,
            'use_default_for_multiple' => true,
            'strict' => false,
            'stream_factory' => null,
        ]);
        $resolver->setAllowedTypes('preserve_header', ['bool', 'array']);
        $resolver->setAllowedTypes('use_default_for_multiple', 'bool');
        $resolver->setAllowedTypes('strict', 'bool');
        $resolver->setAllowedTypes('stream_factory', [StreamFactoryInterface::class, 'null']);
        $resolver->setAllowedTypes('redirect_target', ['string', 'string[]']);
        $resolver->setNormalizer('preserve_header', function (OptionsResolver $resolver, $value) {
            if (is_bool($value) && false === $value) {
                return [];
            }

            return $value;
        });
        $resolver->setDefault('stream_factory', function (Options $options): ?StreamFactoryInterface {
            return $this->guessStreamFactory();
        });
        $options = $resolver->resolve($config);

        $this->preserveHeader = $options['preserve_header'];
        $this->useDefaultForMultiple = $options['use_default_for_multiple'];

        if ($options['strict']) {
            $this->redirectCodes[300]['switch'] = false;
            $this->redirectCodes[301]['switch'] = false;
            $this->redirectCodes[302]['switch'] = false;
        }

        $this->streamFactory = $options['stream_factory'];

        $this->redirectTargets = (array) $config['redirect_target'];
        foreach ($this->redirectTargets as $redirectTarget) {
            if ('*' !== $redirectTarget && 1 !== preg_match(self::TARGET_PATTERN, $redirectTarget)) {
                throw new InvalidOptionsException(sprintf('The redirect target "%s" is invalid. Expected "*" or a pattern like "https://*.example.com:8080" without a path.', $redirectTarget));
            }
        }
    }

    public function handleRequest(RequestInterface $request, callable $next, callable $first): Promise
    {
        // Check in storage
        if (array_key_exists((string) $request->getUri(), $this->redirectStorage)) {
            $uri = $this->redirectStorage[(string) $request->getUri()]['uri'];
            $statusCode = $this->redirectStorage[(string) $request->getUri()]['status'];
            $redirectRequest = $this->buildRedirectRequest($request, $uri, $statusCode);

            return $first($redirectRequest);
        }

        return $next($request)->then(function (ResponseInterface $response) use ($request, $first): ResponseInterface {
            $statusCode = $response->getStatusCode();

            if (!array_key_exists($statusCode, $this->redirectCodes)) {
                return $response;
            }

            $uri = $this->createUri($response, $request);
            // permanent redirections are only stored after this check, so it is not needed when using the storage
            if (!$this->isTargetAllowed($request->getUri(), $uri)) {
                throw new DisallowedRedirectionException(sprintf('Redirection to "%s://%s" is not allowed by the redirect_target option', $uri->getScheme(), $uri->withUserInfo('')->getAuthority()), $request, $response);
            }

            $redirectRequest = $this->buildRedirectRequest($request, $uri, $statusCode);
            $chainIdentifier = (string) spl_object_id((object) $first);

            // the identifier can be reused once the chain is finished, so the chain that starts it also clears it
            $startsChain = !array_key_exists($chainIdentifier, $this->circularDetection);
            if ($startsChain) {
                $this->circularDetection[$chainIdentifier] = [];
            }

            try {
                $this->circularDetection[$chainIdentifier][] = (string) $request->getUri();

                if (in_array((string) $redirectRequest->getUri(), $this->circularDetection[$chainIdentifier], true)) {
                    throw new CircularRedirectionException('Circular redirection detected', $request, $response);
                }

                if ($this->redirectCodes[$statusCode]['permanent']) {
                    $this->redirectStorage[(string) $request->getUri()] = [
                        'uri' => $uri,
                        'status' => $statusCode,
                    ];
                }

                // Call redirect request synchronously
                return $first($redirectRequest)->wait();
            } finally {
                if ($startsChain) {
                    unset($this->circularDetection[$chainIdentifier]);
                }
            }
        });
    }

    /**
     * The default only needs to be determined if no value is provided.
     */
    public function guessStreamFactory(): ?StreamFactoryInterface
    {
        if (class_exists(Psr17FactoryDiscovery::class)) {
            try {
                return Psr17FactoryDiscovery::findStreamFactory();
            } catch (\Throwable $t) {
                // ignore and try other options
            }
        }
        if (class_exists(Psr17Factory::class)) {
            return new Psr17Factory();
        }
        if (class_exists(Utils::class)) {
            return new class implements StreamFactoryInterface {
                public function createStream(string $content = ''): StreamInterface
                {
                    return Utils::streamFor($content);
                }

                public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
                {
                    throw new \RuntimeException('Internal error: this method should not be needed');
                }

                public function createStreamFromResource($resource): StreamInterface
                {
                    throw new \RuntimeException('Internal error: this method should not be needed');
                }
            };
        }

        return null;
    }

    private function buildRedirectRequest(RequestInterface $originalRequest, UriInterface $targetUri, int $statusCode): RequestInterface
    {
        if (!$this->isTrustedWithCredentials($originalRequest->getUri(), $targetUri)) {
            $targetUri = $targetUri->withUserInfo('');
            $originalRequest = $originalRequest->withoutHeader('Authorization');
            $originalRequest = $originalRequest->withoutHeader('Proxy-Authorization');
            $originalRequest = $originalRequest->withoutHeader('Cookie');
        }

        $originalRequest = $originalRequest->withUri($targetUri);

        if (false !== $this->redirectCodes[$statusCode]['switch'] && !in_array($originalRequest->getMethod(), $this->redirectCodes[$statusCode]['switch']['unless'], true)) {
            $originalRequest = $originalRequest->withMethod($this->redirectCodes[$statusCode]['switch']['to']);
            if ('GET' === $this->redirectCodes[$statusCode]['switch']['to'] && $this->streamFactory) {
                // if we found a stream factory, remove the request body. otherwise leave the body there.
                $originalRequest = $originalRequest->withoutHeader('content-type');
                $originalRequest = $originalRequest->withoutHeader('content-length');
                $originalRequest = $originalRequest->withBody($this->streamFactory->createStream());
            }
        }

        if (is_array($this->preserveHeader)) {
            $headers = array_keys($originalRequest->getHeaders());

            foreach ($headers as $name) {
                if (!in_array($name, $this->preserveHeader, true)) {
                    $originalRequest = $originalRequest->withoutHeader($name);
                }
            }
        }

        return $originalRequest;
    }

    /**
     * Whether the target has a different origin than the original URI.
     *
     * The upgrade from HTTP to HTTPS on the default ports of the same host is not considered cross origin. It is common
     * and exposes nothing new, as the credentials have already been sent to that host over an unencrypted connection.
     */
    private static function isCrossOrigin(UriInterface $original, UriInterface $target): bool
    {
        if (0 !== strcasecmp($original->getHost(), $target->getHost())) {
            return true;
        }

        $originalPort = self::getPort($original);
        $targetPort = self::getPort($target);

        if ('http' === $original->getScheme() && 80 === $originalPort && 'https' === $target->getScheme() && 443 === $targetPort) {
            return false;
        }

        return $original->getScheme() !== $target->getScheme() || $originalPort !== $targetPort;
    }

    private static function getPort(UriInterface $uri): int
    {
        return $uri->getPort() ?? ('https' === $uri->getScheme() ? 443 : 80);
    }

    /**
     * Whether the credentials of the original request may be sent to the target.
     *
     * This is the case for the same origin, and for targets that the redirect_target option names specifically. Generic
     * patterns only allow to follow the redirection.
     */
    private function isTrustedWithCredentials(UriInterface $original, UriInterface $target): bool
    {
        if (!self::isCrossOrigin($original, $target)) {
            return true;
        }

        $isDowngrade = 'https' === $original->getScheme() && 'https' !== $target->getScheme();
        foreach ($this->redirectTargets as $redirectTarget) {
            $isGeneric = '*' === $redirectTarget
                // any host or a whole top level domain
                || 1 === preg_match('~://\*(?:\.[^.:]+\.?)?(?::\d+)?$~D', $redirectTarget)
                || ($isDowngrade && 0 === strpos($redirectTarget, '*://'));

            if (!$isGeneric && self::matchesPattern($target, $redirectTarget)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the redirect_target option allows to redirect from the original URI to the target.
     */
    private function isTargetAllowed(UriInterface $original, UriInterface $target): bool
    {
        if (!self::isCrossOrigin($original, $target)) {
            return true;
        }

        foreach ($this->redirectTargets as $redirectTarget) {
            if ('*' === $redirectTarget || self::matchesPattern($target, $redirectTarget)) {
                return true;
            }
        }

        return false;
    }

    private static function matchesPattern(UriInterface $uri, string $pattern): bool
    {
        if (1 !== preg_match(self::TARGET_PATTERN, strtolower($pattern), $parts)) {
            return false;
        }

        $host = strtolower($uri->getHost());
        $hostMatches = 0 === strpos($parts['host'], '*.')
            ? substr($host, 1 - strlen($parts['host'])) === substr($parts['host'], 1)
            : in_array($parts['host'], ['*', $host], true);

        return $hostMatches
            && in_array($parts['scheme'], ['*', $uri->getScheme()], true)
            && self::getPort($uri) === (int) ($parts['port'] ?? ('https' === $uri->getScheme() ? 443 : 80));
    }

    /**
     * Creates a new Uri from the old request and the location header.
     *
     * @throws HttpException                If location header is not usable (missing or incorrect)
     * @throws MultipleRedirectionException If a 300 status code is received and default location cannot be resolved (doesn't use the location header or not present)
     */
    private function createUri(ResponseInterface $redirectResponse, RequestInterface $originalRequest): UriInterface
    {
        if ($this->redirectCodes[$redirectResponse->getStatusCode()]['multiple'] && (!$this->useDefaultForMultiple || !$redirectResponse->hasHeader('Location'))) {
            throw new MultipleRedirectionException('Cannot choose a redirection', $originalRequest, $redirectResponse);
        }

        if (!$redirectResponse->hasHeader('Location')) {
            throw new HttpException('Redirect status code, but no location header present in the response', $originalRequest, $redirectResponse);
        }

        $location = $redirectResponse->getHeaderLine('Location');
        $parsedLocation = parse_url($location);

        if (false === $parsedLocation || '' === $location) {
            throw new HttpException(sprintf('Location "%s" could not be parsed', $location), $originalRequest, $redirectResponse);
        }

        $uri = $originalRequest->getUri();

        // Redirections can either use an absolute uri or a relative reference https://www.rfc-editor.org/rfc/rfc3986#section-4.2
        // If relative, we need to check if we have an absolute path or not

        $path = array_key_exists('path', $parsedLocation) ? $parsedLocation['path'] : '';
        $query = array_key_exists('query', $parsedLocation) ? $parsedLocation['query'] : '';
        if (!array_key_exists('host', $parsedLocation) && '/' !== $location[0]) {
            // the target is a relative-path reference, we need to merge it with the base path
            $originalPath = $uri->getPath();
            if ('' === $path) {
                $path = $originalPath;
                // a reference without a path or a query, such as "#fragment", keeps the query of the base
                if (!array_key_exists('query', $parsedLocation)) {
                    $query = $uri->getQuery();
                }
            } elseif (($pos = strrpos($originalPath, '/')) !== false) {
                $path = substr($originalPath, 0, $pos + 1).$path;
            } else {
                $path = '/'.$path;
            }
        }
        $uri = $uri
            ->withPath(self::removeDotSegments($path))
            ->withQuery($query)
            ->withFragment(array_key_exists('fragment', $parsedLocation) ? $parsedLocation['fragment'] : '')
        ;

        if (array_key_exists('scheme', $parsedLocation)) {
            $uri = $uri->withScheme($parsedLocation['scheme']);
        }

        if (array_key_exists('host', $parsedLocation)) {
            $uri = $uri->withHost($parsedLocation['host']);
        }

        if (array_key_exists('port', $parsedLocation)) {
            $uri = $uri->withPort($parsedLocation['port']);
        } elseif (array_key_exists('host', $parsedLocation)) {
            $uri = $uri->withPort(null);
        }

        return $uri;
    }

    /**
     * Removes the "." and ".." segments of a path as RFC 3986 section 5.2.4 describes.
     *
     * A ".." segment never climbs above the root, and a path that ends in "." or ".." ends in "/".
     */
    private static function removeDotSegments(string $path): string
    {
        $segments = explode('/', $path);
        $last = count($segments) - 1;
        $output = [];
        foreach ($segments as $index => $segment) {
            if ('.' !== $segment && '..' !== $segment) {
                $output[] = $segment;
                continue;
            }

            // the empty segment before the leading "/" of an absolute path stays
            if ('..' === $segment && count($output) > 1) {
                array_pop($output);
            }
            if ($index === $last) {
                $output[] = '';
            }
        }

        return implode('/', $output);
    }
}
