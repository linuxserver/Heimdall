<?php

namespace App\Http\Controllers;

use App\Search;
use App\Setting;
use App\SettingGroup;
use Exception;
use enshrined\svgSanitize\Sanitizer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->middleware('allowed');
    }

    public function index(): View
    {
        $settings = SettingGroup::with([
            'settings',
        ])->orderBy('order', 'ASC')->get();

        return view('settings.list')->with([
            'groups' => $settings,
        ]);
    }

    /**
     *
     * @return RedirectResponse|View
     */
    public function edit(int $id)
    {
        $setting = Setting::find($id);
        //die("s: ".$setting->label);

        if ((bool) $setting->system === true) {
            return abort(404);
        }

        if (! is_null($setting)) {
            return view('settings.edit')->with([
                'setting' => $setting,
                'value' => $setting->value,
            ]);
        } else {
            $route = route('settings.list', []);

            return redirect($route)
            ->with([
                'errors' => collect([__('app.alert.error.not_exist')]),
            ]);
        }
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $setting = Setting::find($id);
        $user = $this->user();
        $route = route('settings.index', []);

        try {
            if (is_null($setting)) {
                throw new Exception('not_exists');
            }

            if ($setting->type === 'image') {
                $validatedData = $request->validate([
                    'value' => 'image',
                ]);

                if (!$request->hasFile('value')) {
                    throw new \Exception('file_too_big');
                }

                $image = $request->file('value');
                $extension = $image->getClientOriginalExtension();

                if ($extension === 'svg') {
                    $sanitizer = new Sanitizer();
                    $sanitizedSvg = $sanitizer->sanitize(file_get_contents($image->getRealPath()));

                    // Verify that the sanitization removed malicious content
                    if (strpos($sanitizedSvg, '<script>') !== false) {
                        throw new \Exception('SVG contains malicious content and cannot be uploaded.');
                    }

                    // Save the sanitized SVG back to the file
                    file_put_contents($image->getRealPath(), $sanitizedSvg);
                }

                $path = $image->store('backgrounds', 'public');

                if ($path === null) {
                    throw new \Exception('file_not_stored');
                }

                $setting_value = $path;
            } else {
                $data = Setting::getInput($request);
                $setting_value = $data->value;
            }

            if ($error = $this->checkSearxng($setting, $request, $setting_value)) {
                return redirect()->route('settings.edit', $setting->id)
                    ->withInput()
                    ->with(['errors' => collect([$error])]);
            }

            $user->settings()->detach($setting->id);
            $user->settings()->save($setting, ['uservalue' => $setting_value]);

            return redirect($route)
                ->with([
                    'success' => __('app.alert.success.setting_updated'),
                ]);
        } catch (Exception $e) {
            return redirect($route)
                ->with([
                    'errors' => collect([__('app.alert.error.' . $e->getMessage())]),
                ]);
        }
    }

    /**
     * SearXNG is self-hosted, so it can only be the search provider once its
     * address is known. Choosing it saves the URL given alongside; the URL
     * setting itself is tidied, and can't be emptied while SearXNG is in use.
     *
     * @return string|null an error to show, or null when the value is fine
     */
    private function checkSearxng(Setting $setting, Request $request, &$value): ?string
    {
        if ($setting->key === 'search_provider' && $value === 'searxng') {
            $url = Search::normalizeSearxngUrl(
                $request->has('searxng_url') ? $request->input('searxng_url') : Setting::fetch('searxng_url')
            );
            if ($url === null) {
                return __('app.alert.error.searxng_url');
            }
            Setting::storeForCurrentUser('searxng_url', $url);
        }

        if ($setting->key === 'searxng_url') {
            if (trim((string) $value) === '') {
                if (Setting::fetch('search_provider') === 'searxng') {
                    return __('app.alert.error.searxng_url_in_use');
                }
                $value = '';
            } else {
                $value = Search::normalizeSearxngUrl($value);
                if ($value === null) {
                    return __('app.alert.error.searxng_url');
                }
            }
        }

        return null;
    }

    public function clear(int $id): RedirectResponse
    {
        $user = $this->user();
        $setting = Setting::find($id);
        if ((bool) $setting->system !== true) {
            $user->settings()->detach($setting->id);
            $user->settings()->save($setting, ['uservalue' => '']);
        }
        $route = route('settings.index', []);

        return redirect($route)
        ->with([
            'success' => __('app.alert.success.setting_updated'),
        ]);
    }

    public function search(Request $request)
    {
    }
}
