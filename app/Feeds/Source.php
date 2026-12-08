<?php

namespace App\Feeds;

/**
 * heimdall-gusgato: one live widget source. The scheduler calls fetch() when
 * the source is due; whatever it returns is cached and shown to the browser,
 * so it must hold only display data (no URLs, keys or addresses).
 */
abstract class Source
{
    /** Seconds between refreshes. */
    abstract public function interval(): int;

    /** True when the settings this source needs are present. */
    abstract public function configured(): bool;

    /**
     * Fetch fresh display data. $previous is the last good data, for sources
     * that keep a short history (outages). Throw FeedError with a message
     * that is safe to show on the dashboard.
     */
    abstract public function fetch(?array $previous): array;

    protected function config(string $key, mixed $default = null): mixed
    {
        return config('gusgato.feeds.'.$key, $default);
    }

    protected function timezone(): string
    {
        $tz = (string) config('gusgato.feeds.timezone', 'America/New_York');

        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'UTC';
    }
}
