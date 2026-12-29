<?php

namespace App\Http\Controllers;

use App\Application;
use App\Exceptions\BlockedUrlException;
use App\Helpers\SafeUrlFetcher;
use App\Helpers\UrlRedactor;
use App\Http\Middleware\SecurityHeaders;
use App\Item;
use App\Jobs\ProcessApps;
use App\Services\LiveStatsHtml;
use App\User;
use GuzzleHttp\TransferStats;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Psr\Http\Message\ResponseInterface;
use Illuminate\Http\Response;
use Symfony\Component\ErrorHandler\Error\FatalError;

class ItemController extends Controller
{
    /**
     * Display a listing of the resource on the dashboard.
     */
    public function dash(Request $request): View
    {
        $treat_tags_as = \App\Setting::fetch('treat_tags_as');

        $data["treat_tags_as"] = $treat_tags_as;

        // In roles mode, leave out tags that hold no tiles for the visitor.
        // all_apps is a cursor so that the items are only read when the pin
        // list is output, which visitors do not get.
        if ($treat_tags_as == 'categories') {
            $data['categories'] = Item::whereHas('children')->withTilesFor($request)
                ->with('children', fn ($query) => $query->forRoles($request)->openTo($request)
                    ->pinned()->orderBy('order', 'asc'))
                ->pinned()->orderBy('order', 'asc')->get();
        } elseif ($treat_tags_as == 'tags') {
            $data['apps'] = Item::with('parents')->where('type', 0)->forRoles($request)
                ->pinned()->orderBy('order', 'asc')->get();
            $data['all_apps'] = Item::where('type', 0)->orderBy('order', 'asc')->cursor();
            $data['taglist'] = Item::taglist()->withTilesFor($request)->orderBy('order', 'asc')->get();
        } else {
            // Type 0 only: old installs can have tags filed under the home tag,
            // and those are for the second half to decide on.
            $data['apps'] = Item::where('type', 0)->whereHas('parents', function ($query) {
                $query->where('id', 0);
            })->forRoles($request)->orWhere(function ($query) use ($request) {
                $query->where('type', 1)->withTilesFor($request);
            })->pinned()->orderBy('order', 'asc')->get();

            $data['all_apps'] = Item::whereHas('parents', function ($query) {
                $query->where('id', 0);
            })->orWhere(function ($query) {
                $query->where('type', 1)->whereNot('id', 0);
            })->orderBy('order', 'asc')->cursor();
        }

        //$data['all_apps'] = Item::doesntHave('parents')->get();
        // die(print_r($data));
        return view('welcome', $data);
    }

    /**
     * Set order on the dashboard. The list holds every tile on the page. The
     * ones the visitor may not move keep their order, and the tiles after one
     * of those count on from it, so they still come after it on the page.
     *
     * @return void
     */
    public function setOrder(Request $request)
    {
        // Drop blanks only: "0" is the home dashboard tag, which is a valid
        // id when categories are being reordered.
        $order = array_filter(
            (array) $request->input('order', []),
            fn ($id) => $id !== null && $id !== ''
        );
        $o = 0;
        foreach ($order as $id) {
            $item = Item::find($id);
            if ($item && ! $item->isChangeable()) {
                $o = max($o, (int)$item->order);
            } elseif ($item) {
                $item->order = $o;
                $item->save();
            }
            $o++;
        }
    }

    /**
     * Pin item on the dashboard.
     *
     * @param $id
     */
    public function pin($id): RedirectResponse
    {
        $item = Item::findOrFail($id)->changeableOrFail();
        $item->pinned = true;
        $item->save();
        $route = route('dash', []);

        return redirect($route);
    }

    /**
     * Unpin item on the dashboard.
     *
     * @param $id
     */
    public function unpin($id): RedirectResponse
    {
        $item = Item::findOrFail($id)->changeableOrFail();
        $item->pinned = false;
        $item->save();
        $route = route('dash', []);

        return redirect($route);
    }

