<?php

namespace App\Http\Controllers;

use App\Setting;
use App\SettingGroup;
use Exception;
use enshrined\svgSanitize\Sanitizer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class SettingsController extends Controller
{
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
     * The setting to edit, save or clear. System settings are not found here,
     * and neither are unknown ones.
     */
    private function changeable(int $id): Setting
    {
        $setting = Setting::findOrFail($id);
        abort_if((bool) $setting->system, Response::HTTP_NOT_FOUND);
        abort_unless($setting->isChangeable(), Response::HTTP_FORBIDDEN);

        return $setting;
    }

    public function edit(int $id): View
    {
        $setting = $this->changeable($id);

        return view('settings.edit')->with([
            'setting' => $setting,
            'value' => $setting->value,
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $setting = $this->changeable($id);
        $user = $this->user();
        $route = route('settings.index', []);

        try {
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

            if (! $setting->accepts($setting_value)) {
                throw new Exception('not_an_option');
            }

            $user->settings()->detach($setting->id);
            $user->settings()->save($setting, ['uservalue' => $setting_value]);

            return redirect($route)
                ->with([
                    'success' => __('app.alert.success.setting_updated'),
                ]);
        } catch (Exception $e) {
            $error = $e->getMessage();
            if ($e instanceof ValidationException) {
                // PHP keeps no file when it is over upload_max_filesize
                $error = $request->hasFile('value') ? 'file_not_image' : 'file_too_big';
            }

            return redirect($route)
                ->with([
                    'errors' => collect([__('app.alert.error.' . $error)]),
                ]);
        }
    }

    public function clear(int $id): RedirectResponse
    {
        $user = $this->user();
        $setting = $this->changeable($id);
        $user->settings()->detach($setting->id);
        // Without a value of the user's own the default applies, which is what
        // a setting that cannot be blank goes back to.
        if ($setting->accepts('')) {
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
