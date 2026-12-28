<?php

namespace App\Helpers;

use App\Setting;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\HandlerStack;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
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
 */
class AppSource
{
    public const DEFAULT = 'https://appslist.heimdall.site/';

    private ?HandlerStack $handler;

    public function __construct(?HandlerStack $handler = null)
    {
        $this->handler = $handler;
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
        $isDefault = self::isDefault();

        $options = [
            'http_errors' => false,
            'timeout' => $timeout,
            'connect_timeout' => 15,
            'verify' => $isDefault || ! self::skipsVerification(),
        ];

        if ($isDefault) {
            $options['allow_redirects'] = ['protocols' => ['https']];
        }

        if ($this->handler !== null) {
            $options['handler'] = $this->handler;
        }

        try {
            $response = (new Client($options))->request('GET', config('app.appsource').$path);
        } catch (GuzzleException | InvalidArgumentException $e) {
            // The second is an APP_SOURCE that is not a valid address.
            Log::error('The app source could not be reached: '.$e->getMessage(), ['file' => $path]);

            return null;
        }

        if ($response->getStatusCode() !== 200) {
            Log::error('The app source did not give the file.', [
                'file' => $path,
                'status' => $response->getStatusCode(),
            ]);

            return null;
        }

        return (string) $response->getBody();
    }

    /**
     * Whether APP_SOURCE is the public app source, however it is written. One
     * without a readable host counts as such.
     */
    private static function isDefault(): bool
    {
        $host = parse_url((string) config('app.appsource'), PHP_URL_HOST) ?: '';

        return in_array(strtolower(rtrim($host, '.')), ['', parse_url(self::DEFAULT, PHP_URL_HOST)], true);
    }

    /**
     * Whether a self-hosted source may use a certificate that cannot be
     * checked, by the setting that allows it for the user's other servers.
     */
    private static function skipsVerification(): bool
    {
        try {
            return (bool) Setting::fetch('skip_tls_verification');
        } catch (Throwable) {
            // There may be no settings yet while Heimdall is being set up.
            return false;
        }
    }
}