    /**
     * Unpin item on the dashboard.
     *
     * @return RedirectResponse|View
     */
    public function pinToggle(Request $request, $id, $ajax = false, $tag = false)
    {
        $item = Item::findOrFail($id)->changeableOrFail();
        $new = !(((bool)$item->pinned === true));
        $item->pinned = $new;
        $item->save();

        if ($ajax) {
            $data['apps'] = new Collection;

            if ((int)$tag === 0) {
                $tags = Item::where('type', 1)->withTilesFor($request)
                    ->pinned()->orderBy('order', 'asc')->get();
                $data['apps'] = $data['apps']->merge($tags);
            }

            // The tags under the home tag are the ones decided on above. Any
            // other tag's page shows the tags filed under it, so keep those. A
            // tag that is gone or in the trash has no tiles, as on the dash.
            $apps = Item::whereHas('parents', fn ($query) => $query->where('id', (int)$tag))
                ->when((int)$tag === 0, fn ($query) => $query->where('type', 0))
                ->forRoles($request)->pinned()->orderBy('order', 'asc')->get();
            $data['apps'] = $data['apps']->merge($apps);


            $data['ajax'] = true;

            return view('sortable', $data);
        } else {
            $route = route('dash', []);

            return redirect($route);
        }
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        $trash = (bool)$request->input('trash');

        $data['apps'] = Item::ofType('item')->orderBy('title', 'asc')->get();
        $data['trash'] = Item::ofType('item')->onlyTrashed()->get();
        if ($trash) {
            return view('items.trash', $data);
        } else {
            return view('items.list', $data);
        }
    }

    /**
     * The tags the item form offers, as id => title. The home tag comes first,
     * and is there even when it is in the trash.
     */
    private static function tagOptions(): \Illuminate\Support\Collection
    {
        $home = Item::withTrashed()->find(0);

        return Item::ofType('tag')->orderBy('title', 'asc')->pluck('title', 'id')
            ->prepend($home->title ?? __('app.dashboard'), 0);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        //
        $data['item'] = new \App\Item();
        $data['tags'] = self::tagOptions();
        $data['current_tags'] = '0';

        return view('items.create', $data);
    }

