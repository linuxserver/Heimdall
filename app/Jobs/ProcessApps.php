<?php

namespace App\Jobs;

use App\Application;
use App\Item;
use App\SupportedApps;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessApps implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Most failures here are GitHub rate-limit responses; retries inside the
     * same window do not help, so a single attempt is enough.
     */
    public int $tries = 1;

    /**
     * Expire the ShouldBeUnique lock after 10 minutes so a crashed worker
     * does not permanently block future ProcessApps dispatches.
     */
    public int $uniqueFor = 600;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        Log::debug('Process Apps dispatched');
        $localapps = Application::whereNull('class')->get();
        foreach ($localapps as $app) {
            $app->class = $app->class();
            $app->save();
        }

        // This also runs while Heimdall starts, so ask for nothing more when
        // the app source just failed.
        if (! $this->refreshList()) {
            return;
        }

        $items = Item::whereNotNull('class')->get();
        foreach ($items as $item) {
            if (! file_exists(app_path('SupportedApps/'.Item::nameFromClass($item->class)))) {
                $app = Application::where('class', $item->class)->first();
                if ($app) {
                    Application::getApp($app->appid);
                }
            }
        }
    }

    /**
     * Replace the stored list of apps with the app source's. Whatever else the
     * answer is (an error, a network's login page, half a file), the stored
     * list stays, as the item form and app updates depend on it.
     *
     * @return bool whether the app source answered with a list
     */
    private function refreshList(): bool
    {
        $json = SupportedApps::getList();
        if ($json === null || ! self::isAppList($json)) {
            Log::error('The app source did not answer with a list of apps, so the stored one is kept.');

            return false;
        }

        // Written beside the list first: a full disk must not cut that short.
        $path = storage_path('app/supportedapps.json');
        $path = realpath($path) ?: $path;
        $new = $path.'.'.bin2hex(random_bytes(4));
        try {
            File::ensureDirectoryExists(dirname($path));
            File::put($new, $json);
            File::move($new, $path);
        } catch (Throwable $e) {
            Log::error('The list of apps could not be stored: '.$e->getMessage());
        } finally {
            File::delete($new);
        }

        return true;
    }

    /**
     * Whether $json has a list of apps, each with the id and name that every
     * use of the list needs.
     */
    private static function isAppList(string $json): bool
    {
        $apps = json_decode($json)->apps ?? null;

        return is_array($apps) && $apps !== [] && collect($apps)->every(
            fn ($app) => is_string($app->appid ?? null) && $app->appid !== ''
                && is_string($app->name ?? null) && $app->name !== ''
        );
    }

    public function failed(Throwable $exception): void
    {
        Log::error(static::class . ' permanently failed', [
            'exception_class' => $exception::class,
            'exception_message' => $exception->getMessage(),
            'file' => $exception->getFile() . ':' . $exception->getLine(),
        ]);
    }
}
