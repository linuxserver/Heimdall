<?php

namespace App\Helpers;

use App\User;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\DroppingStream;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Psr\Http\Message\RequestInterface;
use Throwable;

/**
 * Fetches files from the app source (APP_SOURCE): the list of apps and each
 * app's archive.
 *
 * The app source is chosen by whoever runs Heimdall and is often a server on
 * their own network, so SafeUrlFetcher's address checks do not apply to it.
 *
 * The archives hold PHP that Heimdall runs, so the source's certificate is
 * checked. See skipsVerification() for the one exception.
 *
 * There is one instance per request or queued job, which stops asking a source
 * that could not be reached.
 */
class AppSource
{
    public const DEFAULT = 'https://appslist.heimdall.site/';

    // The list is 330 KB, and the archives are far smaller.
    private const MAX_BYTES = 10 * 1024 * 1024;

    private HandlerStack $handler;

    private bool $unreachable = false;

    public function __construct(?HandlerStack $handler = null)
    {
        $this->handler = $handler ?? HandlerStack::create();
        $this->handler->push(self::limitSize());
    }

    /**
     * The contents of a file, or null when the app source does not have it or
     * cannot be reached. Heimdall asks for the list while it starts, so that
     * must not be an exception.
     *
     * @param string $path relative to the app source, such as "list.json"
     */
    public function get(string $path, int $timeout = 15): ?string
    {
        // An update of all apps would wait for the timeout once per app.
        if ($this->unreachable) {
            return null;
        }

        $source = self::address();
        $verify = $source === self::DEFAULT || ! self::skipsVerification();

        $options = [
            'handler' => $this->handler,
            'http_errors' => false,
            'timeout' => $timeout,
            'connect_timeout' => 15,
            'verify' => $verify,
        ];

        // Following a redirect to http would leave nothing to check.
        if ($verify && strtolower((string) parse_url($source, PHP_URL_SCHEME)) === 'https') {
            $options['allow_redirects'] = ['protocols' => ['https']];
        }

        try {
            $response = (new Client($options))->request('GET', $source.$path);
        } catch (GuzzleException | InvalidArgumentException $e) {
            // The second is an APP_SOURCE that is not a valid address.
            $this->unreachable = $e instanceof ConnectException;
            Log::error('The app source did not give the file: '.$e->getMessage(), ['file' => $path]);

            return null;
        }

        if ($response->getStatusCode() !== 200) {
            Log::error('The app source did not give the file.', [
                'file' => $path,
                'status' => $response->getStatusCode(),
            ]);

            return null;
        }

        $contents = (string) $response->getBody();
        if (strlen($contents) > self::MAX_BYTES) {
            Log::error('The file from the app source is too large.', ['file' => $path]);

            return null;
        }

        return $contents;
    }

    /**
     * Ends a download once it is larger than any file should be. Each request
     * gets a stream of its own: in a shared one, the end of a redirect's page
     * would follow the contents of a shorter file.
     */
    private static function limitSize(): callable
    {
        return fn (callable $next) => fn (RequestInterface $request, array $options) => $next(
            $request,
            ['sink' => new DroppingStream(Utils::streamFor(), self::MAX_BYTES + 1)] + $options
        );
    }

    /**
     * APP_SOURCE, or DEFAULT when it is the public app source written in some
     * other way, such as with http.
     */
    private static function address(): string
    {
        $source = (string) config('app.appsource');
        $host = strtolower(rtrim((string) parse_url($source, PHP_URL_HOST), '.'));

        return $host === parse_url(self::DEFAULT, PHP_URL_HOST) ? self::DEFAULT : $source;
    }

    /**
     * Whether a self-hosted source may use a certificate that cannot be
     * checked, by the setting that allows it for the admin's other servers.
     *
     * The apps run for every user, and are also downloaded while Heimdall
     * starts and in a queue worker. So this is always the value of user 1,
     * never that of the user who happens to be asking.
     */
    private static function skipsVerification(): bool
    {
        try {
            $setting = User::find(1)?->settings()->where('key', 'skip_tls_verification')->first();

            return (bool) $setting?->pivot->uservalue;
        } catch (Throwable) {
            // There may be no tables yet while Heimdall is being set up.
            return false;
        }
    }
}
