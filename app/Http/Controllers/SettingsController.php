<?php

namespace App\Http\Controllers;

use App\Setting;
use App\SettingGroup;
use DomainException;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $setting = $this->changeable($id);
        $route = route('settings.index', []);
        $background = null;

        try {
            if ($setting->type === 'image') {
                $setting_value = $background = $this->storeBackground($request);
            } else {
                $data = Setting::getInput($request);
                $setting_value = $data->value;
            }

            if (! $setting->accepts($setting_value)) {
                throw new DomainException('not_an_option');
            }

            $this->saveValue($setting, $setting_value);

            return redirect($route)
                ->with([
                    'success' => __('app.alert.success.setting_updated'),
                ]);
        } catch (DomainException $e) {
            $error = $e->getMessage();
        } catch (ValidationException) {
            $error = 'file_not_image';
        } catch (Exception $e) {
            report($e);
            $error = 'not_saved';
            if ($background !== null) {
                Storage::disk('public')->delete($background);
            }
        }

        return redirect($route)
            ->with([
                'errors' => collect([__('app.alert.error.' . $error)]),
            ]);
    }

    /**
     * Store the uploaded background and return its path on the public disk.
     *
     * @throws DomainException with the app.alert.error key that says why not
     * @throws ValidationException when it is not an image
     */
    private function storeBackground(Request $request): string
    {
        // PHP keeps no file when the upload failed, but does say why
        if (! $request->hasFile('value')) {
            $file = $request->file('value');
            $tooBig = $file instanceof UploadedFile
                && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);

            throw new DomainException(match (true) {
                $file === null => 'no_file',
                $tooBig => 'file_too_big',
                default => 'file_not_stored',
            });
        }

        // This goes by what the file holds, not by its name, and leaves out SVG
        $request->validate([
            'value' => 'image',
        ]);

        $image = $request->file('value');
        // store() returns false or throws, depending on what went wrong
        $path = rescue(fn () => $image->store('backgrounds', 'public'), false);

        if (! $path) {
            // A full disk can keep a part of the file
            Storage::disk('public')->delete($image->hashName('backgrounds'));

            throw new DomainException('file_not_stored');
        }

        return $path;
    }

    /**
     * Save the user's own value in a single write, so that the current one
     * stays when the write fails.
     */
    private function saveValue(Setting $setting, ?string $value): void
    {
        $this->user()->settings()->syncWithoutDetaching([$setting->id => ['uservalue' => $value]]);
    }

    public function clear(int $id): RedirectResponse
    {
        $setting = $this->changeable($id);
        $route = route('settings.index', []);

        try {
            // Without a value of the user's own the default applies, which is
            // what a setting that cannot be blank goes back to.
            if ($setting->accepts('')) {
                $this->saveValue($setting, '');
            } else {
                $this->user()->settings()->detach($setting->id);
            }
        } catch (Exception $e) {
            report($e);

            return redirect($route)
                ->with([
                    'errors' => collect([__('app.alert.error.not_saved')]),
                ]);
        }

        return redirect($route)
        ->with([
            'success' => __('app.alert.success.setting_updated'),
        ]);
    }

    public function search(Request $request)
    {
    }
}
