<?php

namespace App\Console\Commands;

use App\Feeds\Feeds;
use Illuminate\Console\Command;

/**
 * heimdall-gusgato: refresh the live widget sources that are due. The
 * scheduler runs this every minute; each source keeps its own interval.
 */
class RefreshFeeds extends Command
{
    protected $signature = 'gusgato:feeds {--force : Refresh every source now} {--only= : Refresh one source (weather, internet, calendar)}';

    protected $description = 'Refresh the live widget sources (weather, internet, calendar)';

    public function handle(): int
    {
        $only = $this->option('only');
        if ($only !== null && ! array_key_exists($only, Feeds::SOURCES)) {
            $this->error('Unknown source. Use one of: '.implode(', ', array_keys(Feeds::SOURCES)));

            return self::INVALID;
        }

        foreach (Feeds::refresh((bool) $this->option('force'), $only) as $key => $outcome) {
            $this->line(str_pad($key, 10).$outcome);
        }

        return self::SUCCESS;
    }
}
