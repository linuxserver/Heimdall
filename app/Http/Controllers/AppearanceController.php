<?php

namespace App\Http\Controllers;

use App\Appearance;
use App\Http\Controllers\Concerns\ChecksRolesAdmin;
use App\Setting;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * heimdall-gusgato: saves the current user's Glass look (Appearance panel).
 *
 * The browser shrinks and re-saves photos as JPEG before they get here; the
 * server still only accepts real JPEG/PNG/WebP images up to 10 MB. Replaced
 * images are left on disk (backgrounds/), never deleted.
 */
class AppearanceController extends Controller
{
    use ChecksRolesAdmin;

    private const IMAGE_RULES = ['nullable', 'file', 'mimes:jpeg,jpg,png,webp', 'max:10240', 'dimensions:max_width=4096,max_height=4096'];

    public function __construct()
    {
        $this->middleware('allowed');
    }

    public function update(Request $request): JsonResponse
    {
        if (! $this->mayEdit($request)) {
            abort(403);
        }

        $data = $request->validate([
            'dim' => ['required', 'integer', 'min:0', 'max:80'],
            'blur' => ['required', 'integer', 'min:0', 'max:40'],
            'focus_x' => ['required', 'integer', 'min:0', 'max:100'],
            'focus_y' => ['required', 'integer', 'min:0', 'max:100'],
            'accent' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'desktop' => self::IMAGE_RULES,
            'phone' => self::IMAGE_RULES,
            'remove_desktop' => ['nullable', 'boolean'],
            'remove_phone' => ['nullable', 'boolean'],
        ]);

        $user = User::currentUser();
        $appearance = Appearance::firstOrNew(['user_id' => $user->getId()]);
        $appearance->fill([
            'dim' => $data['dim'],
            'blur' => $data['blur'],
            'focus_x' => $data['focus_x'],
            'focus_y' => $data['focus_y'],
            'accent' => isset($data['accent']) ? strtoupper($data['accent']) : null,
        ]);

        if ($request->hasFile('phone')) {
            $appearance->phone_image = $this->store($request->file('phone'));
        } elseif ($request->boolean('remove_phone')) {
            $appearance->phone_image = null;
        }
        $appearance->save();

        $desktop = Setting::where('key', 'background_image')->first();
        if ($desktop && $request->hasFile('desktop')) {
            $path = $this->store($request->file('desktop'));
            $user->settings()->detach($desktop->id);
            $user->settings()->save($desktop, ['uservalue' => $path]);
        } elseif ($desktop && $request->boolean('remove_desktop')) {
            $user->settings()->detach($desktop->id);
        }

        $desktop_path = Setting::fetch('background_image');

        return response()->json([
            'desktop' => $desktop_path ? asset('storage/'.$desktop_path) : null,
            'phone' => $appearance->phone_image ? asset('storage/'.$appearance->phone_image) : null,
            'accent' => $appearance->accentColour(),
            'accent_ink' => $appearance->accentInk(),
        ]);
    }

    private function store(UploadedFile $file): string
    {
        $path = $file->store('backgrounds', 'public');
        if (! $path) {
            abort(500, 'The image could not be stored.');
        }

        return $path;
    }
}
