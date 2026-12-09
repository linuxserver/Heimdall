<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksRolesAdmin;
use App\Feed;
use App\Item;
use App\User;
use App\Widget;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * heimdall-gusgato: saves the current user's Glass dashboard layout.
 */
class WidgetController extends Controller
{
    use ChecksRolesAdmin;

    public function __construct()
    {
        $this->middleware('allowed');
    }

    /**
     * The cached data behind live widgets (weather, internet, calendar).
     * Read-only and the same for every user; nothing here is fetched live.
     */
    public function data(): JsonResponse
    {
        return response()->json(['feeds' => Feed::snapshot(), 'now' => now()->toIso8601String()])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Replace the current user's widgets with the posted layout.
     */
    public function update(Request $request): JsonResponse
    {
        if (! $this->mayEdit($request)) {
            abort(403);
        }

        $cols = Widget::COLUMNS;
        $data = $request->validate([
            'widgets' => ['present', 'array', 'max:'.Widget::MAX_WIDGETS],
            'widgets.*.type' => ['required', 'string', Rule::in(array_keys(Widget::TYPES))],
            'widgets.*.x' => ['required', 'integer', 'min:0', 'max:'.($cols - 1)],
            'widgets.*.y' => ['required', 'integer', 'min:0', 'max:1000'],
            'widgets.*.w' => ['required', 'integer', 'min:1', 'max:'.$cols],
            'widgets.*.h' => ['required', 'integer', 'min:1', 'max:60'],
            'widgets.*.config' => ['nullable', 'array'],
            'widgets.*.config.tag' => ['nullable', 'string', 'max:20'],
        ]);

        $rows = [];
        foreach ($data['widgets'] as $i => $widget) {
            if ($widget['x'] + $widget['w'] > $cols) {
                return response()->json([
                    'message' => "Widget $i runs past the right edge of the grid.",
                ], 422);
            }
            $rows[] = [
                'type' => $widget['type'],
                'x' => $widget['x'],
                'y' => $widget['y'],
                'w' => max($widget['w'], Widget::TYPES[$widget['type']]['minW']),
                'h' => max($widget['h'], Widget::TYPES[$widget['type']]['minH']),
                'config' => $this->config($widget),
            ];
        }

        $user = User::currentUser();
        DB::transaction(function () use ($user, $rows) {
            Widget::where('user_id', $user->getId())->delete();
            foreach ($rows as $row) {
                Widget::create($row + ['user_id' => $user->getId()]);
            }
        });

        return response()->json([
            'saved' => count($rows),
        ]);
    }

    /**
     * Keep only the options a widget type understands. An apps widget shows
     * "all" or one tag; a tag the user can't see falls back to "all".
     */
    private function config(array $widget): array
    {
        if ($widget['type'] !== 'apps') {
            return [];
        }

        $tag = (string) ($widget['config']['tag'] ?? 'all');
        if ($tag !== 'all') {
            // Item's global scope limits this to the current user's tags.
            $exists = ctype_digit($tag)
                && Item::where('type', 1)->where('id', (int) $tag)->exists();
            if (! $exists) {
                $tag = 'all';
            }
        }

        return ['tag' => $tag];
    }
}
