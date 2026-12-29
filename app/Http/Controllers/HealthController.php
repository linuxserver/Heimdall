<?php

namespace App\Http\Controllers;

use App\Item;
use App\User;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

class HealthController extends Controller
{
    /**
     * How many counters all addresses share. A client behind a trusted proxy
     * range can name any address, and the file cache never removes a counter.
     */
    private const COUNTERS = 256;

    private static function getUsers(): int
    {
        return User::count();
    }

    private static function getItems(): int
    {
        return Item::select('id')
            ->where('deleted_at', null)
            ->where('type', '0')
            ->count();
    }

    /**
     * Handle the incoming request.
     *
     * Any monitor may ask for the status. The limit goes by address, so that
     * one that asks too often does not use up the checks of every other. The
     * counts are only for a visitor who may use Heimdall. They span every
     * role's items, so roles mode keeps them for the admin role.
     *
     * @return JsonResponse|Response
     * @throws BindingResolutionException
     */
    public function __invoke(Request $request)
    {
        $REQUESTS_MAX_PER_MIN = 30;
        $STATUS_TOO_MANY_REQUESTS = 429;

        $counter = crc32((string) $request->ip()) % self::COUNTERS;
        if (RateLimiter::hit('health|'.$counter) > $REQUESTS_MAX_PER_MIN) {
            return response()->make('Too many attempts.', $STATUS_TOO_MANY_REQUESTS);
        }

        $health = ['status' => 'ok'];

        if (User::currentUser()->isOpenToVisitor() && adminControlsEnabled($request)) {
            $health['items'] = self::getItems();
            $health['users'] = self::getUsers();
        }

        return response()->json($health);
    }
}
