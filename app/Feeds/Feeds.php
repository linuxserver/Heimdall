<?php

namespace App\Feeds;

use App\Feed;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * heimdall-gusgato: the list of live sources and the refresh loop the
 * scheduler runs every minute.
 */
class Feeds
{
    /** Widget type => source class. */
    public const SOURCES = [
        'weather' => WeatherSource::class,
        'internet' => InternetSource::class,
        'calendar' => CalendarSource::class,
    ];

    /** @return array<string, Source> */
    public static function sources(): array
    {
        return array_map(fn ($class) => app($class), self::SOURCES);
    }

    /**
     * Refresh every configured source that is due. Returns key => outcome
     * ("ok", "error", "skipped", "not set up") for the console.
     */
    public static function refresh(bool $force = false, ?string $only = null): array
    {
        $outcomes = [];
        foreach (self::sources() as $key => $source) {
            if ($only !== null && $only !== $key) {
                continue;
            }
            if (! $source->configured()) {
                $outcomes[$key] = 'not set up';

                continue;
            }

            $row = Feed::find($key) ?? new Feed(['key' => $key]);
            $due = $force || ! $row->attempted_at
                || $row->attempted_at->lte(now()->subSeconds($source->interval() - 5));
            if (! $due) {
                $outcomes[$key] = 'skipped';

                continue;
            }

            $row->attempted_at = now();
            try {
                $row->data = $source->fetch($row->data);
                $row->ok = true;
                $row->error = null;
                $row->fetched_at = now();
                $outcomes[$key] = 'ok';
            } catch (FeedError $e) {
                $row->ok = false;
                $row->error = mb_substr($e->getMessage(), 0, 200);
                $outcomes[$key] = 'error';
            } catch (Throwable $e) {
                // Unexpected: log the class only. Messages can carry URLs,
                // and the calendar URL is a secret.
                Log::warning('gusgato feed '.$key.' failed: '.get_class($e));
                $row->ok = false;
                $row->error = 'Could not update. It will try again shortly.';
                $outcomes[$key] = 'error';
            }
            // Keep the last good data so the widget can show it as stale.
            $row->save();
        }

        return $outcomes;
    }
}