    /**
     * The item the item form edits. Tags have a form of their own, which saves
     * other fields, so they are not found here.
     */
    private function editable(int $id): Item
    {
        $item = Item::findOrFail($id)->changeableOrFail();
        abort_if((int)$item->type === 1, Response::HTTP_NOT_FOUND);

        return $item;
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(int $id): View
    {
        // The form shows the item's stored config
        $item = $this->editable($id);
        if ($item->appid === null && $item->class !== null) { // old apps won't have an app id so set it
            // By the class each app has now: a stored one, of the item or of
            // the app, can have a leading backslash, and an app may have none.
            $class = ltrim($item->class, '\\');
            $app = Application::all()->first(fn (Application $app) => $app->class() === $class);
            if ($app) {
                $item->appid = $app->appid;
            }
        }
        $item->hidePassword();
        $data['item'] = $item;
        $data['tags'] = self::tagOptions();
        $data['current_tags'] = $data['item']->tags();
        //$data['current_tags'] = $data['item']->parent;
        //die(print_r($data['current_tags']));
        // show the edit form and pass the nerd
        return view('items.edit', $data);
    }

    /**
     * The sanitized form of an SVG icon, see sanitizeSvg().
     *
     * @throws ValidationException
     */
    private static function sanitizeSvgIcon(string $svg): string
    {
        return sanitizeSvg($svg)
            ?? throw ValidationException::withMessages(['file' => 'SVG could not be parsed and cannot be uploaded.']);
    }

    /**
     * Where the app source serves a listed app's icon. The form submits this
     * address back, which is how storelogic() knows it from a custom icon.
     */
    private static function appSourceIconUrl(?string $icon): string
    {
        return config('app.appsource') . 'icons/' . $icon;
    }

    /**
     * The checks on what an item is saved with.
     *
     * @throws ValidationException
     */
    private static function validateItem(Request $request): void
    {
        $request->validate([
            'title' => 'required|max:255',
            'url' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail) {
                if (is_string($value) && isScriptUrl($value)) {
                    $fail('This kind of URL is not allowed.');
                }
            }],
            'config.override_url' => 'nullable|string',
            'colour' => 'nullable|hex_color',
            // SVG icons are accepted here because storelogic() sanitizes them.
            'file' => 'image:allow_svg'
        ]);
    }

    /**
     * @param null $id
     * @param bool $passwordDropped set to true when the stored password could not be kept
     * @throws ValidationException
     */
    public static function storelogic(Request $request, $id = null, bool &$passwordDropped = false): Item
    {
        $application = Application::single($request->input('appid'));
        self::validateItem($request);

        if ($request->hasFile('file')) {
            $image = $request->file('file');

            // Validation and the stored file name both go by the detected
            // type, not the client file name, so the sanitizer does too.
            if ($image->guessExtension() === 'svg') {
                // Save the sanitized SVG back to the file
                file_put_contents(
                    $image->getRealPath(),
                    self::sanitizeSvgIcon(file_get_contents($image->getRealPath()))
                );
            }

            $path = $image->store('icons', 'public');
            $request->merge([
                'icon' => $path,
            ]);
        } elseif (strpos($request->input('icon'), 'http') === 0) {
            $file = $request->input('icon');
            $path_parts = pathinfo($file);
            if (!array_key_exists('extension', $path_parts)) {
                throw ValidationException::withMessages(['file' => 'Icon URL must have a valid file extension.']);
            }
            $extension = $path_parts['extension'];

            // The icon is fetched server-side, so it goes through the same SSRF
            // guard as website lookups: http(s) only, public addresses only, and
            // every redirect hop re-checked. Proxy settings come from the
            // HTTP(S)_PROXY environment, which Guzzle reads by default.
            try {
                $response = app(SafeUrlFetcher::class)->fetchWhole($file, SafeUrlFetcher::MAX_ICON_BYTES);
            } catch (BlockedUrlException $e) {
                throw ValidationException::withMessages(['file' => 'Icon URL is not allowed: ' . $e->getMessage()]);
            }

            if ($response === null || $response->getStatusCode() !== 200) {
                throw ValidationException::withMessages(['file' => 'Icon could not be downloaded from the given URL.']);
            }

            $contents = (string) $response->getBody();

            if ($extension === 'svg') {
                $contents = self::sanitizeSvgIcon($contents);
            }

            if (!isImage($contents, $extension)) {
                throw ValidationException::withMessages(['file' => 'Icon must be an image.']);
            }

            // Every item of a listed app shares that app's own icon file. Any
            // other icon is named after its contents, so it stays apart from it.
            $isAppIcon = $application && $file === self::appSourceIconUrl($application->icon);
            $path = 'icons/' . ($isAppIcon ? $application->icon : md5($contents) . '.' . $extension);

            if (!Storage::disk('public')->exists($path)) {
                Storage::disk('public')->put($path, $contents);
            }
            $request->merge([
                'icon' => $path,
            ]);
        }

        $config = $request->input('config');

        // The form does not get the stored password, so a blank one keeps it,
        // unless the item is now for another app or server.
        if ($id !== null && is_array($config)) {
            $address = ($config['override_url'] ?? null) ?: $request->input('url');
            $passwordDropped = ! Item::find($id)->fillPassword($config, $application, $address);
        }

        $config = Item::checkConfig($config);

        $request->merge([
            'description' => $config,
        ]);

        // Only assign ownership when creating; updates must keep the existing owner.
        if ($id === null) {
            $current_user = User::currentUser();
            $request->merge([
                'user_id' => $current_user->getId(),
            ]);
        }

        if ($request->input('appid') === 'null' || $request->input('appid') === null) {
            $request->merge([
                'class' => null,
            ]);
        } else {
            $request->merge([
                'class' => Application::classFromName($application->name),
            ]);
        }

        // The type is not the request's to choose: a new row is an item, and
        // an update keeps the type it has
        if ($id === null) {
            $item = Item::create($request->except(['type']));
        } else {
            $item = Item::find($id);
            // Exclude user_id so an update can never reassign ownership
            $item->update($request->except(['user_id', 'type']));
        }

        self::fileUnder($item, $request->tags);

        return $item;
    }

    /**
     * File the item under the tags with these ids, and no others.
     */
    public static function fileUnder(Item $item, mixed $ids): void
    {
        // Only tags the visitor can see, whichever ids were sent. Those in the
        // trash count: the form always offers the home tag, even from there.
        // Anything but a whole number is left out, as the query reads it as 0.
        $tags = Item::ofType('tag')->withTrashed()->findMany(array_filter(
            (array)$ids,
            fn ($id) => filter_var($id, FILTER_VALIDATE_INT) !== false
        ));
        // The form does not show which of its tags are in the trash, so the
        // item stays under those and is there again when they are restored.
        $trashed = $item->parents()->ofType('tag')->onlyTrashed()->get();
        $item->parents()->sync($tags->merge($trashed));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        self::storelogic($request);

        $route = route('dash', []);

        return redirect($route)
            ->with('success', __('app.alert.success.item_created'));
    }

    /**
     * Display the specified resource.
     */
    public function show(int $id): void
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $this->editable($id);

        $passwordDropped = false;
        self::storelogic($request, $id, $passwordDropped);

        if ($passwordDropped) {
            return redirect(route('items.edit', $id))
                ->with('success', __('app.alert.success.item_updated'))
                ->withErrors(['password' => __('app.alert.error.password_again')]);
        }

        $route = route('dash', []);

        return redirect($route)
            ->with('success', __('app.alert.success.item_updated'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        if ($request->input('force')) {
            Item::withTrashed()->findOrFail($id)->deletableOrFail()->forceDelete();
        } else {
            Item::findOrFail($id)->deletableOrFail()->delete();
        }

        $route = route('items.index', []);

        return redirect($route)
            ->with('success', __('app.alert.success.item_deleted'));
    }

    /**
     * Restore the specified resource from soft deletion.
     */
    public function restore(int $id): RedirectResponse
    {
        Item::withTrashed()->findOrFail($id)->changeableOrFail()->restore();

        $route = route('items.index', []);

        return redirect($route)
            ->with('success', __('app.alert.success.item_restored'));
    }

    /**
     * Return details for supported apps. With the id of the item being edited
     * they include its config, but never its password.
     */
    public function appload(Request $request): ?\Illuminate\Http\JsonResponse
    {
        $output = [];
        $appid = $request->input('app');
        $itemId = $request->input('item_id');

        if ($appid === 'null') {
            return null;
        }

        $app = Application::single($appid);

        if (!$app) {
            return response()->json(['error' => 'Application not found.'], 404);
        }

        $output = (array)$app;

        $appdetails = Application::getApp($appid);

        if (!$appdetails) {
            return response()->json(['error' => 'Application details not found.'], 404);
        }

        if ((bool)$app->enhanced === true) {
            $item = $itemId ? Item::find($itemId) : null;

            // An edited item's config belongs to the app it was saved for, so
            // its keys and addresses are not filled in for a different one. An
            // item that lost its class still gets its config back.
            if ($item?->class && ! $item->isForApp($app)) {
                $item = null;
            }
            // Nor are they filled in for someone who may not change the item.
            $item = $item?->isChangeable() ? $item : null;

            $output['custom'] = className($appdetails->name) . '.config';
            $output['appvalue'] = null;

            $config = json_decode((string) $item?->description);
            if (is_object($config)) {
                unset($config->password);
                // A string, which the form's script parses itself
                $output['appvalue'] = json_encode($config);
            }
        }

        $output['colour'] = ($app->tile_background == 'light') ? '#fafbfc' : Item::DEFAULT_COLOUR;

        if (strpos($app->icon, '://') !== false) {
            $output['iconview'] = $app->icon;
        } elseif (strpos($app->icon, 'icons/') !== false) {
            $output['iconview'] = URL::to('/') . '/storage/' . $app->icon;
            $output['icon'] = str_replace('icons/', '', $output['icon']);
        } else {
            $output['iconview'] = self::appSourceIconUrl($app->icon);
        }

        return response()->json($output);
    }

    /**
     * Run the app's connection test, which prints its result.
     */
    public function testConfig(Request $request): ?Response
    {
        $request->validate([
            'data.url' => 'nullable|string',
            'data.override_url' => 'nullable|string',
        ]);

        $data = $request->input('data');
        //$url = $data[array_search('url', array_column($data, 'name'))]['value'];
        $single = Application::single($data['type'] ?? null);
        if (! $single || ! class_exists($single->class)) {
            return response(__('app.alert.error.app_not_installed'));
        }
        $app = $single->class;

        // If password is not resubmitted fill it from the database when in edit
        // mode, but only for someone who may change the item, and only to test
        // the app and server it was entered for. The app is given all of $data,
        // so both the url and an override have to match.
        $url = $data['url'] ?? null;
        $item = Item::find($data['id'] ?? null);
        if ($item?->isChangeable() &&
            ! $item->fillPassword($data, $single, $url, $data['override_url'] ?? $url)
        ) {
            return response(__('app.alert.error.password_again'));
        }

        $app_details = new $app();
        $app_details->config = (object)$data;
        $app_details->test();

        return null;
    }

    /**
     * Fetch a caller-supplied URL through the SSRF guard. Every redirect hop
     * is re-checked; a blocked URL aborts with 403.
     *
     * @param $url
     * @param array|bool $overridevars Guzzle client options replacing the defaults
     */
    public function execute($url, array $attrs = [], $overridevars = false): ?ResponseInterface
    {
        try {
            return app(SafeUrlFetcher::class)->fetch($url, $overridevars === false ? [] : $overridevars, $attrs);
        } catch (BlockedUrlException $e) {
            Log::warning('SSRF attempt blocked.', [
                'url' => UrlRedactor::url($url),
                'reason' => $e->getMessage(),
            ]);
            abort(Response::HTTP_FORBIDDEN, 'Access to private or reserved IPs is not allowed.');
        }
    }

    /**
     * Fetch the body of a caller-supplied URL for the add-item form's
     * title and icon discovery. Blocked or unreachable URLs return 403.
     *
     * The form's script parses the body itself, so it is sent as plain text:
     * a browser that opens this address shows the source, not the page. The
     * X-Lookup-Url header holds the address the last redirect led to, which the
     * page's relative icon addresses start from. Its query is left out: they do
     * not need it, and that of a login page can be longer than the headers a
     * web server accepts.
     *
     * @param $url URL encoded as URL-safe base64, which has no "/" to break the
     *     route; standard base64 is accepted as well
     */
    public function websitelookup($url): Response
    {
        // Strict: characters that are not base64 would otherwise be dropped,
        // which can leave a different URL.
        $decodedUrl = base64_decode(strtr($url, '-_', '+/'), true);

        // Validate the URL format.
        if (filter_var($decodedUrl, FILTER_VALIDATE_URL) === false) {
            abort(Response::HTTP_BAD_REQUEST, 'Invalid URL format provided.');
        }

        // Called for every hop, so the last one stays
        $finalUrl = $decodedUrl;
        $response = $this->execute($decodedUrl, [
            'on_stats' => function (TransferStats $stats) use (&$finalUrl) {
                $finalUrl = (string) $stats->getEffectiveUri()->withQuery('')->withFragment('');
            },
        ]);

        // If execute() returns null, it means the connection failed.
        // This can happen for many reasons, including our SSRF protection kicking in.
        if ($response === null) {
            abort(Response::HTTP_FORBIDDEN, 'Access to the requested resource is not allowed or the resource is unavailable.');
        }

        $headers = [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ];

        // A header cannot carry anything outside ASCII. Guzzle refuses such a
        // host and encodes such a path, so this is only a safeguard.
        $lookupUrl = preg_replace_callback(
            '/[^\x21-\x7E]+/',
            fn (array $match) => rawurlencode($match[0]),
            $finalUrl
        );

        // nginx answers 502 when all headers together exceed 4 KB. Without this
        // one the script starts from the address it asked for.
        if (strlen($lookupUrl) <= 2000) {
            $headers['X-Lookup-Url'] = $lookupUrl;
        }

        return response((string) $response->getBody(), Response::HTTP_OK, $headers);
    }

    /**
     * Return live stats for an enhanced application tile.
     *
     * Always responds with HTTP 200 and valid JSON so the frontend refresh
     * loop (liveStatRefresh.js) keeps re-queueing the tile. On any failure we
     * degrade gracefully to an inactive, empty tile instead of a 500. In roles
     * mode an item outside the visitor's roles is treated as missing.
     *
     * Only a status and cleaned HTML are passed on, whatever the app answers.
     *
     * @param  int|string  $id
     */
    public function getStats(Request $request, $id): JsonResponse
    {
        $item = Item::forRoles($request)->find($id);
        if ($item === null) {
            return $this->statsResponse(null);
        }

        try {
            return $this->statsResponse($this->liveStats($item), $item);
        } catch (\Throwable $e) {
            $this->logStats(
                'error',
                'getStats failed for item '.$id.' ('.$item->class.'): '.$e::class.': '.UrlRedactor::message($e)
            );

            return $this->statsResponse(null);
        }
    }

    /**
     * The response for a tile. Without HTML in the app's answer, that is an
     * inactive, empty tile.
     *
     * @param mixed $answer Usually the JSON of getLiveStats(), but an app may
     *     build its own, or answer with something else
     * @param Item|null $item To log why its app's answer is of no use
     */
    private function statsResponse(mixed $answer, ?Item $item = null): JsonResponse
    {
        $json = is_string($answer) ? $answer : json_encode($answer);
        $stats = json_decode($json, true);
        $html = $stats['html'] ?? null;
        $status = $stats['status'] ?? null;
        $data = ['status' => 'inactive', 'html' => ''];
        if (is_string($html) || is_numeric($html)) {
            $data = ['status' => is_string($status) ? $status : 'inactive', 'html' => LiveStatsHtml::clean((string) $html)];
        } elseif ($item !== null) {
            $this->logLeftOut($item, match (true) {
                // False is what json_encode() makes of invalid text
                $answer === false, is_string($json) && trim($json) === '' => 'the app gave no answer',
                ! json_validate($json) => 'the answer is not JSON',
                default => 'the answer has no html',
            });
        }

        return new class($data) extends JsonResponse {
            /** An app that calls flush() has sent them, and a second time is an error */
            public function sendHeaders(?int $statusCode = null): static
            {
                return headers_sent() ? $this : parent::sendHeaders($statusCode);
            }
        };
    }

    /**
     * Log why something an app gave is not shown, without its content, which
     * can hold anything. Tiles ask every few seconds, so each reason is logged
     * once an hour for an item.
     */
    private function logLeftOut(Item $item, string $reason): void
    {
        $line = 'getStats for item '.$item->id.' ('.$item->class.'): '.$reason;
        try {
            // Hashed, as some stores do not take a long key or one with spaces
            $isNew = Cache::add('live-stats-left-out.'.sha1($line), true, now()->addHour());
        } catch (\Throwable) {
            // Without a cache it would be logged every few seconds
            return;
        }

        if ($isNew) {
            $this->logStats('warning', $line);
        }
    }

    /**
     * Log a line about a tile. The tile is still shown when that fails, for
     * example because the log cannot be written.
     */
    private function logStats(string $level, string $line): void
    {
        try {
            Log::log($level, $line);
        } catch (\Throwable) {
            // There is nowhere left to report it
        }
    }

    /**
     * What an item's app answers for its tile, or else prints. An empty tile if
     * it has no live stats.
     */
    private function liveStats(Item $item): mixed
    {
        // Printed text must not end up in front of the response, and an app's
        // file and constructor can print as well. Text the app flushes counts
        // as printed, text it clears does not.
        $printed = '';
        $level = ob_get_level();
        if (! headers_sent()) {
            // An app that calls flush() sends the headers there are by then
            header('Content-Type: application/json');
        }
        ob_start(function (string $text, int $phase) use (&$printed): string {
            if (! ($phase & PHP_OUTPUT_HANDLER_CLEAN)) {
                $printed .= $text;
            }

            return '';
        });

        // Tdarr, for one, ends the script when it cannot connect. Nothing below
        // runs after that, "finally" included.
        $running = true;
        register_shutdown_function(function () use (&$running, &$printed, $level, $item) {
            // One that closed every buffer has sent what it printed already
            if ($running && (ob_get_level() > $level || ! headers_sent())) {
                $this->closeBuffers($level);
                $isJson = json_validate($printed);
                if (! $isJson) {
                    $this->logLeftOut($item, 'the app ended the script');
                }
                SecurityHeaders::addTo($this->statsResponse($printed, $isJson ? $item : null))->send();
            }
        });

        // A fatal error ends it as well. Laravel logs it, and then sends what
        // this returns before it gets to the function above.
        app(ExceptionHandler::class)->renderable(function (FatalError $e) use (&$running, $level) {
            if (! $running) {
                return null;
            }
            $running = false;
            $this->closeBuffers($level);

            return $this->statsResponse(null);
        });

        try {
            // No class, or a stale/renamed one from the remote apps repo.
            if (! Item::hasLiveStats($item->class)) {
                return ['html' => ''];
            }

            $application = new $item->class;
            $application->config = $item->getconfig();
            $answer = $application->livestats();
        } finally {
            $running = false;
            $this->closeBuffers($level);
        }

        if ($answer === null) {
            return $printed;
        }
        if (trim($printed) !== '') {
            $this->logLeftOut($item, 'the app printed text besides its answer');
        }

        return $answer;
    }

    /**
     * Close the output buffers opened since there were $level of them, also
     * those an app left open. Each passes its text on to the one around it.
     */
    private function closeBuffers(int $level): void
    {
        while (ob_get_level() > $level) {
            ob_end_flush();
        }

        // An app that closed the first of them printed to the one around it.
        if (ob_get_length() > 0) {
            ob_clean();
        }
    }

    /**
     * @return \Illuminate\Contracts\Foundation\Application|RedirectResponse|Redirector
     */
    public function checkAppList(): RedirectResponse
    {
        ProcessApps::dispatch();
        $route = route('items.index');

        return redirect($route)
            ->with('success', __('app.alert.success.updating'));
    }
}
