<?php

namespace App;

use App\Exceptions\BlockedUrlException;
use App\Helpers\AppArchive;
use App\Helpers\AppRequestGuard;
use App\Helpers\AppSource;
use App\Helpers\UrlRedactor;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Throwable;

abstract class SupportedApps
{
    protected $jar = false;

    protected $method = 'GET';

    protected $error;

    /**
     * @param $url
     * @param array $attrs
     * @return object
     * @throws GuzzleException
     */
    public function appTest($url, array $attrs = []): object
    {
        if (empty($this->config->url)) {
            return (object) [
                'code' => 404,
                'status' => 'No URL has been specified',
                'response' => 'No URL has been specified',
            ];
        }
        $res = $this->execute($url, $attrs);
        if ($res == null) {
            return (object) [
                'code' => null,
                'status' => $this->error,
                'response' => 'Connection failed',
            ];
        }
        switch ($res->getStatusCode()) {
            case 200:
                $status = 'Successfully communicated with the API';
                break;
            case 401:
                $status = 'Failed: Invalid credentials';
                break;
            case 404:
                $status = 'Failed: Please make sure your URL is correct and that there is a trailing slash';
                break;
            default:
                $status = 'Something went wrong... Code: '.$res->getStatusCode();
                break;
        }

        return (object) [
            'code' => $res->getStatusCode(),
            'status' => $status,
            'response' => $res->getBody(),
        ];
    }

    /**
     * Send a request for the app. Null when it failed; $this->error then says
     * why. Redirects are followed as Guzzle does, and each one is checked by
     * AppRequestGuard.
     *
     * @param $url
     * @param array $attrs
     * @param array|bool|null $overridevars Guzzle client options replacing the
     *     defaults, except for the timeouts it leaves out
     * @param string|bool|null $overridemethod
     * @return ResponseInterface|null
     * @throws GuzzleException
     */
    public function execute(
        $url,
        array $attrs = [],
        $overridevars = null,
        $overridemethod = null
    ): ?ResponseInterface {
        $vars = is_array($overridevars) ? $overridevars : ['http_errors' => false];
        $vars += ['timeout' => 15, 'connect_timeout' => 15];

        // Check global setting to skip TLS verification (useful for self-signed certificates)
        if (Setting::fetch('skip_tls_verification')) {
            $vars['verify'] = false;
        }

        $client = new Client($vars);
        $attrs['handler'] = app(AppRequestGuard::class)->protect($attrs['handler'] ?? $client->getConfig('handler'));

        $method = ($overridemethod === null || $overridemethod === false) ? $this->method : $overridemethod;

        try {
            return $client->request($method, $url, $attrs);
        } catch (BlockedUrlException $e) {
            Log::warning('App request blocked.', [
                'app' => $this::class,
                'url' => UrlRedactor::url((string) $url),
                'reason' => $e->getMessage(),
            ]);
            $this->error = 'Request blocked - '.$e->getMessage();
        } catch (ConnectException $e) {
            $this->error = 'Connection failed - '.UrlRedactor::message($e);
            Log::error($this->error);
        } catch (ServerException $e) {
            $this->error = UrlRedactor::message($e);
            Log::debug($this->error);
        } catch (InvalidArgumentException $e) {
            // The log leaves the private parts of these two out. Another one
            // may quote a header, and with it an API key.
            throw $e instanceof GuzzleException || $e instanceof MalformedUriException
                ? $e
                : new InvalidArgumentException(UrlRedactor::message($e));
        }

        return null;
    }

    /**
     * @return void
     */
    public function login()
    {
    }

    /**
     * @param string $url
     * @param bool $addslash
     * @return string
     */
    public function normaliseurl(string $url, bool $addslash = true): string
    {
        $url = rtrim($url, '/');
        if ($addslash) {
            $url .= '/';
        }

        return $url;
    }

    /**
     * @param $status
     * @param $data
     * @return false|string
     */
    public function getLiveStats($status, $data)
    {
        $className = $this::class;
        $explode = explode('\\', $className);
        $name = end($explode);

        $html = view('SupportedApps::'.$name.'.livestats', $data)->with('data', $data)->render();

        return json_encode(['status' => $status, 'html' => $html]);
        //return
    }

    /**
     * @return string|null null when the app source did not give the list
     */
    public static function getList(): ?string
    {
        return app(AppSource::class)->get('list.json');
    }

    public static function configValue($item = null, $key = null)
    {
        if (isset($item) && ! empty($item)) {
            return $item->getconfig()->$key;
        } else {
            return null;
        }
    }

    /**
     * Download an app and install it, over an earlier version if there is one.
     *
     * @param $app
     * @return bool false when nothing was installed; an earlier version stays
     */
    public static function getFiles($app): bool
    {
        Log::debug("Download triggered for ".print_r($app, true));

        $name = (string) className($app->name);
        $sha = (string) ($app->sha ?? '');

        // A private app has no sha, and nothing to download.
        if ($name === '' || ! preg_match('/\A[0-9a-f]{40}\z/i', $sha)) {
            return false;
        }

        $archive = app(AppSource::class)->get('files/'.$sha.'.zip', 60);
        if ($archive === null) {
            return false;
        }

        try {
            AppArchive::install($archive, $name);
        } catch (Throwable $e) {
            Log::error('The archive of '.$app->name.' was not installed: '.$e->getMessage());

            return false;
        }

        return true;
    }

    /**
     * @param $details
     * @param $app
     * @return mixed
     */
    public static function saveApp($details, $app)
    {
        $app->appid = $details->appid;
        $app->name = $details->name;
        $app->sha = $details->sha ?? null;
        // Details that come from the database have the folder already
        $app->icon = Str::start($details->icon, 'icons/');
        $app->website = $details->website;
        $app->license = $details->license;

        $appclass = $app->class();
        $application = new $appclass;
        $enhanced = (bool) ($application instanceof \App\EnhancedApps);
        $app->class = $appclass;
        $app->enhanced = $enhanced;
        $app->tile_background = $details->tile_background;
        $app->save();

        return $app;
    }
}
