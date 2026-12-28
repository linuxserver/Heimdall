<?php

namespace App\Helpers;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\HandlerStack;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;

/**
 * Fetches files from the app source (APP_SOURCE): the list of apps and each
 * app's archive.
 *
 * The app source is chosen by whoever runs Heimdall and is often a server on
 * their own network, so SafeUrlFetcher's address checks do not apply to it.
 */
class AppSource
{
    private ?HandlerStack $handler;

    public function __construct(?HandlerStack $handler = null)
    {
        $this->handler = $handler;
    }

    /**
     * Returns null when the app source cannot be reached. Heimdall asks for the
     * list while it starts, so that must not be an exception.
     *
     * @param string $path relative to the app source, such as "list.json"
     */
    public function get(string $path, int $timeout = 15): ?ResponseInterface
    {
        $options = [
            'http_errors' => false,
            'timeout' => $timeout,
            'connect_timeout' => 15,
            'verify' => false,
        ];

        if ($this->handler !== null) {
            $options['handler'] = $this->handler;
        }

        try {
            return (new Client($options))->request('GET', config('app.appsource').$path);
        } catch (GuzzleException | InvalidArgumentException $e) {
            // The second is an APP_SOURCE that is not a valid address.
            Log::error('The app source could not be reached: '.$e->getMessage(), ['file' => $path]);

            return null;
        }
    }
}
